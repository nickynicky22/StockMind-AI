<?php
declare(strict_types=1);

namespace App\Modules;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\EventBus;
use App\Core\Request;
use App\Core\Response;
use App\Services\StockService;
use App\Services\WmsService;

/**
 * InventoryController — stock, traçabilité des mouvements, inventaires et WMS.
 */
final class InventoryController extends Controller
{
    /* ------------------------------------------------------------------ *
     *  Consultation du stock
     * ------------------------------------------------------------------ */

    /** GET /api/stock/summary */
    public function summary(Request $request): Response
    {
        return Response::success(StockService::summary(
            $request->queryInt('warehouse_id') ?: null,
            $request->queryInt('category_id') ?: null
        ));
    }

    /** GET /api/stock/items — niveaux de stock détaillés (emplacement × lot) */
    public function items(Request $request): Response
    {
        $page    = $this->page($request);
        $perPage = $this->perPage($request);
        $where   = ['p.deleted_at IS NULL'];
        $params  = [];

        $search = $request->query('search');
        if (is_string($search) && trim($search) !== '') {
            $where[] = '(p.name LIKE :s0 OR p.sku LIKE :s1)';
            $term = '%' . trim($search) . '%';
            $params[':s0'] = $term;
            $params[':s1'] = $term;
        }

        foreach ([
            'warehouse_id' => 'si.warehouse_id',
            'category_id'  => 'p.category_id',
            'product_id'   => 'si.product_id',
            'location_id'  => 'si.location_id',
            'lot_id'       => 'si.lot_id',
        ] as $key => $column) {
            $value = $request->queryInt($key);
            if ($value > 0) {
                $where[] = "{$column} = :{$key}";
                $params[":{$key}"] = $value;
            }
        }

        if ((string) $request->query('only_available', '') === '1') {
            $where[] = '(si.qty_on_hand - si.qty_reserved - si.qty_blocked) > 0';
        }

        $clause = implode(' AND ', $where);
        $base = "FROM stock_items si
                 JOIN products p ON p.id = si.product_id
                 JOIN locations l ON l.id = si.location_id
                 JOIN warehouses w ON w.id = si.warehouse_id
                 LEFT JOIN lots lot ON lot.id = si.lot_id
                 LEFT JOIN product_variants pv ON pv.id = si.variant_id
                 WHERE {$clause}";

        $total = (int) Database::scalar("SELECT COUNT(*) {$base}", $params);
        $rows  = Database::select(
            "SELECT si.id, si.product_id, si.variant_id, si.lot_id, si.location_id, si.warehouse_id,
                    si.qty_on_hand, si.qty_reserved, si.qty_blocked, si.qty_in_transit,
                    si.qty_in_receiving, si.qty_in_preparation, si.unit_cost,
                    (si.qty_on_hand - si.qty_reserved - si.qty_blocked) AS qty_available,
                    (si.qty_on_hand * si.unit_cost) AS stock_value,
                    si.last_movement_at, si.last_count_at,
                    p.sku, p.name AS product_name, p.reorder_point, p.safety_stock,
                    pv.name AS variant_name,
                    l.code AS location_code, l.full_code AS location_full_code,
                    w.name AS warehouse_name,
                    lot.lot_number, lot.expiry_date
             {$base}
             ORDER BY p.name ASC, w.name ASC, l.code ASC
             LIMIT {$perPage} OFFSET " . (($page - 1) * $perPage),
            $params
        );

        return Response::paginated([
            'data' => $rows,
            'meta' => [
                'page' => $page, 'per_page' => $perPage, 'total' => $total,
                'total_pages' => $perPage > 0 ? (int) ceil($total / $perPage) : 0,
            ],
        ]);
    }

    /** GET /api/stock/availability/{productId} */
    public function availability(Request $request, string $productId): Response
    {
        $data = StockService::availability((int) $productId);
        if (($data['product']['id'] ?? null) === null && ($data['products'] ?? []) === []) {
            return Response::notFound('Produit introuvable.');
        }
        return Response::success($data);
    }

    /** GET /api/stock/movements */
    public function movements(Request $request): Response
    {
        return Response::paginated(StockService::movements(
            $this->filters($request, [
                'product_id', 'warehouse_id', 'location_id', 'movement_type',
                'direction', 'source_type', 'user_id', 'date_from', 'date_to',
                'lot_id', 'reference', 'search',
            ]),
            $this->page($request),
            $this->perPage($request, 50)
        ));
    }

    /** GET /api/stock/movements/{id} — fiche de traçabilité complète */
    public function movementDetail(Request $request, string $id): Response
    {
        $movement = Database::selectOne(
            "SELECT m.*, p.sku, p.name AS product_name, u.username, u.first_name, u.last_name,
                    fl.code AS from_location_code, tl.code AS to_location_code,
                    fw.name AS from_warehouse_name, tw.name AS to_warehouse_name,
                    lot.lot_number
             FROM stock_movements m
             JOIN products p ON p.id = m.product_id
             LEFT JOIN users u ON u.id = m.user_id
             LEFT JOIN locations fl ON fl.id = m.from_location_id
             LEFT JOIN locations tl ON tl.id = m.to_location_id
             LEFT JOIN warehouses fw ON fw.id = m.from_warehouse_id
             LEFT JOIN warehouses tw ON tw.id = m.to_warehouse_id
             LEFT JOIN lots lot ON lot.id = m.lot_id
             WHERE m.id = :id",
            [':id' => $id]
        );

        if ($movement === null) {
            return Response::notFound('Mouvement introuvable.');
        }

        return Response::success($movement);
    }

    /** GET /api/stock/expiring — produits proches de la péremption */
    public function expiring(Request $request): Response
    {
        $days = max(1, min($request->queryInt('days', 60), 365));

        $rows = Database::select(
            "SELECT * FROM v_expiring_stock WHERE days_to_expiry <= :d ORDER BY expiry_date ASC LIMIT 500",
            [':d' => $days]
        );

        return Response::success(['days' => $days, 'items' => $rows]);
    }

    /** GET /api/stock/valuation — valorisation par catégorie / entrepôt */
    public function valuation(Request $request): Response
    {
        $byWarehouse = Database::select(
            "SELECT w.id, w.name, COUNT(DISTINCT si.product_id) AS produits,
                    SUM(si.qty_on_hand) AS quantite,
                    SUM(si.qty_on_hand * si.unit_cost) AS valeur
             FROM stock_items si
             JOIN warehouses w ON w.id = si.warehouse_id
             GROUP BY w.id, w.name
             ORDER BY valeur DESC"
        );

        $byCategory = Database::select(
            "SELECT c.id, c.name, COUNT(DISTINCT si.product_id) AS produits,
                    SUM(si.qty_on_hand) AS quantite,
                    SUM(si.qty_on_hand * si.unit_cost) AS valeur
             FROM stock_items si
             JOIN products p ON p.id = si.product_id
             JOIN categories c ON c.id = p.category_id
             GROUP BY c.id, c.name
             ORDER BY valeur DESC"
        );

        $totals = Database::selectOne(
            "SELECT SUM(qty_on_hand * unit_cost) AS valeur_totale,
                    SUM(qty_on_hand) AS quantite_totale,
                    COUNT(DISTINCT product_id) AS nombre_produits,
                    COUNT(DISTINCT location_id) AS nombre_emplacements
             FROM stock_items"
        ) ?? [];

        return Response::success([
            'totaux'            => $totals,
            'par_entrepot'      => $byWarehouse,
            'par_categorie'     => $byCategory,
        ]);
    }

    /* ------------------------------------------------------------------ *
     *  Mouvements : opérations d'écriture (via StockService)
     * ------------------------------------------------------------------ */

    /** POST /api/stock/movements */
    public function createMovement(Request $request): Response
    {
        [$ok, $data] = $this->validate($request, [
            'product_id'       => 'required|integer',
            'quantity'         => 'required|numeric',
            'movement_type'    => 'required|string|max:40',
            'from_location_id' => 'sometimes|integer',
            'to_location_id'   => 'sometimes|integer',
            'reason'           => 'sometimes|string|max:255',
        ], [
            'product_id' => 'produit', 'quantity' => 'quantité', 'movement_type' => 'type de mouvement',
        ]);

        if (!$ok) {
            return $data;
        }

        return Response::created(StockService::applyMovement($data), 'Mouvement enregistré.');
    }

    /** POST /api/stock/adjust — ajustement d'inventaire manuel */
    public function adjust(Request $request): Response
    {
        [$ok, $data] = $this->validate($request, [
            'product_id'  => 'required|integer',
            'location_id' => 'required|integer',
            'quantity'    => 'required|numeric',
            'direction'   => 'required|string|in:IN,OUT',
            'reason'      => 'required|string|max:255',
        ], ['product_id' => 'produit', 'location_id' => 'emplacement', 'quantity' => 'quantité', 'direction' => 'sens', 'reason' => 'motif']);

        if (!$ok) {
            return $data;
        }

        return Response::created(StockService::adjust(
            (int) $data['product_id'],
            (int) $data['location_id'],
            (float) $data['quantity'],
            (string) $data['direction'],
            (string) $data['reason']
        ), 'Ajustement appliqué.');
    }

    /** POST /api/stock/transfer */
    public function transfer(Request $request): Response
    {
        return Response::created(StockService::transfer($request->all()), 'Transfert enregistré.');
    }

    /** POST /api/stock/putaway */
    public function putaway(Request $request): Response
    {
        [$ok, $data] = $this->validate($request, [
            'product_id'       => 'required|integer',
            'from_location_id' => 'required|integer',
            'to_location_id'   => 'required|integer',
            'quantity'         => 'required|numeric',
        ]);
        if (!$ok) {
            return $data;
        }

        return Response::created(StockService::putaway(
            (int) $data['product_id'],
            (int) $data['from_location_id'],
            (int) $data['to_location_id'],
            (float) $data['quantity']
        ), 'Rangement effectué.');
    }

    /** POST /api/stock/reserve */
    public function reserve(Request $request): Response
    {
        [$ok, $data] = $this->validate($request, [
            'product_id'  => 'required|integer',
            'location_id' => 'required|integer',
            'quantity'    => 'required|numeric',
        ]);
        if (!$ok) {
            return $data;
        }

        $id = StockService::reserve(
            (int) $data['product_id'],
            (int) $data['location_id'],
            (float) $data['quantity'],
            $request->only(['source_type', 'source_id', 'source_reference'])
        );

        return Response::created(['reservation_id' => $id], 'Stock réservé.');
    }

    /** POST /api/stock/release */
    public function release(Request $request): Response
    {
        [$ok, $data] = $this->validate($request, [
            'reservation_id' => 'required|integer',
            'quantity'       => 'required|numeric',
        ]);
        if (!$ok) {
            return $data;
        }

        StockService::releaseReservation(
            (int) $data['reservation_id'],
            (float) $data['quantity'],
            (string) $request->input('mode', 'RELEASED')
        );

        return Response::success(null, 'Réservation libérée.');
    }

    /** POST /api/stock/block et /api/stock/unblock */
    public function block(Request $request, bool $blocked = true): Response
    {
        [$ok, $data] = $this->validate($request, [
            'product_id'  => 'required|integer',
            'location_id' => 'required|integer',
            'quantity'    => 'required|numeric',
            'reason'      => 'required|string|max:255',
            'lot_id'      => 'sometimes|integer',
        ]);
        if (!$ok) {
            return $data;
        }

        $result = $blocked
            ? StockService::block((int) $data['product_id'], (int) $data['location_id'], (float) $data['quantity'], (string) $data['reason'], isset($data['lot_id']) ? (int) $data['lot_id'] : null)
            : StockService::unblock((int) $data['product_id'], (int) $data['location_id'], (float) $data['quantity'], (string) $data['reason'], isset($data['lot_id']) ? (int) $data['lot_id'] : null);

        return Response::success($result, $blocked ? 'Stock bloqué.' : 'Stock débloqué.');
    }

    public function unblock(Request $request): Response
    {
        return $this->block($request, false);
    }

    /* ------------------------------------------------------------------ *
     *  Inventaires
     * ------------------------------------------------------------------ */

    /** GET /api/inventories */
    public function inventories(Request $request): Response
    {
        $page    = $this->page($request);
        $perPage = $this->perPage($request);
        $where   = ['1=1'];
        $params  = [];

        if (($status = $request->query('status')) !== null && $status !== '') {
            $where[] = 'i.status = :status';
            $params[':status'] = $status;
        }
        if (($wid = $request->queryInt('warehouse_id')) > 0) {
            $where[] = 'i.warehouse_id = :wid';
            $params[':wid'] = $wid;
        }
        if (($type = $request->query('inventory_type')) !== null && $type !== '') {
            $where[] = 'i.inventory_type = :type';
            $params[':type'] = $type;
        }

        $clause = implode(' AND ', $where);
        $total = (int) Database::scalar("SELECT COUNT(*) FROM inventories i WHERE {$clause}", $params);

        $rows = Database::select(
            "SELECT i.*, w.name AS warehouse_name, z.name AS zone_name,
                    u.first_name, u.last_name
             FROM inventories i
             JOIN warehouses w ON w.id = i.warehouse_id
             LEFT JOIN zones z ON z.id = i.zone_id
             LEFT JOIN users u ON u.id = i.validated_by
             WHERE {$clause}
             ORDER BY i.created_at DESC
             LIMIT {$perPage} OFFSET " . (($page - 1) * $perPage),
            $params
        );

        return Response::paginated([
            'data' => $rows,
            'meta' => ['page' => $page, 'per_page' => $perPage, 'total' => $total,
                       'total_pages' => $perPage > 0 ? (int) ceil($total / $perPage) : 0],
        ]);
    }

    /** POST /api/inventories — ouvre une campagne d'inventaire (snapshot du stock) */
    public function createInventory(Request $request): Response
    {
        [$ok, $data] = $this->validate($request, [
            'warehouse_id'   => 'required|integer',
            // Valeurs alignées sur l'énumération réelle de la colonne
            // inventories.inventory_type.
            'inventory_type' => 'required|string|in:FULL,CYCLE,SPOT,ABC,BLIND',
            'zone_id'        => 'sometimes|integer',
            'category_id'    => 'sometimes|integer',
            'planned_date'   => 'sometimes|string',
        ]);
        if (!$ok) {
            return $data;
        }

        $warehouseId = (int) $data['warehouse_id'];
        $zoneId      = isset($data['zone_id']) ? (int) $data['zone_id'] : null;
        $categoryId  = isset($data['category_id']) ? (int) $data['category_id'] : null;

        return Database::transaction(function () use ($data, $warehouseId, $zoneId, $categoryId, $request) {
            $reference = $this->generateReference('INV', 'inventories');

            $inventoryId = Database::insert('inventories', [
                'reference'      => $reference,
                'warehouse_id'   => $warehouseId,
                'zone_id'        => $zoneId,
                'inventory_type' => $data['inventory_type'],
                'status'         => 'IN_PROGRESS',
                'scope_filter'   => json_encode(array_filter([
                    'zone_id' => $zoneId, 'category_id' => $categoryId,
                ]), JSON_UNESCAPED_UNICODE),
                'planned_date'   => $data['planned_date'] ?? today(),
                'started_at'     => now(),
                'created_by'     => Auth::id(),
            ]);

            // Snapshot : on fige le stock théorique à compter
            $lines = Database::select(
                "SELECT si.product_id, si.variant_id, si.lot_id, si.location_id, si.qty_on_hand
                 FROM stock_items si
                 JOIN products p ON p.id = si.product_id
                 WHERE si.warehouse_id = :wid
                   AND (:zid IS NULL OR si.location_id IN (SELECT id FROM locations WHERE zone_id = :zid2))
                   AND (:cid IS NULL OR p.category_id = :cid2)
                 ORDER BY si.location_id ASC",
                [
                    ':wid' => $warehouseId,
                    ':zid' => $zoneId, ':zid2' => $zoneId,
                    ':cid' => $categoryId, ':cid2' => $categoryId,
                ]
            );

            $count = 0;
            foreach ($lines as $line) {
                Database::insert('inventory_lines', [
                    'inventory_id' => $inventoryId,
                    'product_id'   => $line['product_id'],
                    'variant_id'   => $line['variant_id'],
                    'lot_id'       => $line['lot_id'],
                    'location_id'  => $line['location_id'],
                    'qty_expected' => $line['qty_on_hand'],
                    'status'       => 'PENDING',
                ]);
                $count++;
            }

            Database::update('inventories', ['total_lines' => $count], 'id = :id', [':id' => $inventoryId]);

            Audit::log('CREATE', 'inventory', (string) $inventoryId, $reference, 'STOCK', 'INFO', null, [
                'warehouse_id' => $warehouseId, 'lignes' => $count, 'type' => $data['inventory_type'],
            ]);
            EventBus::emit('INVENTORY_STARTED', ['reference' => $reference, 'lignes' => $count], 'inventory', $inventoryId);

            return Response::created([
                'id' => $inventoryId, 'reference' => $reference, 'total_lines' => $count,
            ], "Inventaire {$reference} ouvert avec {$count} lignes.");
        });
    }

    /** GET /api/inventories/{id} */
    public function inventoryDetail(Request $request, string $id): Response
    {
        $inventory = Database::selectOne(
            "SELECT i.*, w.name AS warehouse_name FROM inventories i
             JOIN warehouses w ON w.id = i.warehouse_id WHERE i.id = :id",
            [':id' => $id]
        );

        if ($inventory === null) {
            return Response::notFound('Inventaire introuvable.');
        }

        // Filtre de recherche : le paramètre doit être présent dans la requête.
        // Un paramètre lié mais absent du SQL fait échouer PDO (« Invalid
        // parameter number ») et transforme la consultation d'un inventaire en
        // erreur serveur — l'écran de comptage devenait alors inutilisable.
        $search = trim((string) $request->query('q', ''));
        $filter = '';
        $params = [':id' => $id];

        // PDO n'accepte pas un même paramètre nommé plusieurs fois : un
        // marqueur distinct par comparaison.
        if ($search !== '') {
            $filter = ' AND (p.sku LIKE :q1 OR p.name LIKE :q2 OR l.code LIKE :q3 OR lot.lot_number LIKE :q4)';
            foreach ([':q1', ':q2', ':q3', ':q4'] as $marker) {
                $params[$marker] = '%' . $search . '%';
            }
        }

        $inventory['lignes'] = Database::select(
            "SELECT il.*, p.sku, p.name AS product_name, l.code AS location_code,
                    lot.lot_number
             FROM inventory_lines il
             JOIN products p ON p.id = il.product_id
             JOIN locations l ON l.id = il.location_id
             LEFT JOIN lots lot ON lot.id = il.lot_id
             WHERE il.inventory_id = :id" . $filter . "
             ORDER BY l.code ASC, p.name ASC",
            $params
        );

        return Response::success($inventory);
    }

    /** POST /api/inventories/{id}/count — saisie d'un comptage */
    public function countLine(Request $request, string $id): Response
    {
        [$ok, $data] = $this->validate($request, [
            'line_id'     => 'required|integer',
            'qty_counted' => 'required|numeric',
            'notes'       => 'sometimes|string|max:500',
        ]);
        if (!$ok) {
            return $data;
        }

        $inventory = Database::selectOne('SELECT * FROM inventories WHERE id = :id', [':id' => $id]);
        if ($inventory === null) {
            return Response::notFound('Inventaire introuvable.');
        }
        if (!in_array($inventory['status'], ['IN_PROGRESS', 'OPEN', 'REVIEW'], true)) {
            return Response::conflict('Cet inventaire n\'est plus modifiable.');
        }

        $line = Database::selectOne(
            'SELECT * FROM inventory_lines WHERE id = :lid AND inventory_id = :iid',
            [':lid' => (int) $data['line_id'], ':iid' => (int) $id]
        );
        if ($line === null) {
            return Response::notFound('Ligne d\'inventaire introuvable.');
        }

        return Database::transaction(function () use ($line, $data, $inventory) {
            $expected = (float) $line['qty_expected'];
            $counted  = (float) $data['qty_counted'];
            $variance = $counted - $expected;
            $unitCost = (float) Database::scalar(
                'SELECT unit_cost FROM stock_items WHERE product_id = :p AND location_id = :l LIMIT 1',
                [':p' => $line['product_id'], ':l' => $line['location_id']]
            );

            Database::update('inventory_lines', [
                'qty_counted'   => $counted,
                'variance'      => $variance,
                'variance_value' => $variance * $unitCost,
                'variance_pct'  => $expected != 0.0 ? round($variance / $expected * 100, 2) : ($counted != 0.0 ? 100 : 0),
                'status'        => $line['status'] === 'COUNTED' ? 'COUNTED_TWICE' : 'COUNTED',
                'counted_by'    => Auth::id(),
                'counted_at'    => now(),
                'counted_twice' => $line['status'] === 'COUNTED' ? 1 : 0,
                'notes'         => $data['notes'] ?? $line['notes'],
            ], 'id = :lid', [':lid' => (int) $data['line_id']]);

            // Recalcul des agrégats de la campagne
            $agg = Database::selectOne(
                "SELECT COUNT(*) AS total,
                        SUM(status <> 'PENDING') AS counted,
                        SUM(variance <> 0 AND status <> 'PENDING') AS gaps,
                        SUM(CASE WHEN variance <> 0 THEN variance_value ELSE 0 END) AS gap_value
                 FROM inventory_lines WHERE inventory_id = :iid",
                [':iid' => (int) $inventory['id']]
            ) ?? ['total' => 0, 'counted' => 0, 'gaps' => 0, 'gap_value' => 0];

            Database::update('inventories', [
                'counted_lines'  => (int) $agg['counted'],
                'lines_with_gap' => (int) $agg['gaps'],
                'total_gap_value' => (float) $agg['gap_value'],
            ], 'id = :iid', [':iid' => (int) $inventory['id']]);

            return Response::success([
                'line_id'  => (int) $data['line_id'],
                'variance' => $variance,
                'avancement' => [
                    'comptees' => (int) $agg['counted'],
                    'total'    => (int) $agg['total'],
                    'ecarts'   => (int) $agg['gaps'],
                ],
            ], $variance === 0.0 ? 'Comptage conforme.' : 'Écart détecté : ' . qty($variance) . '.');
        });
    }

    /** POST /api/inventories/{id}/validate — valide et applique les écarts */
    public function validateInventory(Request $request, string $id): Response
    {
        $inventory = Database::selectOne('SELECT * FROM inventories WHERE id = :id', [':id' => $id]);
        if ($inventory === null) {
            return Response::notFound('Inventaire introuvable.');
        }
        if (in_array($inventory['status'], ['VALIDATED', 'CANCELLED'], true)) {
            return Response::conflict('Cet inventaire est déjà clôturé.');
        }

        $lines = Database::select(
            "SELECT * FROM inventory_lines
             WHERE inventory_id = :id AND status <> 'PENDING' AND variance <> 0",
            [':id' => $id]
        );

        $applied = 0;
        $errors  = [];

        foreach ($lines as $line) {
            $variance = (float) $line['variance'];
            try {
                StockService::adjust(
                    (int) $line['product_id'],
                    (int) $line['location_id'],
                    abs($variance),
                    $variance > 0 ? 'IN' : 'OUT',
                    'Régularisation inventaire ' . $inventory['reference'],
                    ['lot_id' => $line['lot_id'], 'variant_id' => $line['variant_id'], 'source_id' => (int) $id]
                );
                $applied++;
                Database::update('inventory_lines', ['status' => 'VALIDATED'], 'id = :lid', [':lid' => (int) $line['id']]);
            } catch (\Throwable $e) {
                $errors[] = ['line_id' => (int) $line['id'], 'product_id' => (int) $line['product_id'], 'error' => $e->getMessage()];
            }
        }

        $counted = (int) Database::scalar('SELECT COUNT(*) FROM inventory_lines WHERE inventory_id = :id AND status <> \'PENDING\'', [':id' => $id]);
        $total   = max(1, (int) $inventory['total_lines']);
        $accuracy = round($counted / $total * 100, 2);

        Database::update('inventories', [
            'status'         => $errors === [] ? 'VALIDATED' : 'REVIEW',
            'completed_at'   => now(),
            'validated_by'   => Auth::id(),
            'validated_at'   => now(),
            'accuracy_rate'  => $accuracy,
        ], 'id = :id', [':id' => $id]);

        Audit::log('VALIDATE', 'inventory', (string) $id, (string) $inventory['reference'], 'STOCK', $errors === [] ? 'INFO' : 'WARNING', null, [
            'ajustements' => $applied, 'erreurs' => count($errors), 'taux_fiabilite' => $accuracy,
        ]);
        EventBus::emit('INVENTORY_VALIDATED', [
            'reference' => $inventory['reference'], 'ajustements' => $applied, 'taux_fiabilite' => $accuracy,
        ], 'inventory', (int) $id, $errors === [] ? 'INFO' : 'WARNING');

        return Response::success([
            'ajustements_appliques' => $applied,
            'erreurs'               => $errors,
            'taux_fiabilite'        => $accuracy,
        ], "Inventaire clôturé : {$applied} ajustement(s) appliqué(s).");
    }

    /* ------------------------------------------------------------------ *
     *  WMS
     * ------------------------------------------------------------------ */

    /** GET /api/wms/dashboard */
    public function wmsDashboard(Request $request): Response
    {
        return Response::success(WmsService::dashboard($request->queryInt('warehouse_id') ?: null));
    }

    /** GET /api/wms/tasks */
    public function tasks(Request $request): Response
    {
        return Response::paginated(WmsService::tasks(
            $this->filters($request, [
                'status', 'task_type', 'warehouse_id', 'assigned_to', 'priority',
                'date_from', 'date_to', 'search', 'source_reference',
            ]),
            $this->page($request),
            $this->perPage($request, 30)
        ));
    }

    /** GET /api/wms/tasks/{id} */
    public function taskDetail(Request $request, string $id): Response
    {
        $task = WmsService::taskDetail((int) $id);
        return $task === null ? Response::notFound('Tâche introuvable.') : Response::success($task);
    }

    /** POST /api/wms/tasks */
    public function createTask(Request $request): Response
    {
        [$ok, $data] = $this->validate($request, [
            'task_type'    => 'required|string|max:40',
            'warehouse_id' => 'required|integer',
            'lines'        => 'required|array',
        ], ['task_type' => 'type de tâche', 'warehouse_id' => 'entrepôt', 'lines' => 'lignes']);
        if (!$ok) {
            return $data;
        }

        $lines = is_array($data['lines']) ? $data['lines'] : [];
        if ($lines === []) {
            return Response::error('NO_LINES', 'Une tâche doit comporter au moins une ligne.', 422);
        }

        $header = $request->except(['lines']);
        $id = WmsService::createTask($header, $lines, Auth::id());

        return Response::created(['id' => $id], 'Tâche logistique créée.');
    }

    /**
     * POST /api/wms/tasks/{id}/assign | /start | /complete
     *
     * L'action est portée par le dernier segment du chemin, ce qui permet
     * à chaque transition d'avoir sa propre permission RBAC.
     */
    public function taskAction(Request $request, string $id): Response
    {
        $segments = explode('/', trim($request->path(), '/'));
        $action   = (string) end($segments);

        return match ($action) {
            'assign' => $this->assignTask($request, (int) $id),
            'start'  => WmsService::start((int) $id)
                ? Response::success(null, 'Tâche démarrée.')
                : Response::conflict('Cette tâche ne peut pas être démarrée.'),
            'complete' => Response::success(
                WmsService::completeTask((int) $id, $request->input('minutes') !== null ? (int) $request->input('minutes') : null),
                'Tâche terminée.'
            ),
            default => Response::notFound('Action logistique inconnue.'),
        };
    }

    private function assignTask(Request $request, int $taskId): Response
    {
        $userId = $request->input('user_id') !== null ? (int) $request->input('user_id') : Auth::id();
        return WmsService::assign($taskId, (int) $userId)
            ? Response::success(null, 'Tâche assignée.')
            : Response::conflict('Assignation impossible.');
    }

    /** POST /api/wms/lines/{lineId}/complete */
    public function completeLine(Request $request, string $lineId): Response
    {
        return Response::success(
            WmsService::completeLine((int) $lineId, $request->all()),
            'Ligne de tâche validée.'
        );
    }

    /** GET /api/wms/replenishment */
    public function replenishment(Request $request): Response
    {
        $warehouseId = $request->queryInt('warehouse_id');
        if ($warehouseId <= 0) {
            return Response::error('WAREHOUSE_REQUIRED', 'Le paramètre warehouse_id est requis.', 422);
        }

        return Response::success(WmsService::replenishmentNeeds(
            $warehouseId,
            (float) ($request->query('threshold') ?? 20)
        ));
    }

    /** POST /api/wms/replenishment/tasks */
    public function createReplenishmentTasks(Request $request): Response
    {
        $warehouseId = $request->input('warehouse_id') !== null ? (int) $request->input('warehouse_id') : 0;
        if ($warehouseId <= 0) {
            return Response::error('WAREHOUSE_REQUIRED', 'Le paramètre warehouse_id est requis.', 422);
        }

        $created = WmsService::createReplenishmentTasks($warehouseId, Auth::id());
        return Response::created(['taches_creees' => $created], "{$created} tâche(s) de réapprovisionnement créée(s).");
    }

    /** GET /api/wms/crossdock */
    public function crossdock(Request $request): Response
    {
        $warehouseId = $request->queryInt('warehouse_id');
        if ($warehouseId <= 0) {
            return Response::error('WAREHOUSE_REQUIRED', 'Le paramètre warehouse_id est requis.', 422);
        }
        return Response::success(WmsService::crossdockOpportunities($warehouseId));
    }

    /** POST /api/wms/allocate — propositions d'allocation pour un produit */
    public function allocate(Request $request): Response
    {
        [$ok, $data] = $this->validate($request, [
            'product_id'   => 'required|integer',
            'quantity'     => 'required|numeric',
            'warehouse_id' => 'required|integer',
        ]);
        if (!$ok) {
            return $data;
        }

        return Response::success(WmsService::allocate(
            (int) $data['product_id'],
            (float) $data['quantity'],
            (int) $data['warehouse_id'],
            $request->input('strategy') !== null ? (string) $request->input('strategy') : null
        ));
    }

    /** GET /api/wms/throughput */
    public function throughput(Request $request): Response
    {
        return Response::success(\App\Services\AnalyticsService::warehouseThroughput($request->queryInt('days', 30)));
    }
}
