<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * StockStoryService — lecture narrative du stock.
 *
 * Toutes les données servent le récit de l'accueil, de la page Stock, de la
 * fiche produit, du parcours de réapprovisionnement et de la page de synthèse.
 * Aucune table n'est modifiée : ce service ne fait que lire les vues et tables
 * existantes (v_stock_availability, stock_movements, purchase_orders...).
 */
final class StockStoryService
{
    private const SEUIL_DORMANT_JOURS = 90;

    /** Situation générale + trois histoires : manque, dort, coûte. */
    public static function home(): array
    {
        $summary = StockService::summary();
        $kpis    = AnalyticsService::kpis();

        $mouvements = self::mouvementsParJour(14);
        $totalMvt   = 0;
        foreach ($mouvements as $jour) {
            $totalMvt += $jour['entrees'] + $jour['sorties'];
        }

        return [
            'valeur'           => (float) ($summary['valeur_totale'] ?? 0.0),
            'references'       => (int) ($summary['references_actives'] ?? 0),
            'ruptures'         => (int) ($summary['en_rupture'] ?? 0),
            'sous_seuil'       => (int) ($summary['sous_seuil'] ?? 0),
            'surstock'         => (int) ($summary['en_surstock'] ?? 0),
            'reserve'          => (float) ($summary['reserve'] ?? 0.0),
            'transit'          => (float) ($summary['en_transit'] ?? 0.0),
            'taux_service'     => (float) ($kpis['taux_service'] ?? 0.0),
            'commandes_retard' => (int) ($kpis['commandes_en_retard'] ?? 0),
            'couverture'       => (float) ($kpis['couverture_jours'] ?? 0.0),
            'rotation'         => (float) ($kpis['rotation_stock'] ?? 0.0),
            'mouvements_14j'   => $totalMvt,
            'manque'           => self::manque(5),
            'dormant'          => self::dormant(),
            'cout'             => self::cout(),
            'mouvements'       => $mouvements,
            'entrepots'        => self::valeurParEntrepot(),
            'categories'       => self::valeurParCategorie(),
            'top_produits'     => self::topProduits(6),
        ];
    }

    /** Données du récit complet (page /synthese). */
    public static function synthese(): array
    {
        $base = self::home();
        $base['manque'] = self::manque(10);
        $base['mouvements_30j'] = self::mouvementsParJour(30);
        $base['dormant_liste'] = self::dormant(6)['liste'];
        $base['derniers_mouvements'] = self::derniersMouvements(6);

        return $base;
    }

    /** Page Stock : ce qui va manquer, ce qui dort, ce qui coûte. */
    public static function stockPage(): array
    {
        return [
            'manque'    => self::manque(8),
            'dormant'   => self::dormant(),
            'cout'      => self::cout(),
            'entrepots' => self::valeurParEntrepot(),
        ];
    }

    /** Fiche produit : récit du stock d'une référence. */
    public static function produit(int $productId): array
    {
        $stock = Database::selectOne(
            "SELECT COALESCE(SUM(qty_on_hand),0) AS qty_on_hand,
                    COALESCE(SUM(qty_available),0) AS qty_available,
                    COALESCE(SUM(qty_reserved),0) AS qty_reserved,
                    COALESCE(SUM(qty_blocked),0) AS qty_blocked,
                    COALESCE(SUM(stock_value),0) AS valeur,
                    COALESCE(MAX(reorder_point),0) AS reorder_point,
                    COALESCE(MAX(max_stock),0) AS max_stock,
                    COALESCE(MAX(min_stock),0) AS min_stock,
                    COALESCE(MAX(abc_class),'NA') AS abc_class,
                    MAX(last_movement_at) AS dernier_mouvement
               FROM v_stock_availability
              WHERE product_id = :pid",
            [':pid' => $productId]
        ) ?? [];

        $entrepots = Database::select(
            "SELECT w.id, w.name,
                    COALESCE(SUM(a.qty_available),0) AS qty_available,
                    COALESCE(SUM(a.stock_value),0) AS valeur
               FROM v_stock_availability a
               JOIN warehouses w ON w.id = a.warehouse_id
              WHERE a.product_id = :pid
              GROUP BY w.id, w.name
              ORDER BY valeur DESC, w.name ASC",
            [':pid' => $productId]
        );

        $mouvements = Database::select(
            "SELECT reference, movement_type, direction, quantity, performed_at,
                    COALESCE(reason_label, '') AS reason_label
               FROM stock_movements
              WHERE product_id = :pid AND performed_at <= NOW()
              ORDER BY performed_at DESC
              LIMIT 8",
            [':pid' => $productId]
        );

        $sorties30 = (float) Database::scalar(
            "SELECT COALESCE(SUM(quantity),0)
               FROM stock_movements
              WHERE product_id = :pid AND direction = 'OUT'
                AND performed_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                AND performed_at <= NOW()",
            [':pid' => $productId]
        );

        $dispo = (float) ($stock['qty_available'] ?? 0.0);
        $seuil = (float) ($stock['reorder_point'] ?? 0.0);
        $max   = (float) ($stock['max_stock'] ?? 0.0);
        $etat  = 'disponible';
        if ($dispo <= 0) {
            $etat = 'rupture';
        } elseif ($seuil > 0 && $dispo <= $seuil) {
            $etat = 'sous_seuil';
        } elseif ($max > 0 && $dispo > $max) {
            $etat = 'surstock';
        }

        $couverture = $sorties30 > 0 ? $dispo / ($sorties30 / 30) : null;
        $aCommander = $etat === 'disponible' || $etat === 'surstock'
            ? 0
            : self::quantiteSuggeree($dispo, $seuil, $max, 0.0);

        return [
            'stock'             => $stock,
            'etat'              => $etat,
            'disponible'        => $dispo,
            'valeur'            => (float) ($stock['valeur'] ?? 0.0),
            'reorder_point'     => $seuil,
            'max_stock'         => $max,
            'entrepots'         => $entrepots,
            'mouvements'        => $mouvements,
            'sorties_30j'       => $sorties30,
            'couverture_jours'  => $couverture,
            'a_commander'       => $aCommander,
        ];
    }

    /** Parcours de réapprovisionnement : besoin → commande → réception. */
    public static function reappro(): array
    {
        $manque = self::manque(6);

        $statuts = [];
        foreach (Database::select(
            "SELECT status, COUNT(*) AS nb, COALESCE(SUM(total_amount),0) AS montant
               FROM purchase_orders
              GROUP BY status"
        ) as $ligne) {
            $statuts[(string) $ligne['status']] = [
                'nb'      => (int) $ligne['nb'],
                'montant' => (float) $ligne['montant'],
            ];
        }

        $enRetard = (int) Database::scalar(
            "SELECT COUNT(*) FROM purchase_orders
              WHERE is_late = 1 AND status NOT IN ('CLOSED','CANCELLED')
                OR (expected_date < CURDATE() AND status IN ('APPROVED','SENT','ACKNOWLEDGED','PARTIALLY_RECEIVED'))"
        );
        $ouvertes = (int) Database::scalar(
            "SELECT COUNT(*) FROM purchase_orders
              WHERE status NOT IN ('CLOSED','CANCELLED','RECEIVED')"
        );
        $recues = (int) Database::scalar("SELECT COUNT(*) FROM purchase_orders WHERE status = 'RECEIVED'");
        $demandesAValider = (int) Database::scalar(
            "SELECT COUNT(*) FROM purchase_requests WHERE status IN ('PENDING','SUBMITTED')"
        );
        $retards = Database::select(
            "SELECT po.reference, po.expected_date, po.total_amount, s.name AS supplier_name
               FROM purchase_orders po
               LEFT JOIN suppliers s ON s.id = po.supplier_id
              WHERE po.is_late = 1 AND po.status NOT IN ('CLOSED','CANCELLED')
              ORDER BY po.expected_date ASC
              LIMIT 4"
        );

        return [
            'manque'            => $manque,
            'nb_manque'         => count($manque),
            'ruptures'          => (int) StockService::summary()['en_rupture'],
            'sous_seuil'        => (int) StockService::summary()['sous_seuil'],
            'statuts'           => $statuts,
            'en_retard'         => $enRetard,
            'ouvertes'          => $ouvertes,
            'recues'            => $recues,
            'demandes_a_valider'=> $demandesAValider,
            'retards'           => $retards,
        ];
    }

    /* ------------------------------------------------------------------ */

    private static function quantiteSuggeree(float $dispo, float $seuil, float $max, float $reorderQty): int
    {
        $cible = $max > $dispo ? $max : $seuil;
        $quantite = max(0.0, $cible - $dispo);
        if ($reorderQty > 0 && $reorderQty > $quantite) {
            $quantite = $reorderQty;
        }
        return (int) max(0, ceil($quantite));
    }

    /** Produits en rupture ou sous leur point de commande, les plus urgents d'abord. */
    public static function manque(int $limite = 8): array
    {
        $lignes = Database::select(
            "SELECT p.id, p.sku, p.name, p.reorder_point, p.max_stock,
                    p.reorder_quantity, p.cost_price, p.lead_time_days,
                    COALESCE(SUM(a.qty_available),0) AS qty_available
               FROM products p
               LEFT JOIN v_stock_availability a ON a.product_id = p.id
              WHERE p.is_active = 1 AND p.deleted_at IS NULL
              GROUP BY p.id, p.sku, p.name, p.reorder_point, p.max_stock,
                       p.reorder_quantity, p.cost_price, p.lead_time_days
             HAVING qty_available <= p.reorder_point
              ORDER BY qty_available ASC, (p.reorder_point - qty_available) DESC
              LIMIT " . max(1, $limite)
        );

        $sorties = [];
        foreach ($lignes as $ligne) {
            $dispo = (float) $ligne['qty_available'];
            $seuil = (float) $ligne['reorder_point'];
            $max   = (float) $ligne['max_stock'];
            $sorties[] = [
                'id'            => (int) $ligne['id'],
                'sku'           => (string) $ligne['sku'],
                'nom'           => (string) $ligne['name'],
                'disponible'    => $dispo,
                'seuil'         => $seuil,
                'max'           => $max,
                'a_commander'   => self::quantiteSuggeree($dispo, $seuil, $max, (float) $ligne['reorder_quantity']),
                'valeur_manque' => max(0.0, ($max > 0 ? $max : $seuil) - $dispo) * (float) $ligne['cost_price'],
                'delai_jours'   => (int) $ligne['lead_time_days'],
                'rupture'       => $dispo <= 0,
            ];
        }
        return $sorties;
    }

    /** Références sans mouvement depuis 90 jours : le stock qui dort. */
    public static function dormant(?int $limiteListe = 5): array
    {
        $jours = self::SEUIL_DORMANT_JOURS;
        $lignes = Database::select(
            "SELECT p.id, p.sku, p.name,
                    SUM(a.stock_value) AS valeur,
                    SUM(a.qty_available) AS quantite,
                    MAX(a.last_movement_at) AS dernier_mouvement
               FROM v_stock_availability a
               JOIN products p ON p.id = a.product_id
              WHERE p.deleted_at IS NULL AND p.is_active = 1 AND a.qty_available > 0
              GROUP BY p.id, p.sku, p.name
             HAVING dernier_mouvement IS NULL
                 OR dernier_mouvement < DATE_SUB(CURDATE(), INTERVAL {$jours} DAY)
              ORDER BY valeur DESC"
        );

        $total = 0.0;
        foreach ($lignes as $ligne) {
            $total += (float) $ligne['valeur'];
        }

        $liste = [];
        foreach (array_slice($lignes, 0, $limiteListe ?? 5) as $ligne) {
            $liste[] = [
                'id'               => (int) $ligne['id'],
                'sku'              => (string) $ligne['sku'],
                'nom'              => (string) $ligne['name'],
                'valeur'           => (float) $ligne['valeur'],
                'quantite'         => (float) $ligne['quantite'],
                'dernier_mouvement'=> $ligne['dernier_mouvement'] !== null ? (string) $ligne['dernier_mouvement'] : null,
            ];
        }

        return [
            'nombre' => count($lignes),
            'valeur' => $total,
            'seuil_jours' => $jours,
            'liste'  => $liste,
        ];
    }

    /** Surstock et retards fournisseurs : ce que l'immobilisation coûte. */
    public static function cout(): array
    {
        $surstock = Database::select(
            "SELECT p.id, p.sku, p.name, p.cost_price,
                    SUM(a.qty_available) AS quantite,
                    MAX(a.max_stock) AS stock_max,
                    MAX(a.reorder_point) AS seuil,
                    SUM(a.stock_value) AS valeur
               FROM v_stock_availability a
               JOIN products p ON p.id = a.product_id
              WHERE p.deleted_at IS NULL AND p.is_active = 1
              GROUP BY p.id, p.sku, p.name, p.cost_price
             HAVING stock_max > 0 AND quantite > stock_max
              ORDER BY (quantite - stock_max) * p.cost_price DESC"
        );

        $valeurSurstock = 0.0;
        $valeurExcedent = 0.0;
        foreach ($surstock as $ligne) {
            $valeurSurstock += (float) $ligne['valeur'];
            $valeurExcedent += ((float) $ligne['quantite'] - (float) $ligne['stock_max']) * (float) $ligne['cost_price'];
        }

        $enRetard = (int) Database::scalar(
            "SELECT COUNT(*) FROM purchase_orders
              WHERE status NOT IN ('CLOSED','CANCELLED')
                AND (is_late = 1 OR (expected_date < CURDATE() AND status IN ('APPROVED','SENT','ACKNOWLEDGED','PARTIALLY_RECEIVED')))"
        );
        $montantRetard = (float) Database::scalar(
            "SELECT COALESCE(SUM(total_amount),0) FROM purchase_orders
              WHERE status NOT IN ('CLOSED','CANCELLED')
                AND (is_late = 1 OR (expected_date < CURDATE() AND status IN ('APPROVED','SENT','ACKNOWLEDGED','PARTIALLY_RECEIVED')))"
        );

        $liste = [];
        foreach (array_slice($surstock, 0, 5) as $ligne) {
            $liste[] = [
                'id'            => (int) $ligne['id'],
                'sku'           => (string) $ligne['sku'],
                'nom'           => (string) $ligne['name'],
                'quantite'      => (float) $ligne['quantite'],
                'max_stock'     => (float) $ligne['stock_max'],
                'valeur'        => (float) $ligne['valeur'],
                'excedent'      => ((float) $ligne['quantite'] - (float) $ligne['stock_max']) * (float) $ligne['cost_price'],
                'valeur_excedent' => ((float) $ligne['quantite'] - (float) $ligne['stock_max']) * (float) $ligne['cost_price'],
                'quantite_excedent' => (float) $ligne['quantite'] - (float) $ligne['stock_max'],
            ];
        }

        return [
            'surstock_nombre'  => count($surstock),
            'valeur_surstock'  => $valeurSurstock,
            'valeur_excedent'  => $valeurExcedent,
            'en_retard'        => $enRetard,
            'montant_retard'   => $montantRetard,
            'liste'            => $liste,
        ];
    }

    /** Entrées et sorties jour par jour (jours sans mouvement inclus). */
    public static function mouvementsParJour(int $jours = 14): array
    {
        $jours = max(1, min(90, $jours));
        $lignes = Database::select(
            "SELECT DATE(performed_at) AS jour,
                    SUM(direction = 'IN') AS entrees,
                    SUM(direction = 'OUT') AS sorties,
                    COALESCE(SUM(CASE direction WHEN 'IN' THEN total_cost ELSE 0 END),0) AS valeur_entrees,
                    COALESCE(SUM(CASE direction WHEN 'OUT' THEN total_cost ELSE 0 END),0) AS valeur_sorties
               FROM stock_movements
              WHERE performed_at >= DATE_SUB(CURDATE(), INTERVAL :j DAY)
                AND performed_at < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
              GROUP BY DATE(performed_at)
              ORDER BY jour ASC",
            [':j' => $jours]
        );
        $parJour = [];
        foreach ($lignes as $ligne) {
            $parJour[(string) $ligne['jour']] = $ligne;
        }

        $serie = [];
        for ($i = $jours - 1; $i >= 0; $i--) {
            $date = date('Y-m-d', strtotime('-' . $i . ' days'));
            $ligne = $parJour[$date] ?? null;
            $serie[] = [
                'jour'    => $date,
                'libelle' => date('d/m', strtotime($date)),
                'entrees' => (int) ($ligne['entrees'] ?? 0),
                'sorties' => (int) ($ligne['sorties'] ?? 0),
                'valeur_entrees' => (float) ($ligne['valeur_entrees'] ?? 0.0),
                'valeur_sorties' => (float) ($ligne['valeur_sorties'] ?? 0.0),
            ];
        }
        return $serie;
    }

    private static function valeurParEntrepot(): array
    {
        $lignes = Database::select(
            "SELECT w.id, w.name,
                    COALESCE(SUM(a.stock_value),0) AS valeur,
                    COUNT(DISTINCT CASE WHEN a.qty_on_hand > 0 THEN a.product_id END) AS nb_references
               FROM warehouses w
               LEFT JOIN v_stock_availability a ON a.warehouse_id = w.id
              WHERE w.deleted_at IS NULL
              GROUP BY w.id, w.name
              ORDER BY valeur DESC"
        );
        $sortie = [];
        foreach ($lignes as $ligne) {
            $sortie[] = [
                'id'         => (int) $ligne['id'],
                'nom'        => (string) $ligne['name'],
                'valeur'     => (float) $ligne['valeur'],
                'references' => (int) $ligne['nb_references'],
            ];
        }
        return $sortie;
    }

    private static function valeurParCategorie(): array
    {
        $lignes = Database::select(
            "SELECT COALESCE(c.name, 'Sans catégorie') AS nom,
                    COALESCE(SUM(a.stock_value),0) AS valeur
               FROM v_stock_availability a
               JOIN products p ON p.id = a.product_id
               LEFT JOIN categories c ON c.id = p.category_id
              WHERE p.deleted_at IS NULL AND p.is_active = 1
              GROUP BY COALESCE(c.name, 'Sans catégorie')
              ORDER BY valeur DESC
              LIMIT 6"
        );
        $sortie = [];
        foreach ($lignes as $ligne) {
            $sortie[] = ['nom' => (string) $ligne['nom'], 'valeur' => (float) $ligne['valeur']];
        }
        return $sortie;
    }

    private static function topProduits(int $limite = 6): array
    {
        $lignes = Database::select(
            "SELECT p.id, p.sku, p.name,
                    SUM(a.stock_value) AS valeur,
                    SUM(a.qty_available) AS quantite
               FROM v_stock_availability a
               JOIN products p ON p.id = a.product_id
              WHERE p.deleted_at IS NULL AND p.is_active = 1
              GROUP BY p.id, p.sku, p.name
              ORDER BY valeur DESC
              LIMIT " . max(1, $limite)
        );
        $sortie = [];
        foreach ($lignes as $ligne) {
            $sortie[] = [
                'id'       => (int) $ligne['id'],
                'sku'      => (string) $ligne['sku'],
                'nom'      => (string) $ligne['name'],
                'valeur'   => (float) $ligne['valeur'],
                'quantite' => (float) $ligne['quantite'],
            ];
        }
        return $sortie;
    }

    private static function derniersMouvements(int $limite = 6): array
    {
        $lignes = Database::select(
            "SELECT m.reference, m.movement_type, m.direction, m.quantity,
                    m.total_cost, m.performed_at, p.name AS produit, p.sku
               FROM stock_movements m
               JOIN products p ON p.id = m.product_id
              WHERE m.performed_at <= NOW()
              ORDER BY m.performed_at DESC
              LIMIT " . max(1, $limite)
        );
        $sortie = [];
        foreach ($lignes as $ligne) {
            $sortie[] = [
                'reference' => (string) ($ligne['reference'] ?? ''),
                'type'      => (string) $ligne['movement_type'],
                'direction' => (string) $ligne['direction'],
                'quantite'  => (float) $ligne['quantity'],
                'valeur'    => (float) $ligne['total_cost'],
                'date'      => (string) $ligne['performed_at'],
                'produit'   => (string) $ligne['produit'],
                'sku'       => (string) $ligne['sku'],
            ];
        }
        return $sortie;
    }
}
