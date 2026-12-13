<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use App\Core\BusinessException;
use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;

/**
 * FileService — stockage contrôlé des fichiers de la base documentaire.
 *
 * Règles appliquées :
 *   - les octets restent hors de public/ (storage/files/) ;
 *   - le nom de stockage est généré, jamais celui du client ;
 *   - le type MIME est relevé sur le contenu, pas sur l'en-tête HTTP ;
 *   - seuls les formats documentaires et images sûrs sont acceptés ;
 *   - la taille est plafonnée par UPLOAD_MAX_MB ;
 *   - chaque ajout et chaque suppression est audité.
 */
final class FileService
{
    /** Extensions attribuées par type MIME réel. Aucun type exécutable. */
    private const EXTENSIONS = [
        'application/pdf' => 'pdf',
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
        'text/plain' => 'txt',
        'text/csv' => 'csv',
        'application/csv' => 'csv',
        'application/vnd.ms-excel' => 'xls',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'application/msword' => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
    ];

    /** Taille maximale en octets. */
    public static function maxBytes(): int
    {
        return max(1, Config::int('UPLOAD_MAX_MB', 10)) * 1024 * 1024;
    }

    /**
     * Enregistre un fichier téléversé et retourne ses métadonnées.
     *
     * @param array<string,mixed> $file Entrée de $_FILES
     * @return array<string,mixed>
     */
    public static function store(array $file, ?int $documentId, ?int $userId): array
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            throw BusinessException::invalid(self::uploadErrorMessage($error));
        }

        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            throw BusinessException::invalid('Le fichier reçu est invalide.');
        }

        $size = (int) (@filesize($tmp) ?: 0);
        if ($size <= 0) {
            throw BusinessException::invalid('Le fichier est vide.');
        }
        if ($size > self::maxBytes()) {
            throw BusinessException::invalid(
                'Le fichier dépasse la taille maximale de ' . max(1, Config::int('UPLOAD_MAX_MB', 10)) . ' Mo.'
            );
        }

        $mime = self::detectMime($tmp);
        if (!isset(self::EXTENSIONS[$mime])) {
            throw BusinessException::invalid(
                'Format non autorisé. Formats acceptés : PDF, PNG, JPEG, WebP, TXT, CSV, XLS, XLSX, DOC, DOCX.'
            );
        }

        $original = self::safeOriginalName((string) ($file['name'] ?? 'fichier'));
        $uuid     = uuid();
        $relative = date('Y/m') . '/' . $uuid . '.' . self::EXTENSIONS[$mime];
        $target   = self::storageRoot() . '/' . $relative;

        if (!is_dir(dirname($target)) && !@mkdir(dirname($target), 0775, true) && !is_dir(dirname($target))) {
            throw new \RuntimeException('Dossier de stockage des fichiers inaccessible.');
        }

        if (!@move_uploaded_file($tmp, $target)) {
            throw new \RuntimeException('Le fichier n’a pas pu être déplacé dans le stockage.');
        }

        try {
            $id = Database::insert('files', [
                'uuid'          => $uuid,
                'document_id'   => $documentId,
                'original_name' => $original,
                'stored_name'   => $relative,
                'mime_type'     => $mime,
                'size_bytes'    => $size,
                'sha256'        => (string) hash_file('sha256', $target),
                'category'      => 'DOCUMENT',
                'uploaded_by'   => $userId,
            ]);
        } catch (\Throwable $e) {
            @unlink($target);
            throw $e;
        }

        Audit::log(
            'FILE_UPLOAD',
            'files',
            (string) $id,
            $original,
            'DOCUMENTS',
            'INFO',
            null,
            ['document_id' => $documentId, 'mime' => $mime, 'size' => $size]
        );

        return self::present(Database::selectOne('SELECT * FROM files WHERE id = :id', [':id' => $id]) ?? []);
    }

    /** Liste les fichiers d'un document. */
    public static function forDocument(int $documentId): array
    {
        $rows = Database::select(
            'SELECT * FROM files WHERE document_id = :id AND deleted_at IS NULL ORDER BY created_at DESC, id DESC',
            [':id' => $documentId]
        );

        return array_map([self::class, 'present'], $rows);
    }

    /**
     * Liste les fichiers de plusieurs documents en une requête.
     *
     * @param int[] $documentIds
     * @return array<int,array<int,array<string,mixed>>>
     */
    public static function forDocuments(array $documentIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $documentIds), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::select(
            "SELECT * FROM files
              WHERE document_id IN ({$placeholders}) AND deleted_at IS NULL
              ORDER BY created_at DESC, id DESC",
            $ids
        );

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['document_id']][] = self::present($row);
        }
        return $map;
    }

    /** Retrouve un fichier par son identifiant public. */
    public static function find(string $uuid): ?array
    {
        $row = Database::selectOne(
            'SELECT * FROM files WHERE uuid = :uuid AND deleted_at IS NULL',
            [':uuid' => $uuid]
        );
        return $row === null ? null : self::present($row);
    }

    /** Chemin absolu d'un fichier enregistré. */
    public static function pathFor(array $file): string
    {
        $relative = (string) ($file['stored_name'] ?? '');
        if ($relative === '' || str_contains($relative, '..')) {
            throw BusinessException::notFound('Fichier introuvable.');
        }
        return self::storageRoot() . '/' . ltrim(str_replace('\\', '/', $relative), '/');
    }

    /** Supprime le fichier physique et sa métadonnée. */
    public static function delete(string $uuid, ?int $userId): array
    {
        $row = self::find($uuid);
        if ($row === null) {
            throw BusinessException::notFound('Fichier introuvable.');
        }

        $path = self::pathFor($row);
        if (is_file($path) && !@unlink($path)) {
            throw new \RuntimeException('Le fichier physique n’a pas pu être supprimé.');
        }

        Database::delete('files', 'uuid = :uuid', [':uuid' => $uuid]);

        Audit::log(
            'FILE_DELETE',
            'files',
            (string) ($row['id'] ?? ''),
            (string) ($row['original_name'] ?? ''),
            'DOCUMENTS',
            'WARNING',
            ['document_id' => $row['document_id'] ?? null, 'sha256' => $row['sha256'] ?? null],
            null,
            ['deleted_by' => $userId]
        );

        return $row;
    }

    /** Métadonnée exposée à l'API et à la vue. */
    public static function present(array $row): array
    {
        return [
            'id'            => isset($row['id']) ? (int) $row['id'] : null,
            'uuid'          => (string) ($row['uuid'] ?? ''),
            'document_id'   => isset($row['document_id']) ? (int) $row['document_id'] : null,
            'original_name' => (string) ($row['original_name'] ?? ''),
            'stored_name'   => (string) ($row['stored_name'] ?? ''),
            'mime_type'     => (string) ($row['mime_type'] ?? ''),
            'size_bytes'    => isset($row['size_bytes']) ? (int) $row['size_bytes'] : 0,
            'sha256'        => (string) ($row['sha256'] ?? ''),
            'created_at'    => (string) ($row['created_at'] ?? ''),
            'download_url'  => '/api/files/' . (string) ($row['uuid'] ?? '') . '/download',
        ];
    }

    private static function storageRoot(): string
    {
        return dirname(__DIR__, 2) . '/storage/files';
    }

    private static function detectMime(string $path): string
    {
        if (class_exists(\finfo::class)) {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime  = $finfo->file($path);
            return is_string($mime) ? strtolower($mime) : 'application/octet-stream';
        }

        $mime = function_exists('mime_content_type') ? @mime_content_type($path) : false;
        return is_string($mime) ? strtolower($mime) : 'application/octet-stream';
    }

    private static function safeOriginalName(string $name): string
    {
        $name = str_replace(["\0", "\r", "\n", '/', '\\'], ' ', $name);
        $name = trim((string) preg_replace('/\s+/', ' ', $name));
        return $name === '' ? 'fichier' : mb_substr($name, 0, 255);
    }

    private static function uploadErrorMessage(int $error): string
    {
        return match ($error) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Le fichier dépasse la taille maximale autorisée.',
            UPLOAD_ERR_PARTIAL => 'Le transfert du fichier est incomplet. Réessayez.',
            UPLOAD_ERR_NO_FILE => 'Aucun fichier reçu.',
            UPLOAD_ERR_NO_TMP_DIR => 'Le dossier temporaire du serveur est indisponible.',
            UPLOAD_ERR_CANT_WRITE => 'Le serveur n’a pas pu écrire le fichier.',
            default => 'Le téléversement du fichier a échoué.',
        };
    }
}
