<?php
declare(strict_types=1);

namespace App\Modules;

use App\Core\Auth;
use App\Core\Concerns\PaginatesSql;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Services\PurchasingService;
use App\Services\SalesService;

/**
 * FlowController — flux amont (achats) et aval (ventes).
 *
 * Toutes les écritures passent par les services métier : les règles de
 * gestion (statuts, réservations, mouvements de stock) restent centralisées.
 */
final class FlowController extends Controller
{
    use PaginatesSql;

    /**
     * Contrôle la structure des lignes avant tout appel au service métier.
     *
     * Sans ce garde-fou, une ligne incomplète provoquerait une erreur de clé
     * manquante (HTTP 500). On préfère une réponse 422 explicite et champs
     * fautifs mis en évidence.
     *
     * @param mixed                $lines
     * @param array<int,string>    $required
     */    private function validateLineItems(mixed $lines, array $required): ?Response
    {
        if (!is_array($lines) || $lines === []) {
            return Response::error('NO_LINES', 'Au moins une ligne est requise.', 422);
        }

        $errors = [];
        foreach (array_values($lines) as $index => $line) {
            if (!is_array($line)) {
                $errors["lines.{$index}"] = ['Ligne mal formée : un objet est attendu.'];
                continue;
            }
            foreach ($required as $field) {
                if (!array_key_exists($field, $line) || $line[$field] === '' || $line[$field] === null) {
                    $errors["lines.{$index}.{$field}"] = ["Le champ « {$field} » est obligatoire sur la ligne " . ($index + 1) . '.'];
                }
            }
        }

        if ($errors !== []) {
            return Response::validation($errors);
        }

        return null;
    }

    /* ================================================================== *
     *  ACHATS
     * ================================================================== */

    /** GET /api/purchasing/dashboard */
    public function purchasingDashboard(Request $request): Response
    {
        $days = $request->queryInt('days', 90);

        return Response::success([
            'demandes' => [
                'total'      => (int) Database::scalar('SELECT COUNT(*) FROM purchase_requests'),
                'a_valider'  => (int) Database::scalar("SELECT COUNT(*) FROM purchase_requests WHERE status IN ('PENDING','SUBMITTED')"),
                'montant'    => (float) Database::scalar("SELECT COALESCE(SUM(estimated_total),0) FROM purchase_requests WHERE status IN ('PENDING','SUBMITTED')"),
            ],
            'commandes' => [
                'total'      => (int) Database::scalar('SELECT COUNT(*) FROM purchase_orders'),
                'ouvertes'   => (int) Database::scalar("SELECT COUNT(*) FROM purchase_orders WHERE status NOT IN ('CLOSED','CANCELLED')"),
                'en_retard'  => (int) Database::scalar('SELECT COUNT(*) FROM purchase_orders WHERE is_late = 1 AND status NOT IN (\'CLOSED\',\'CANCELLED\')'),
                'montant_ouvert' => (float) Database::scalar("SELECT COALESCE(SUM(total_amount),0) FROM purchase_orders WHERE status NOT IN ('CLOSED','CANCELLED')"),
                'montant_periode' => (float) Database::scalar(
                    "SELECT COALESCE(SUM(total_amount),0) FROM purchase_orders WHERE order_date >= DATE_SUB(CURDATE(), INTERVAL :d DAY)",
                    [':d' => $days]
                ),
            ],
            'receptions' => [
                'total'    => (int) Database::scalar('SELECT COUNT(*) FROM goods_receipts'),
                'a_traiter' => (int) Database::scalar("SELECT COUNT(*) FROM goods_receipts WHERE status IN ('PENDING','IN_PROGRESS')"),
                'avec_ecart' => (int) Database::scalar('SELECT COUNT(*) FROM goods_receipts WHERE lines_with_gap > 0'),
            ],
            'fournisseurs' => [
                'total'      => (int) Database::scalar('SELECT COUNT(*) FROM suppliers WHERE deleted_at IS NULL'),
                'preferes'   => (int) Database::scalar('SELECT COUNT(*) FROM suppliers WHERE is_preferred = 1 AND deleted_at IS NULL'),
                'a_risque'   => (int) Database::scalar("SELECT COUNT(*) FROM suppliers WHERE risk_level IN ('HIGH','CRITICAL') AND deleted_at IS NULL"),
                'score_moyen' => round((float) Database::scalar('SELECT COALESCE(AVG(score_global),0) FROM suppliers WHERE deleted_at IS NULL'), 1),
            ],
            'top_fournisseurs' => Database::select(
                "SELECT id, code, name, score_global, score_timeliness, score_quality, risk_level
                 FROM suppliers WHERE deleted_at IS NULL AND score_global IS NOT NULL
                 ORDER BY score_global DESC LIMIT 10"
            ),
            'evolution' => Database::select(
                "SELECT DATE_FORMAT(order_date, '%Y-%m') AS periode,
                        COUNT(*) AS commandes, SUM(total_amount) AS montant
                 FROM purchase_orders
                 WHERE order_date >= DATE_SUB(CURDATE(), INTERVAL :d DAY)
                 GROUP BY periode ORDER BY periode ASC",
                [':d' => $days]
            ),
        ]);
    }

    /** GET /api/purchasing/requests */
    public function purchaseRequests(Request $request): Response
    {
        $where = ['1=1'];
        $params = [];
        $this->addEqual($where, $params, 'pr.status', $request->query('status'), 'status');
        $this->addEqual($where, $params, 'pr.warehouse_id', $request->queryInt('warehouse_id'), 'wid');
        $this->addEqual($where, $params, 'pr.supplier_id', $request->queryInt('supplier_id'), 'sid');
        $this->addEqual($where, $params, 'pr.priority', $request->query('priority'), 'prio');
        $this->addSearch($where, $params, ['pr.reference', 'pr.justification', 's.name'], is_string($request->query('search')) ? $request->query('search') : null);
        $this->addDateRange($where, $params, 'pr.created_at', $request->query('date_from'), $request->query('date_to'), 'created');

        return $this->paginateSql(
            'pr.*, w.name AS warehouse_name, s.name AS supplier_name,
             CONCAT(u.first_name, " ", u.last_name) AS requester_name,
             (SELECT COUNT(*) FROM purchase_request_lines l WHERE l.request_id = pr.id) AS lignes',
            'FROM purchase_requests pr
             LEFT JOIN warehouses w ON w.id = pr.warehouse_id
             LEFT JOIN suppliers s ON s.id = pr.supplier_id
             LEFT JOIN users u ON u.id = pr.requester_id
             WHERE ' . implode(' AND ', $where),
            $params,
            'pr.created_at DESC',
            $this->page($request),
            $this->perPage($request)
        );
    }

    /** POST /api/purchasing/requests */
    public function createPurchaseRequest(Request $request): Response
    {
        if (($invalid = $this->validateLineItems($request->input('lines'), ['product_id', 'quantity'])) !== null) {
            return $invalid;
        }

        $result = PurchasingService::createRequest($request->all(), Auth::id());
        return Response::created($result, $result['message'] ?? 'Demande d\'achat créée.');
    }

    /** GET /api/purchasing/requests/{id} */
    public function purchaseRequestDetail(Request $request, string $id): Response
    {
        $header = Database::selectOne(
            "SELECT pr.*, w.name AS warehouse_name, s.name AS supplier_name,
                    CONCAT(u.first_name, ' ', u.last_name) AS requester_name
             FROM purchase_requests pr
             LEFT JOIN warehouses w ON w.id = pr.warehouse_id
             LEFT JOIN suppliers s ON s.id = pr.supplier_id
             LEFT JOIN users u ON u.id = pr.requester_id
             WHERE pr.id = :id",
            [':id' => $id]
        );

        if ($header === null) {
            return Response::notFound('Demande introuvable.');
        }

        return Response::success([
            'demande' => $header,
            'lignes'  => Database::select(
                "SELECT l.*, p.sku, p.name AS product_name, u.symbol AS unit_symbol
                 FROM purchase_request_lines l
                 JOIN products p ON p.id = l.product_id
                 LEFT JOIN units u ON u.id = p.unit_id
                 WHERE l.request_id = :id ORDER BY l.id ASC",
                [':id' => $id]
            ),
        ]);
    }

    /** POST /api/purchasing/requests/{id}/decide */
    public function decidePurchaseRequest(Request $request, string $id): Response
    {
        $approved = filter_var($request->input('approved', false), FILTER_VALIDATE_BOOLEAN)
            || $request->input('decision') === 'APPROVED';

        $result = PurchasingService::decideRequest(
            (int) $id,
            $approved,
            (int) Auth::id(),
            $request->input('reason') !== null ? (string) $request->input('reason') : null
        );

        return Response::success($result, $result['message'] ?? 'Décision enregistrée.');
    }

    /** GET /api/purchasing/orders */
    public function purchaseOrders(Request $request): Response
    {
        $where = ['1=1'];
        $params = [];
        $this->addEqual($where, $params, 'po.status', $request->query('status'), 'status');
        $this->addEqual($where, $params, 'po.supplier_id', $request->queryInt('supplier_id'), 'sid');
        $this->addEqual($where, $params, 'po.warehouse_id', $request->queryInt('warehouse_id'), 'wid');
        if ((string) $request->query('late', '') === '1') {
            $where[] = 'po.is_late = 1';
        }
        $this->addSearch($where, $params, ['po.reference', 's.name'], is_string($request->query('search')) ? $request->query('search') : null);
        $this->addDateRange($where, $params, 'po.order_date', $request->query('date_from'), $request->query('date_to'), 'order');

        return $this->paginateSql(
            'po.*, s.name AS supplier_name, w.name AS warehouse_name,
             (SELECT COUNT(*) FROM purchase_order_lines l WHERE l.purchase_order_id = po.id) AS lignes,
             DATEDIFF(po.expected_date, CURDATE()) AS jours_restants',
            'FROM purchase_orders po
             LEFT JOIN suppliers s ON s.id = po.supplier_id
             LEFT JOIN warehouses w ON w.id = po.warehouse_id
             WHERE ' . implode(' AND ', $where),
            $params,
            'po.order_date DESC, po.id DESC',
            $this->page($request),
            $this->perPage($request)
        );
    }

    /** POST /api/purchasing/orders */
    public function createPurchaseOrder(Request $request): Response
    {
        // Les lignes peuvent venir soit du corps, soit d'une demande à convertir.
        //
        // Une demande fournie ne dispense pas de contrôler les lignes : dès que
        // le client en envoie, elles lui appartiennent et doivent être validées.
        // Sinon une ligne incomplète traverse le contrôleur et fait échouer le
        // service sur une clé absente — une erreur d'entrée transformée en 500.
        $lines = $request->input('lines');
        if (is_array($lines) && $lines !== []
            && ($invalid = $this->validateLineItems($lines, ['product_id', 'quantity'])) !== null) {
            return $invalid;
        }

        $result = PurchasingService::createOrder($request->all(), Auth::id());
        return Response::created($result, $result['message'] ?? 'Commande fournisseur créée.');
    }

    /** GET /api/purchasing/orders/{id} */
    public function purchaseOrderDetail(Request $request, string $id): Response
    {
        $header = Database::selectOne(
            "SELECT po.*, s.name AS supplier_name, s.email AS supplier_email,
                    w.name AS warehouse_name, cu.username AS created_by_name
             FROM purchase_orders po
             LEFT JOIN suppliers s ON s.id = po.supplier_id
             LEFT JOIN warehouses w ON w.id = po.warehouse_id
             LEFT JOIN users cu ON cu.id = po.created_by
             WHERE po.id = :id",
            [':id' => $id]
        );

        if ($header === null) {
            return Response::notFound('Commande fournisseur introuvable.');
        }

        return Response::success([
            'commande' => $header,
            'lignes'   => Database::select(
                "SELECT l.*, p.sku, p.name AS product_name,
                        (l.qty_ordered - l.qty_received) AS qty_restante
                 FROM purchase_order_lines l
                 JOIN products p ON p.id = l.product_id
                 WHERE l.purchase_order_id = :id ORDER BY l.line_number ASC",
                [':id' => $id]
            ),
            'receptions' => Database::select(
                'SELECT id, reference, status, receipt_date, total_lines, lines_with_gap FROM goods_receipts WHERE purchase_order_id = :id ORDER BY id DESC',
                [':id' => $id]
            ),
        ]);
    }

    /** POST /api/purchasing/orders/{id}/status */
    public function changePurchaseOrderStatus(Request $request, string $id): Response
    {
        [$ok, $data] = $this->validate($request, [
            'status' => 'required|string|max:40',
            'reason' => 'sometimes|string|max:500',
        ], ['status' => 'statut']);
        if (!$ok) {
            return $data;
        }

        $result = PurchasingService::changeOrderStatus(
            (int) $id,
            (string) $data['status'],
            Auth::id(),
            $data['reason'] ?? null
        );

        return Response::success($result, $result['message'] ?? 'Statut mis à jour.');
    }

    /** POST /api/purchasing/orders/{id}/receive — réception et contrôle */
    public function receivePurchaseOrder(Request $request, string $id): Response
    {
        $lines  = $request->input('lines');
        $header = $request->input('header');

        if (($invalid = $this->validateLineItems($lines, ['product_id', 'qty_received'])) !== null) {
            return $invalid;
        }

        $result = PurchasingService::receiveOrder(
            (int) $id,
            $lines,
            is_array($header) ? $header : [],
            Auth::id()
        );

        return Response::created($result, $result['message'] ?? 'Réception enregistrée.');
    }

    /** GET /api/purchasing/receipts */
    public function receipts(Request $request): Response
    {
        $where = ['1=1'];
        $params = [];
        $this->addEqual($where, $params, 'gr.status', $request->query('status'), 'status');
        $this->addEqual($where, $params, 'gr.supplier_id', $request->queryInt('supplier_id'), 'sid');
        $this->addEqual($where, $params, 'gr.warehouse_id', $request->queryInt('warehouse_id'), 'wid');
        if ((string) $request->query('with_gap', '') === '1') {
            $where[] = 'gr.lines_with_gap > 0';
        }
        $this->addSearch($where, $params, ['gr.reference', 'gr.delivery_note_ref', 's.name'], is_string($request->query('search')) ? $request->query('search') : null);
        $this->addDateRange($where, $params, 'gr.receipt_date', $request->query('date_from'), $request->query('date_to'), 'rec');

        return $this->paginateSql(
            'gr.*, s.name AS supplier_name, w.name AS warehouse_name, po.reference AS purchase_order_ref',
            'FROM goods_receipts gr
             LEFT JOIN suppliers s ON s.id = gr.supplier_id
             LEFT JOIN warehouses w ON w.id = gr.warehouse_id
             LEFT JOIN purchase_orders po ON po.id = gr.purchase_order_id
             WHERE ' . implode(' AND ', $where),
            $params,
            'gr.receipt_date DESC, gr.id DESC',
            $this->page($request),
            $this->perPage($request)
        );
    }

    /** GET /api/purchasing/receipts/{id} */
    public function receiptDetail(Request $request, string $id): Response
    {
        $header = Database::selectOne(
            "SELECT gr.*, s.name AS supplier_name, w.name AS warehouse_name,
                    po.reference AS purchase_order_ref
             FROM goods_receipts gr
             LEFT JOIN suppliers s ON s.id = gr.supplier_id
             LEFT JOIN warehouses w ON w.id = gr.warehouse_id
             LEFT JOIN purchase_orders po ON po.id = gr.purchase_order_id
             WHERE gr.id = :id",
            [':id' => $id]
        );

        if ($header === null) {
            return Response::notFound('Réception introuvable.');
        }

        $header['lignes'] = Database::select(
            "SELECT l.*, p.sku, p.name AS product_name, lf.full_code AS putaway_location_code
             FROM goods_receipt_lines l
             JOIN products p ON p.id = l.product_id
             LEFT JOIN locations lf ON lf.id = l.putaway_location_id
             WHERE l.receipt_id = :id ORDER BY l.id ASC",
            [':id' => $id]
        );

        return Response::success($header);
    }

    /** GET /api/purchasing/suppliers/{id}/score */
    public function supplierScore(Request $request, string $id): Response
    {
        return Response::success(PurchasingService::computeSupplierScore((int) $id));
    }

    /** POST /api/purchasing/suppliers/{id}/score — recalcule et historise
     *
     *  L'historisation appartient au service : il écrit la fiche de score de la
     *  période, remplace celle du même jour (clé unique fournisseur + période),
     *  met à jour le niveau de risque du fournisseur et émet l'événement. Un
     *  second insert ici violait cette clé unique au second calcul du jour et
     *  écrivait une valeur hors énumération dans `computed_by`. */
    public function computeSupplierScore(Request $request, string $id): Response
    {
        $score = PurchasingService::computeSupplierScore((int) $id);

        return Response::success($score, 'Score fournisseur recalculé et historisé.');
    }

    /** GET /api/purchasing/scorecards */
    public function scorecards(Request $request): Response
    {
        $where = ['1=1'];
        $params = [];
        $this->addEqual($where, $params, 'sc.supplier_id', $request->queryInt('supplier_id'), 'sid');

        return $this->paginateSql(
            'sc.*, s.name AS supplier_name, s.code AS supplier_code',
            'FROM supplier_scorecards sc
             JOIN suppliers s ON s.id = sc.supplier_id
             WHERE ' . implode(' AND ', $where),
            $params,
            'sc.computed_at DESC',
            $this->page($request),
            $this->perPage($request)
        );
    }

    /* ================================================================== *
     *  VENTES
     * ================================================================== */

    /** GET /api/sales/dashboard */
    public function salesDashboard(Request $request): Response
    {
        return Response::success(SalesService::dashboard($request->queryInt('days', 30)));
    }

    /** GET /api/sales/orders */
    public function salesOrders(Request $request): Response
    {
        $where = ['1=1'];
        $params = [];
        $this->addEqual($where, $params, 'so.status', $request->query('status'), 'status');
        $this->addEqual($where, $params, 'so.customer_id', $request->queryInt('customer_id'), 'cid');
        $this->addEqual($where, $params, 'so.warehouse_id', $request->queryInt('warehouse_id'), 'wid');
        $this->addEqual($where, $params, 'so.channel', $request->query('channel'), 'chan');
        $this->addEqual($where, $params, 'so.priority', $request->query('priority'), 'prio');
        if ((string) $request->query('backorder', '') === '1') {
            $where[] = 'so.has_backorder = 1';
        }
        $this->addSearch($where, $params, ['so.reference', 'so.tracking_number', 'c.name'], is_string($request->query('search')) ? $request->query('search') : null);
        $this->addDateRange($where, $params, 'so.order_date', $request->query('date_from'), $request->query('date_to'), 'order');

        return $this->paginateSql(
            'so.*, c.name AS customer_name, c.code AS customer_code, w.name AS warehouse_name,
             (SELECT COUNT(*) FROM sales_order_lines l WHERE l.sales_order_id = so.id) AS lignes',
            'FROM sales_orders so
             LEFT JOIN customers c ON c.id = so.customer_id
             LEFT JOIN warehouses w ON w.id = so.warehouse_id
             WHERE ' . implode(' AND ', $where),
            $params,
            'so.order_date DESC, so.id DESC',
            $this->page($request),
            $this->perPage($request)
        );
    }

    /** POST /api/sales/orders */
    public function createSalesOrder(Request $request): Response
    {
        $lines = $request->input('lines');
        if (($invalid = $this->validateLineItems($lines, ['product_id', 'quantity'])) !== null) {
            return $invalid;
        }

        $result = SalesService::createOrder($request->except(['lines']), $lines, Auth::id());
        return Response::created($result, $result['message'] ?? 'Commande client créée.');
    }

    /** GET /api/sales/orders/{id} */
    public function salesOrderDetail(Request $request, string $id): Response
    {
        $order = SalesService::orderDetail((int) $id);
        return $order === null ? Response::notFound('Commande introuvable.') : Response::success($order);
    }

    /** POST /api/sales/orders/{id}/reserve */
    public function reserveSalesOrder(Request $request, string $id): Response
    {
        $result = SalesService::reserveOrder((int) $id, Auth::id());
        return Response::success($result, $result['message'] ?? 'Traitement de réservation effectué.');
    }

    /** POST /api/sales/orders/{id}/ship */
    public function shipSalesOrder(Request $request, string $id): Response
    {
        $result = SalesService::shipOrder((int) $id, $request->all(), Auth::id());
        return Response::success($result, $result['message'] ?? 'Expédition enregistrée.');
    }

    /** POST /api/sales/orders/{id}/cancel */
    public function cancelSalesOrder(Request $request, string $id): Response
    {
        $reason = (string) ($request->input('reason') ?? 'Annulation demandée');
        $result = SalesService::cancelOrder((int) $id, $reason, Auth::id());
        return Response::success($result, $result['message'] ?? 'Commande annulée.');
    }

    /** GET /api/sales/deliveries */
    public function deliveries(Request $request): Response
    {
        $where = ['1=1'];
        $params = [];
        $this->addEqual($where, $params, 'd.status', $request->query('status'), 'status');
        $this->addEqual($where, $params, 'd.customer_id', $request->queryInt('customer_id'), 'cid');
        $this->addEqual($where, $params, 'd.carrier', $request->query('carrier'), 'carrier');
        $this->addSearch($where, $params, ['d.reference', 'd.tracking_number', 'c.name'], is_string($request->query('search')) ? $request->query('search') : null);
        $this->addDateRange($where, $params, 'd.created_at', $request->query('date_from'), $request->query('date_to'), 'created');

        return $this->paginateSql(
            'd.*, c.name AS customer_name, w.name AS warehouse_name, so.reference AS order_reference',
            'FROM deliveries d
             LEFT JOIN customers c ON c.id = d.customer_id
             LEFT JOIN warehouses w ON w.id = d.warehouse_id
             LEFT JOIN sales_orders so ON so.id = d.sales_order_id
             WHERE ' . implode(' AND ', $where),
            $params,
            'd.created_at DESC',
            $this->page($request),
            $this->perPage($request)
        );
    }

    /** POST /api/sales/deliveries/{id}/confirm */
    public function confirmDelivery(Request $request, string $id): Response
    {
        $result = SalesService::confirmDelivery(
            (int) $id,
            $request->input('received_by') !== null ? (string) $request->input('received_by') : null
        );

        return Response::success($result, $result['message'] ?? 'Livraison confirmée.');
    }

    /** GET /api/sales/backorders */
    public function backorders(Request $request): Response
    {
        $where = ['1=1'];
        $params = [];
        $this->addEqual($where, $params, 'b.status', $request->query('status'), 'status');
        $this->addEqual($where, $params, 'b.product_id', $request->queryInt('product_id'), 'pid');

        return $this->paginateSql(
            'b.*, p.sku, p.name AS product_name, so.reference AS order_reference,
             c.name AS customer_name, (b.qty_backordered - b.qty_fulfilled) AS qty_restante',
            'FROM backorders b
             JOIN products p ON p.id = b.product_id
             JOIN sales_orders so ON so.id = b.sales_order_id
             LEFT JOIN customers c ON c.id = so.customer_id
             WHERE ' . implode(' AND ', $where),
            $params,
            'b.priority DESC, b.expected_date ASC',
            $this->page($request),
            $this->perPage($request)
        );
    }

    /** GET /api/sales/returns */
    public function returns(Request $request): Response
    {
        $where = ['1=1'];
        $params = [];
        $this->addEqual($where, $params, 'r.status', $request->query('status'), 'status');
        $this->addEqual($where, $params, 'r.customer_id', $request->queryInt('customer_id'), 'cid');
        $this->addEqual($where, $params, 'r.return_reason', $request->query('return_reason'), 'reason');
        $this->addSearch($where, $params, ['r.reference', 'c.name'], is_string($request->query('search')) ? $request->query('search') : null);
        $this->addDateRange($where, $params, 'r.requested_at', $request->query('date_from'), $request->query('date_to'), 'req');

        return $this->paginateSql(
            'r.*, c.name AS customer_name, w.name AS warehouse_name,
             (SELECT COUNT(*) FROM customer_return_lines l WHERE l.return_id = r.id) AS lignes',
            'FROM customer_returns r
             LEFT JOIN customers c ON c.id = r.customer_id
             LEFT JOIN warehouses w ON w.id = r.warehouse_id
             WHERE ' . implode(' AND ', $where),
            $params,
            'r.requested_at DESC',
            $this->page($request),
            $this->perPage($request)
        );
    }

    /** POST /api/sales/returns */
    public function createReturn(Request $request): Response
    {
        $lines = $request->input('lines');
        if (($invalid = $this->validateLineItems($lines, ['product_id', 'quantity'])) !== null) {
            return $invalid;
        }

        $result = SalesService::createReturn($request->except(['lines']), $lines, Auth::id());
        return Response::created($result, $result['message'] ?? 'Retour client enregistré.');
    }

    /** GET /api/sales/returns/{id} */
    public function returnDetail(Request $request, string $id): Response
    {
        $header = Database::selectOne(
            "SELECT r.*, c.name AS customer_name, w.name AS warehouse_name
             FROM customer_returns r
             LEFT JOIN customers c ON c.id = r.customer_id
             LEFT JOIN warehouses w ON w.id = r.warehouse_id
             WHERE r.id = :id",
            [':id' => $id]
        );

        if ($header === null) {
            return Response::notFound('Retour introuvable.');
        }

        return Response::success([
            'retour' => $header,
            'lignes' => Database::select(
                "SELECT l.*, p.sku, p.name AS product_name
                 FROM customer_return_lines l
                 JOIN products p ON p.id = l.product_id
                 WHERE l.return_id = :id ORDER BY l.id ASC",
                [':id' => $id]
            ),
        ]);
    }

    /** POST /api/sales/returns/{id}/receive */
    public function receiveReturn(Request $request, string $id): Response
    {
        $result = SalesService::receiveReturn((int) $id, Auth::id());
        return Response::success($result, $result['message'] ?? 'Retour réceptionné.');
    }

    /** POST /api/sales/returns/{id}/process */
    public function processReturn(Request $request, string $id): Response
    {
        $decisions = $request->input('decisions');
        if (!is_array($decisions) || $decisions === []) {
            return Response::error('NO_DECISIONS', 'Aucune décision de traitement fournie.', 422);
        }

        $result = SalesService::processReturn((int) $id, $decisions, Auth::id());
        return Response::success($result, $result['message'] ?? 'Retour traité.');
    }
}
