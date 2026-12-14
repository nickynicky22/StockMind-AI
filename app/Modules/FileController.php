<?php
declare(strict_types=1);

namespace App\Modules;

use App\Core\Auth;
use App\Core\BusinessException;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Services\FileService;

/**
 * FileController — fichiers joints à la base documentaire.
 *
 * Les permissions sont portées par les routes : documents.view pour lire et
 * télécharger, documents.update pour ajouter et supprimer. Un rôle en lecture
 * seule ne peut donc jamais téléverser, même s'il forge la requête.
 */
final class FileController extends Controller
{
    /** POST /api/documents/{id}/files */
    public function upload(Request $request, string $id): Response
    {
        if (!$this->documentExists((int) $id)) {
            return Response::notFound('Document introuvable.');
        }

        $file = $request->file('file');
        if ($file === null) {
            return Response::validation(['file' => ['Sélectionnez un fichier à joindre.']]);
        }

        try {
            $stored = FileService::store($file, (int) $id, Auth::id());
        } catch (BusinessException $e) {
            return $e->response();
        }

        return Response::created($stored, 'Fichier joint au document.');
    }

    /** GET /api/documents/{id}/files */
    public function listForDocument(Request $request, string $id): Response
    {
        if (!$this->documentExists((int) $id)) {
            return Response::notFound('Document introuvable.');
        }

        return Response::success(FileService::forDocument((int) $id));
    }

    /** GET /api/files/{uuid}/download */
    public function download(Request $request, string $uuid): Response
    {
        $file = FileService::find($uuid);
        if ($file === null) {
            return Response::notFound('Fichier introuvable.');
        }

        try {
            $path = FileService::pathFor($file);
        } catch (BusinessException $e) {
            return $e->response();
        }

        if (!is_file($path) || !is_readable($path)) {
            return Response::notFound('Le fichier physique est introuvable.');
        }

        $content = file_get_contents($path);
        if ($content === false) {
            return Response::serverError('Le fichier n’a pas pu être lu.');
        }

        $name = (string) ($file['original_name'] ?? 'fichier');
        $ascii = preg_replace('/[^A-Za-z0-9._-]/', '_', $name) ?: 'fichier';

        return new Response(200, $content, [
            'Content-Type' => (string) ($file['mime_type'] ?? 'application/octet-stream'),
            'Content-Length' => (string) strlen($content),
            'Content-Disposition' => 'attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name),
            'X-Content-Type-Options' => 'nosniff',
            'X-Download-Options' => 'noopen',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** DELETE /api/files/{uuid} */
    public function destroy(Request $request, string $uuid): Response
    {
        try {
            $file = FileService::delete($uuid, Auth::id());
        } catch (BusinessException $e) {
            return $e->response();
        }

        return Response::success(['id' => $file['id'] ?? null], 'Fichier supprimé.');
    }

    private function documentExists(int $id): bool
    {
        return (int) Database::scalar('SELECT COUNT(*) FROM documents WHERE id = :id', [':id' => $id]) > 0;
    }
}
