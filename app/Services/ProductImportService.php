<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\EventBus;
use App\Core\Rbac;
use App\Core\Response;

/**
 * ProductImportService — importation CSV de produits avec validation ligne à ligne et aperçu des erreurs.
 */
final class ProductImportService
{
    /** Analyse et validation préalable d'un fichier CSV */
    public static function preview(string $csvContent): array
    {
        Rbac::require('products.create');

        // Nettoyage UTF-8 BOM
        if (str_starts_with($csvContent, "\xEF\xBB\xBF")) {
            $csvContent = substr($csvContent, 3);
        }

        $lines = preg_split('/\r\n|\r|\n/', trim($csvContent));
        if ($lines === false || count($lines) < 2) {
            return [
                'success'     => false,
                'message'     => 'Le fichier CSV est vide ou ne contient aucune ligne de données.',
                'total'       => 0,
                'valid_count' => 0,
                'error_count' => 0,
                'rows'        => [],
                'token'       => '',
            ];
        }

        // Détection du délimiteur (point-virgule ou virgule)
        $firstLine = $lines[0];
        $delimiter = substr_count($firstLine, ';') >= substr_count($firstLine, ',') ? ';' : ',';

        $rawHeaders = str_getcsv($firstLine, $delimiter);
        $headers = array_map(static fn (string $h): string => strtolower(trim($h)), $rawHeaders);

        // Correspondance des en-têtes
        $map = self::mapHeaders($headers);
        if (!isset($map['sku'], $map['name'])) {
            return [
                'success'     => false,
                'message'     => 'Colonnes obligatoires manquantes dans l\'en-tête : « sku » et « name » (ou « nom ») doivent être présents.',
                'total'       => 0,
                'valid_count' => 0,
                'error_count' => 0,
                'rows'        => [],
                'token'       => '',
            ];
        }

        // Chargement des référentiels pour validation des relations
        $categories = Database::select('SELECT id, code, name FROM categories');
        $brands     = Database::select('SELECT id, code, name FROM brands');
        $units      = Database::select('SELECT id, code FROM units');
        $existingSkus = array_column(Database::select('SELECT sku, id FROM products WHERE deleted_at IS NULL'), 'id', 'sku');

        $seenSkusInFile = [];
        $validatedRows  = [];
        $validCount     = 0;
        $errorCount     = 0;

        for ($i = 1; $i < count($lines); $i++) {
            $lineStr = trim($lines[$i]);
            if ($lineStr === '') {
                continue;
            }

            $cols = str_getcsv($lineStr, $delimiter);
            $rowNum = $i + 1;
            $rowErrors = [];

            $sku  = trim((string) ($cols[$map['sku']] ?? ''));
            $name = trim((string) ($cols[$map['name']] ?? ''));

            $purchasePrice = isset($map['purchase_price']) ? trim((string) ($cols[$map['purchase_price']] ?? '')) : '0';
            $sellingPrice  = isset($map['selling_price']) ? trim((string) ($cols[$map['selling_price']] ?? '')) : '0';
            $minStock      = isset($map['min_stock']) ? trim((string) ($cols[$map['min_stock']] ?? '')) : '0';
            $maxStock      = isset($map['max_stock']) ? trim((string) ($cols[$map['max_stock']] ?? '')) : '0';
            $categoryName  = isset($map['category']) ? trim((string) ($cols[$map['category']] ?? '')) : '';
            $brandName     = isset($map['brand']) ? trim((string) ($cols[$map['brand']] ?? '')) : '';
            $unitCode      = isset($map['unit']) ? trim((string) ($cols[$map['unit']] ?? '')) : 'U';
            $description   = isset($map['description']) ? trim((string) ($cols[$map['description']] ?? '')) : '';

            // Validation SKU
            if ($sku === '') {
                $rowErrors[] = 'SKU obligatoire';
            } elseif (strlen($sku) > 60) {
                $rowErrors[] = 'SKU trop long (max 60 caractères)';
            } elseif (isset($seenSkusInFile[$sku])) {
                $rowErrors[] = "SKU en doublon dans ce fichier (déjà vu ligne {$seenSkusInFile[$sku]})";
            } else {
                $seenSkusInFile[$sku] = $rowNum;
            }

            // Validation Nom
            if ($name === '') {
                $rowErrors[] = 'Nom du produit obligatoire';
            } elseif (strlen($name) > 255) {
                $rowErrors[] = 'Nom trop long (max 255 caractères)';
            }

            // Validation Prix
            $pp = str_replace(',', '.', $purchasePrice);
            if ($purchasePrice !== '' && (!is_numeric($pp) || (float) $pp < 0)) {
                $rowErrors[] = 'Prix d\'achat invalide (doit être numérique >= 0)';
            }
            $sp = str_replace(',', '.', $sellingPrice);
            if ($sellingPrice !== '' && (!is_numeric($sp) || (float) $sp < 0)) {
                $rowErrors[] = 'Prix de vente invalide (doit être numérique >= 0)';
            }

            // Validation Stocks
            if ($minStock !== '' && (!is_numeric($minStock) || (int) $minStock < 0)) {
                $rowErrors[] = 'Stock min invalide';
            }
            if ($maxStock !== '' && (!is_numeric($maxStock) || (int) $maxStock < 0)) {
                $rowErrors[] = 'Stock max invalide';
            }

            // Résolution Catégorie & Marque & Unité
            $categoryId = null;
            if ($categoryName !== '') {
                foreach ($categories as $cat) {
                    if (strcasecmp($cat['name'], $categoryName) === 0 || strcasecmp($cat['code'], $categoryName) === 0) {
                        $categoryId = (int) $cat['id'];
                        break;
                    }
                }
            }
            if ($categoryId === null && !empty($categories[0]['id'])) {
                $categoryId = (int) $categories[0]['id'];
            }

            $brandId = null;
            if ($brandName !== '') {
                foreach ($brands as $b) {
                    if (strcasecmp($b['name'], $brandName) === 0 || strcasecmp($b['code'], $brandName) === 0) {
                        $brandId = (int) $b['id'];
                        break;
                    }
                }
            }

            $unitId = null;
            if ($unitCode !== '') {
                foreach ($units as $u) {
                    if (strcasecmp($u['code'], $unitCode) === 0) {
                        $unitId = (int) $u['id'];
                        break;
                    }
                }
            }
            if ($unitId === null && !empty($units[0]['id'])) {
                $unitId = (int) $units[0]['id'];
            }

            $isUpdate = isset($existingSkus[$sku]);
            $status   = ($rowErrors === []) ? 'VALID' : 'INVALID';

            if ($status === 'VALID') {
                $validCount++;
            } else {
                $errorCount++;
            }

            $validatedRows[] = [
                'line'           => $rowNum,
                'sku'            => $sku,
                'name'           => $name,
                'category_id'    => $categoryId,
                'category_name'  => $categoryName ?: 'Général',
                'brand_id'       => $brandId,
                'brand_name'     => $brandName ?: '—',
                'unit_id'        => $unitId,
                'purchase_price' => (float) $pp,
                'selling_price'  => (float) $sp,
                'min_stock'      => (int) $minStock,
                'max_stock'      => (int) $maxStock,
                'description'    => $description,
                'is_update'      => $isUpdate,
                'status'         => $status,
                'errors'         => $rowErrors,
            ];
        }

        // Token d'import pour la confirmation
        $token = bin2hex(random_bytes(16));
        $cacheFile = sys_get_temp_dir() . '/sm_import_' . $token . '.json';
        file_put_contents($cacheFile, json_encode([
            'user_id' => Auth::id(),
            'created' => time(),
            'rows'    => array_filter($validatedRows, static fn (array $r): bool => $r['status'] === 'VALID'),
        ], JSON_UNESCAPED_UNICODE));

        return [
            'success'     => true,
            'token'       => $token,
            'total'       => count($validatedRows),
            'valid_count' => $validCount,
            'error_count' => $errorCount,
            'rows'        => $validatedRows,
        ];
    }

    /** Exécution et confirmation effective de l'import */
    public static function confirm(string $token, ?array $manualRows = null): array
    {
        Rbac::require('products.create');

        $rowsToImport = [];

        if ($token !== '') {
            $cacheFile = sys_get_temp_dir() . '/sm_import_' . $token . '.json';
            if (file_exists($cacheFile)) {
                $data = json_decode((string) file_get_contents($cacheFile), true);
                $rowsToImport = $data['rows'] ?? [];
                @unlink($cacheFile);
            }
        }

        if ($rowsToImport === [] && is_array($manualRows)) {
            $rowsToImport = array_filter($manualRows, static fn (array $r): bool => ($r['status'] ?? '') === 'VALID');
        }

        if ($rowsToImport === []) {
            return [
                'success'  => false,
                'message'  => 'Aucune ligne valide à importer ou jeton d\'import expiré.',
                'imported' => 0,
                'updated'  => 0,
            ];
        }

        $imported = 0;
        $updated  = 0;

        Database::transaction(function () use ($rowsToImport, &$imported, &$updated) {
            foreach ($rowsToImport as $row) {
                $sku = (string) $row['sku'];
                $existing = Database::selectOne('SELECT id, sku, name FROM products WHERE sku = :s AND deleted_at IS NULL', [':s' => $sku]);

                $data = [
                    'name'           => $row['name'],
                    'category_id'    => $row['category_id'] ?? null,
                    'brand_id'       => $row['brand_id'] ?? null,
                    'unit_id'        => $row['unit_id'] ?? 1,
                    'purchase_price' => $row['purchase_price'] ?? 0.0,
                    'selling_price'  => $row['selling_price'] ?? 0.0,
                    'min_stock'      => $row['min_stock'] ?? 0,
                    'max_stock'      => $row['max_stock'] ?? 0,
                    'description'    => $row['description'] ?? null,
                    'status'         => 'ACTIVE',
                    'updated_at'     => now(),
                ];

                if ($existing !== null) {
                    Database::update('products', $data, 'id = :id', [':id' => (int) $existing['id']]);
                    Audit::log('UPDATE', 'product', (string) $existing['id'], $row['name'], 'products', 'INFO');
                    EventBus::emit('PRODUCT_UPDATED', ['sku' => $sku, 'name' => $row['name']], 'product', (int) $existing['id']);
                    $updated++;
                } else {
                    $data['sku']        = $sku;
                    $data['uuid']       = uuid();
                    $data['created_at'] = now();
                    $newId = Database::insert('products', $data);
                    Audit::log('CREATE', 'product', (string) $newId, $row['name'], 'products', 'INFO');
                    EventBus::emit('PRODUCT_CREATED', ['sku' => $sku, 'name' => $row['name']], 'product', $newId);
                    $imported++;
                }
            }
        });

        Audit::log('IMPORT', 'product', null, "Importation CSV : {$imported} créé(s), {$updated} mis à jour", 'products', 'INFO', null, null, [
            'crees'      => $imported,
            'mis_a_jour' => $updated,
            'total'      => count($rowsToImport),
        ]);

        return [
            'success'  => true,
            'message'  => "{$imported} produit(s) créé(s) et {$updated} mis à jour avec succès.",
            'imported' => $imported,
            'updated'  => $updated,
            'total'    => count($rowsToImport),
        ];
    }

    /** Mappe les variantes d'en-tête françaises et anglaises */
    private static function mapHeaders(array $headers): array
    {
        $map = [];
        $aliases = [
            'sku'            => ['sku', 'code', 'reference', 'ref', 'code_produit', 'identifiant'],
            'name'           => ['name', 'nom', 'designation', 'libelle', 'titre', 'description_courte'],
            'category'       => ['category', 'categorie', 'cat', 'category_code', 'famille'],
            'brand'          => ['brand', 'marque', 'fabricant'],
            'unit'           => ['unit', 'unite', 'uom', 'code_unite'],
            'purchase_price' => ['purchase_price', 'prix_achat', 'cout_achat', 'pa', 'cost_price', 'cout'],
            'selling_price'  => ['selling_price', 'prix_vente', 'pv', 'prix', 'price'],
            'min_stock'      => ['min_stock', 'stock_min', 'seuil_min', 'seuil_alerte', 'minimum'],
            'max_stock'      => ['max_stock', 'stock_max', 'seuil_max', 'maximum'],
            'description'    => ['description', 'details', 'remarques'],
        ];

        foreach ($headers as $idx => $header) {
            foreach ($aliases as $key => $names) {
                if (!isset($map[$key]) && in_array($header, $names, true)) {
                    $map[$key] = $idx;
                    break;
                }
            }
        }

        return $map;
    }
}
