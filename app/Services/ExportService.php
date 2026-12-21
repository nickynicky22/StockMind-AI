<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Rbac;
use App\Core\Response;

/**
 * ExportService — exportation CSV et Excel (SpreadsheetML) des listes principales.
 */
final class ExportService
{
    /** Permissions requises par ressource */
    public const PERMISSION_MAP = [
        'products'    => 'products.view',
        'suppliers'   => 'suppliers.view',
        'customers'   => 'customers.view',
        'stock'       => 'stock.view',
        'movements'   => 'movements.view',
        'purchases'   => 'purchases.view',
        'sales'       => 'sales.view',
        'deliveries'  => 'sales.view',
        'returns'     => 'returns.view',
        'tasks'       => 'wms.view',
        'warehouses'  => 'warehouses.view',
        'inventories' => 'inventory.view',
        'alerts'      => 'alerts.view',
        'audit'       => 'audit.view',
    ];

    /** Export d'une ressource au format demandé */
    public static function export(string $resource, string $format = 'csv'): Response
    {
        $resource = strtolower($resource);
        if (!isset(self::PERMISSION_MAP[$resource])) {
            return Response::notFound("Ressource « {$resource} » non exportable.");
        }

        $perm = self::PERMISSION_MAP[$resource];
        if (!Rbac::can($perm)) {
            return Response::forbidden("Permission « {$perm} » requise pour exporter {$resource}.");
        }

        [$headers, $rows, $filename] = self::fetchData($resource);

        Audit::log('EXPORT', $resource, null, "Exportation {$format} de {$resource}", 'general', 'INFO', null, null, [
            'format' => $format,
            'lignes' => count($rows),
        ]);

        if (strtolower($format) === 'excel' || strtolower($format) === 'xls') {
            return self::asExcel($filename, $headers, $rows);
        }

        return self::asCsv($filename, $headers, $rows);
    }

    /** Génère un flux CSV UTF-8 avec BOM et séparateur point-virgule */
    public static function asCsv(string $filename, array $headers, array $rows): Response
    {
        $handle = fopen('php://memory', 'w+');
        // UTF-8 BOM pour détection automatique des accents par Microsoft Excel
        fputs($handle, "\xEF\xBB\xBF");

        fputcsv($handle, $headers, ';');
        foreach ($rows as $row) {
            $formatted = array_map(static function ($val) {
                if ($val === null) return '';
                if (is_bool($val)) return $val ? 'Oui' : 'Non';
                if (is_array($val)) return json_encode($val, JSON_UNESCAPED_UNICODE);
                return self::formulaSafe((string) $val);
            }, array_values($row));
            fputcsv($handle, $formatted, ';');
        }

        rewind($handle);
        $content = stream_get_contents($handle) ?: '';
        fclose($handle);

        return new Response(200, $content, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}.csv\"",
            'Cache-Control'       => 'no-store, no-cache, must-revalidate',
        ]);
    }

    /** Génère un document Excel SpreadsheetML natif (XML 2003 compatible toutes versions) */
    public static function asExcel(string $filename, array $headers, array $rows): Response
    {
        $escape = static fn (string $s): string => htmlspecialchars($s, ENT_XML1, 'UTF-8');

        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
        $xml .= "<?mso-application progid=\"Excel.Sheet\"?>\n";
        $xml .= "<Workbook xmlns=\"urn:schemas-microsoft-com:office:spreadsheet\"\n";
        $xml .= " xmlns:o=\"urn:schemas-microsoft-com:office:office\"\n";
        $xml .= " xmlns:x=\"urn:schemas-microsoft-com:office:excel\"\n";
        $xml .= " xmlns:ss=\"urn:schemas-microsoft-com:office:spreadsheet\">\n";
        $xml .= " <Styles>\n";
        $xml .= "  <Style ss:ID=\"Header\">\n";
        $xml .= "   <Font ss:Bold=\"1\" ss:Color=\"#FFFFFF\" ss:FontName=\"Segoe UI\" ss:Size=\"10\"/>\n";
        $xml .= "   <Interior ss:Color=\"#12556A\" ss:Pattern=\"Solid\"/>\n";
        $xml .= "   <Alignment ss:Horizontal=\"Center\" ss:Vertical=\"Center\"/>\n";
        $xml .= "  </Style>\n";
        $xml .= "  <Style ss:ID=\"CellText\">\n";
        $xml .= "   <Font ss:FontName=\"Segoe UI\" ss:Size=\"9\"/>\n";
        $xml .= "  </Style>\n";
        $xml .= "  <Style ss:ID=\"CellNum\">\n";
        $xml .= "   <Font ss:FontName=\"Segoe UI\" ss:Size=\"9\"/>\n";
        $xml .= "   <Alignment ss:Horizontal=\"Right\"/>\n";
        $xml .= "  </Style>\n";
        $xml .= " </Styles>\n";
        $xml .= " <Worksheet ss:Name=\"Export\">\n";
        $xml .= "  <Table>\n";

        // En-têtes
        $xml .= "   <Row ss:Height=\"24\">\n";
        foreach ($headers as $h) {
            $xml .= "    <Cell ss:StyleID=\"Header\"><Data ss:Type=\"String\">" . $escape((string) $h) . "</Data></Cell>\n";
        }
        $xml .= "   </Row>\n";

        // Lignes
        foreach ($rows as $row) {
            $xml .= "   <Row ss:Height=\"18\">\n";
            foreach (array_values($row) as $val) {
                if ($val === null || $val === '') {
                    $xml .= "    <Cell ss:StyleID=\"CellText\"><Data ss:Type=\"String\"></Data></Cell>\n";
                } elseif (is_numeric($val) && !str_starts_with((string) $val, '0') || $val === '0' || $val === 0) {
                    $xml .= "    <Cell ss:StyleID=\"CellNum\"><Data ss:Type=\"Number\">" . (float) $val . "</Data></Cell>\n";
                } else {
                    $text = is_bool($val) ? ($val ? 'Oui' : 'Non') : self::formulaSafe((string) $val);
                    $xml .= "    <Cell ss:StyleID=\"CellText\"><Data ss:Type=\"String\">" . $escape($text) . "</Data></Cell>\n";
                }
            }
            $xml .= "   </Row>\n";
        }

        $xml .= "  </Table>\n";
        $xml .= " </Worksheet>\n";
        $xml .= "</Workbook>\n";

        return new Response(200, $xml, [
            'Content-Type'        => 'application/vnd.ms-excel; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}.xls\"",
            'Cache-Control'       => 'no-store, no-cache, must-revalidate',
        ]);
    }

    /**
     * Neutralise une formule dans une cellule texte.
     *
     * Excel exécute une cellule CSV qui commence par =, +, -, @, tabulation
     * ou retour chariot. Un guillemet simple force le texte ; les nombres
     * négatifs restent des nombres.
     */
    private static function formulaSafe(string $value): string
    {
        $danger = preg_match('/^[=+@\t\r]/', $value) === 1
            || (str_starts_with($value, '-') && !is_numeric($value));

        return $danger ? "'" . $value : $value;
    }

    /** Récupère les données SQL brutes pour chaque ressource */
    private static function fetchData(string $resource): array
    {
        $date = date('Y-m-d_His');
        return match ($resource) {
            'products' => [
                ['ID', 'SKU', 'Nom du produit', 'Catégorie', 'Marque', 'Unité', "Prix d'achat (FCFA)", 'Prix de vente (FCFA)', 'Stock min', 'Stock max', 'Statut', 'Date de création'],
                Database::select(
                    'SELECT p.id, p.sku, p.name, COALESCE(c.name, "—") AS category, COALESCE(b.name, "—") AS brand,
                            COALESCE(u.code, "—") AS unit, p.cost_price AS purchase_price, p.selling_price, p.min_stock, p.max_stock,
                            CASE WHEN p.is_active = 1 THEN "ACTIF" ELSE "INACTIF" END AS status, p.created_at
                     FROM products p
                     LEFT JOIN categories c ON c.id = p.category_id
                     LEFT JOIN brands b ON b.id = p.brand_id
                     LEFT JOIN units u ON u.id = p.unit_id
                     WHERE p.deleted_at IS NULL ORDER BY p.id ASC'
                ),
                "produits_{$date}",
            ],
            'suppliers' => [
                ['ID', 'Code', 'Raison sociale', 'Email', 'Téléphone', 'N° TVA', 'Ville', 'Pays', 'Devise', 'Statut', 'Date création'],
                Database::select(
                    'SELECT s.id, s.code, s.name, s.email, s.phone, s.tax_id AS tax_number, s.city, s.country, s.currency, s.status, s.created_at
                     FROM suppliers s WHERE s.deleted_at IS NULL ORDER BY s.id ASC'
                ),
                "fournisseurs_{$date}",
            ],
            'customers' => [
                ['ID', 'Code', 'Nom / Raison sociale', 'Email', 'Téléphone', 'Type de client', 'Ville', 'Pays', 'Limite de crédit (FCFA)', 'Statut', 'Date création'],
                Database::select(
                    'SELECT c.id, c.code, c.name, c.email, c.phone, c.customer_type, c.city, c.country, c.credit_limit, c.status, c.created_at
                     FROM customers c WHERE c.deleted_at IS NULL ORDER BY c.id ASC'
                ),
                "clients_{$date}",
            ],
            'stock' => [
                ['ID', 'SKU', 'Produit', 'Entrepôt', 'Emplacement', 'Quantité totale', 'Réservée', 'Disponible', 'Coût unitaire (FCFA)', 'Valeur totale (FCFA)', 'Dernière mise à jour'],
                Database::select(
                    'SELECT s.id, p.sku, p.name AS product_name, w.name AS warehouse_name, COALESCE(l.code, "—") AS location_code,
                            s.qty_on_hand AS quantity, s.qty_reserved AS reserved_qty,
                            (s.qty_on_hand - s.qty_reserved - s.qty_blocked) AS available_qty,
                            s.unit_cost, ROUND(s.qty_on_hand * s.unit_cost, 2) AS total_value, s.updated_at
                     FROM stock_items s
                     JOIN products p ON p.id = s.product_id
                     JOIN warehouses w ON w.id = s.warehouse_id
                     LEFT JOIN locations l ON l.id = s.location_id
                     ORDER BY s.id ASC'
                ),
                "stocks_{$date}",
            ],
            'movements' => [
                ['ID', 'Référence', 'Type mouvement', 'SKU', 'Produit', 'Entrepôt', 'Quantité', 'Coût unitaire (FCFA)', 'Motif', 'Opérateur', 'Date & Heure'],
                Database::select(
                    'SELECT m.id, m.reference, m.movement_type, p.sku, p.name AS product_name, w.name AS warehouse_name,
                            m.quantity, m.unit_cost, COALESCE(m.reason_label, "—") AS reason, COALESCE(m.username, "système") AS username, m.performed_at AS created_at
                     FROM stock_movements m
                     JOIN products p ON p.id = m.product_id
                     LEFT JOIN warehouses w ON w.id = COALESCE(m.to_warehouse_id, m.from_warehouse_id)
                     ORDER BY m.id DESC LIMIT 2000'
                ),
                "mouvements_{$date}",
            ],
            'purchases' => [
                ['ID', 'N° Commande', 'Fournisseur', 'Date commande', 'Date prévue', 'Statut', 'Montant total', 'Devise', 'Créée par', 'Date création'],
                Database::select(
                    'SELECT po.id, po.reference AS po_number, s.name AS supplier_name, po.order_date, po.expected_date,
                            po.status, po.total_amount, po.currency, COALESCE(u.username, "—") AS created_by, po.created_at
                     FROM purchase_orders po
                     JOIN suppliers s ON s.id = po.supplier_id
                     LEFT JOIN users u ON u.id = po.created_by
                     ORDER BY po.id DESC'
                ),
                "achats_{$date}",
            ],
            'sales' => [
                ['ID', 'N° Commande', 'Client', 'Date commande', 'Statut', 'Montant total', 'Devise', 'Créée par', 'Date création'],
                Database::select(
                    'SELECT so.id, so.reference AS so_number, c.name AS customer_name, so.order_date, so.status,
                            so.total_amount, so.currency, COALESCE(u.username, "—") AS created_by, so.created_at
                     FROM sales_orders so
                     JOIN customers c ON c.id = so.customer_id
                     LEFT JOIN users u ON u.id = so.created_by
                     ORDER BY so.id DESC'
                ),
                "ventes_{$date}",
            ],
            'deliveries' => [
                ['ID', 'N° Livraison', 'N° Commande', 'Client', 'Transporteur', 'N° Suivi', 'Statut', 'Expédié le', 'Livré le'],
                Database::select(
                    'SELECT d.id, d.reference AS delivery_number, so.reference AS so_number, c.name AS customer_name,
                            COALESCE(d.carrier, "—") AS carrier, COALESCE(d.tracking_number, "—") AS tracking_number,
                            d.status, d.shipped_at, d.delivered_at
                     FROM deliveries d
                     JOIN sales_orders so ON so.id = d.sales_order_id
                     JOIN customers c ON c.id = so.customer_id
                     ORDER BY d.id DESC'
                ),
                "livraisons_{$date}",
            ],
            'returns' => [
                ['ID', 'N° Retour', 'N° Commande', 'Client', 'Statut', 'Motif', 'Valeur (FCFA)', 'Demandé le', 'Reçu le', 'Traité le'],
                Database::select(
                    'SELECT cr.id, cr.reference AS return_number, COALESCE(so.reference, "—") AS so_number, c.name AS customer_name, cr.status,
                            cr.return_reason AS reason, cr.total_value, cr.requested_at, cr.received_at, cr.processed_at
                     FROM customer_returns cr
                     LEFT JOIN sales_orders so ON so.id = cr.sales_order_id
                     JOIN customers c ON c.id = cr.customer_id
                     ORDER BY cr.id DESC'
                ),
                "retours_{$date}",
            ],
            'tasks' => [
                ['ID', 'Référence', 'Type de tâche', 'Entrepôt', 'Priorité', 'Statut', 'Assigné à', 'Créée le', 'Terminée le'],
                Database::select(
                    'SELECT t.id, t.reference, t.task_type, w.name AS warehouse_name, t.priority,
                            t.status, COALESCE(u.username, "Non assigné") AS assigned_to, t.created_at, t.completed_at
                     FROM warehouse_tasks t
                     JOIN warehouses w ON w.id = t.warehouse_id
                     LEFT JOIN users u ON u.id = t.assigned_to
                     ORDER BY t.id DESC'
                ),
                "taches_wms_{$date}",
            ],
            'warehouses' => [
                ['ID', 'Code', 'Nom', 'Ville', 'Pays', 'Actif', 'Date création'],
                Database::select(
                    'SELECT w.id, w.code, w.name, w.city, w.country, w.is_active, w.created_at
                     FROM warehouses w ORDER BY w.id ASC'
                ),
                "entrepots_{$date}",
            ],
            'inventories' => [
                ['ID', 'Référence', 'Entrepôt', 'Statut', 'Date prévue', 'Date validation', 'Créé par', 'Articles comptés', 'Écart total (FCFA)'],
                Database::select(
                    'SELECT s.id, s.reference, w.name AS warehouse_name, s.status, s.planned_date,
                            s.validated_at AS validation_date, COALESCE(u.username, "—") AS created_by,
                            s.counted_lines AS total_items_counted, s.total_gap_value AS total_variance_value
                     FROM inventories s
                     JOIN warehouses w ON w.id = s.warehouse_id
                     LEFT JOIN users u ON u.id = s.created_by
                     ORDER BY s.id DESC'
                ),
                "inventaires_{$date}",
            ],
            'alerts' => [
                ['ID', 'Règle', "Titre de l'alerte", 'Sévérité', 'Statut', 'Type entité', 'ID entité', 'Déclenchée le', 'Résolue le'],
                Database::select(
                    'SELECT a.id, a.alert_type AS rule_code, a.title, a.severity, a.status, a.entity_type, a.entity_id, a.triggered_at, a.resolved_at
                     FROM alerts a ORDER BY a.triggered_at DESC LIMIT 2000'
                ),
                "alertes_{$date}",
            ],
            'audit' => [
                ['ID', 'Référence', 'Utilisateur', 'Action', 'Type entité', 'ID entité', 'Libellé', 'Module', 'Sévérité', 'Adresse IP', 'Horodatage'],
                Database::select(
                    'SELECT a.id, a.reference, a.username, a.action, a.entity_type, a.entity_id,
                            COALESCE(a.entity_label, "—") AS entity_label, a.module, a.severity, a.ip_address, a.created_at
                     FROM audit_log a ORDER BY a.id DESC LIMIT 2000'
                ),
                "audit_{$date}",
            ],
            default => [[], [], "export_{$date}"],
        };
    }
}
