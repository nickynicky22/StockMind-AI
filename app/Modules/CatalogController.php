<?php
declare(strict_types=1);

namespace App\Modules;

use App\Core\CrudController;
use App\Core\Database;

/**
 * CatalogController — référentiel central.
 *
 * Regroupe produits, catégories, marques, unités, fournisseurs, clients,
 * entrepôts, zones, racks, emplacements, lots, numéros de série, variantes
 * et contrats fournisseurs derrière une seule API CRUD cohérente.
 */
final class CatalogController extends CrudController
{
    protected function resources(): array
    {
        return [
            'products' => [
                'table'   => 'products',
                'alias'   => 'p',
                'columns' => [
                    'p.id', 'p.sku', 'p.name', 'p.description', 'p.category_id', 'p.brand_id',
                    'p.unit_id', 'p.barcode', 'p.product_type', 'p.is_perishable',
                    'p.shelf_life_days', 'p.requires_lot', 'p.requires_serial', 'p.is_hazardous',
                    'p.min_stock', 'p.max_stock', 'p.safety_stock', 'p.reorder_point',
                    'p.reorder_quantity', 'p.reorder_policy', 'p.lead_time_days',
                    'p.cost_price', 'p.selling_price', 'p.tax_rate', 'p.currency',
                    'p.valuation_method', 'p.abc_class', 'p.xyz_class', 'p.abc_xyz_class',
                    'p.is_active', 'p.is_sellable', 'p.is_purchasable', 'p.created_at',
                    'c.name AS category_name', 'b.name AS brand_name', 'u.symbol AS unit_symbol',
                ],
                'joins' => 'LEFT JOIN categories c ON c.id = p.category_id
                            LEFT JOIN brands b ON b.id = p.brand_id
                            LEFT JOIN units u ON u.id = p.unit_id',
                'search'  => ['p.sku', 'p.name', 'p.barcode', 'p.description'],
                'filters' => [
                    'category_id'  => 'p.category_id',
                    'brand_id'     => 'p.brand_id',
                    'product_type' => 'p.product_type',
                    'abc_class'    => 'p.abc_class',
                    'abc_xyz_class' => 'p.abc_xyz_class',
                    'is_active'    => 'p.is_active',
                ],
                'order' => 'p.name ASC',
                'soft_delete' => true,
                'module' => 'CATALOG',
                'required' => ['sku', 'name'],
                'numeric'  => [
                    'min_stock', 'max_stock', 'safety_stock', 'reorder_point', 'reorder_quantity',
                    'lead_time_days', 'cost_price', 'selling_price', 'tax_rate', 'shelf_life_days',
                ],
                'boolean'  => ['is_active', 'is_sellable', 'is_purchasable', 'is_perishable', 'requires_lot', 'requires_serial', 'is_hazardous'],
                'fillable' => [
                    'sku', 'name', 'description', 'category_id', 'brand_id', 'unit_id', 'barcode',
                    'product_type', 'weight_kg', 'volume_m3', 'is_perishable', 'shelf_life_days',
                    'requires_lot', 'requires_serial', 'is_hazardous', 'storage_conditions',
                    'min_stock', 'max_stock', 'safety_stock', 'reorder_point', 'reorder_quantity',
                    'reorder_policy', 'lead_time_days', 'cost_price', 'selling_price', 'tax_rate',
                    'currency', 'valuation_method', 'abc_class', 'xyz_class', 'is_active',
                    'is_sellable', 'is_purchasable',
                ],
                'labels' => ['sku' => 'référence interne', 'name' => 'nom du produit'],
                'events' => [
                    'created' => 'PRODUCT_CREATED',
                    'updated' => 'PRODUCT_UPDATED',
                    'deleted' => 'PRODUCT_DELETED',
                ],
            ],

            'categories' => [
                'table' => 'categories', 'alias' => 'c',
                'columns' => ['c.id', 'c.parent_id', 'c.code', 'c.name', 'c.description', 'c.path', 'c.is_active', 'c.created_at', 'parent.name AS parent_name'],
                'joins' => 'LEFT JOIN categories parent ON parent.id = c.parent_id',
                'search' => ['c.code', 'c.name', 'c.description'],
                'filters' => ['parent_id' => 'c.parent_id', 'is_active' => 'c.is_active'],
                'order' => 'c.name ASC',
                'soft_delete' => true, 'required' => ['name'],
                'boolean' => ['is_active'],
                'fillable' => ['parent_id', 'code', 'name', 'description', 'is_active'],
            ],

            'brands' => [
                'table' => 'brands', 'alias' => 'b',
                'columns' => ['b.id', 'b.code', 'b.name', 'b.country', 'b.website', 'b.description', 'b.is_active', 'b.created_at'],
                'search' => ['b.code', 'b.name', 'b.country'],
                'filters' => ['country' => 'b.country', 'is_active' => 'b.is_active'],
                'order' => 'b.name ASC', 'soft_delete' => true, 'required' => ['name'],
                'boolean' => ['is_active'],
                'fillable' => ['code', 'name', 'country', 'website', 'description', 'is_active'],
            ],

            'units' => [
                'table' => 'units', 'alias' => 'u',
                'columns' => ['u.id', 'u.code', 'u.name', 'u.symbol', 'u.category', 'u.is_base', 'u.decimal_places', 'u.is_active'],
                'search' => ['u.code', 'u.name', 'u.symbol'],
                'filters' => ['category' => 'u.category', 'is_active' => 'u.is_active'],
                'order' => 'u.name ASC', 'required' => ['code', 'name'], 'numeric' => ['decimal_places'],
                'boolean' => ['is_base', 'is_active'],
                'fillable' => ['code', 'name', 'symbol', 'category', 'is_base', 'decimal_places', 'is_active'],
            ],

            'unit_conversions' => [
                'table' => 'unit_conversions', 'alias' => 'uc',
                'columns' => ['uc.id', 'uc.from_unit_id', 'uc.to_unit_id', 'uc.factor', 'uc.product_id', 'fu.symbol AS from_symbol', 'tu.symbol AS to_symbol', 'p.name AS product_name'],
                'joins' => 'LEFT JOIN units fu ON fu.id = uc.from_unit_id
                            LEFT JOIN units tu ON tu.id = uc.to_unit_id
                            LEFT JOIN products p ON p.id = uc.product_id',
                'filters' => ['from_unit_id' => 'uc.from_unit_id', 'to_unit_id' => 'uc.to_unit_id', 'product_id' => 'uc.product_id'],
                'order' => 'uc.id DESC', 'required' => ['from_unit_id', 'to_unit_id', 'factor'], 'numeric' => ['factor'],
                'fillable' => ['from_unit_id', 'to_unit_id', 'factor', 'product_id'],
            ],

            'suppliers' => [
                'table' => 'suppliers', 'alias' => 's',
                'columns' => [
                    's.id', 's.code', 's.name', 's.legal_name', 's.tax_id', 's.email', 's.phone',
                    's.website', 's.address_line1', 's.city', 's.postal_code', 's.country',
                    's.currency', 's.payment_terms_days', 's.incoterm', 's.default_lead_time',
                    's.min_order_amount', 's.rating', 's.score_global', 's.score_timeliness',
                    's.score_quality', 's.score_quantity', 's.score_reliability', 's.risk_level',
                    's.status', 's.is_preferred', 's.notes', 's.created_at',
                ],
                'search' => ['s.code', 's.name', 's.legal_name', 's.email', 's.city'],
                'filters' => [
                    'status' => 's.status', 'country' => 's.country',
                    'risk_level' => 's.risk_level', 'is_preferred' => 's.is_preferred',
                ],
                'order' => 's.score_global DESC, s.name ASC',
                'soft_delete' => true, 'module' => 'PURCHASING', 'required' => ['name'],
                'numeric' => [
                    'payment_terms_days', 'default_lead_time', 'min_order_amount',
                    'rating', 'score_global', 'score_timeliness', 'score_quality',
                    'score_quantity', 'score_reliability',
                ],
                'boolean' => ['is_preferred'],
                'fillable' => [
                    'code', 'name', 'legal_name', 'tax_id', 'email', 'phone', 'website',
                    'address_line1', 'address_line2', 'city', 'postal_code', 'country',
                    'currency', 'payment_terms_days', 'incoterm', 'default_lead_time',
                    'min_order_amount', 'risk_level', 'status', 'is_preferred', 'notes',
                ],
                'events' => [
                    'created' => 'SUPPLIER_CREATED',
                    'updated' => 'SUPPLIER_UPDATED',
                ],
            ],

            'customers' => [
                'table' => 'customers', 'alias' => 'c',
                'columns' => [
                    'c.id', 'c.code', 'c.name', 'c.customer_type', 'c.email', 'c.phone', 'c.tax_id',
                    'c.address_line1', 'c.city', 'c.postal_code', 'c.country', 'c.currency',
                    'c.payment_terms_days', 'c.credit_limit', 'c.outstanding_balance',
                    'c.segment', 'c.status', 'c.notes', 'c.created_at',
                ],
                'search' => ['c.code', 'c.name', 'c.email', 'c.city'],
                'filters' => ['status' => 'c.status', 'segment' => 'c.segment', 'customer_type' => 'c.customer_type', 'country' => 'c.country'],
                'order' => 'c.name ASC',
                'soft_delete' => true, 'module' => 'SALES', 'required' => ['name'],
                'numeric' => ['payment_terms_days', 'credit_limit', 'outstanding_balance'],
                'fillable' => [
                    'code', 'name', 'customer_type', 'email', 'phone', 'tax_id', 'address_line1',
                    'city', 'postal_code', 'country', 'currency', 'payment_terms_days',
                    'credit_limit', 'segment', 'status', 'notes',
                ],
                'events' => [
                    'created' => 'CUSTOMER_CREATED',
                    'updated' => 'CUSTOMER_UPDATED',
                ],
            ],

            'contacts' => [
                'table' => 'contacts', 'alias' => 'ct',
                // Le rattachement est polymorphe : le nom du tiers vient du
                // côté fournisseur ou client selon owner_type, afin que l'écran
                // affiche une organisation et non un identifiant interne.
                'columns' => ['ct.id', 'ct.owner_type', 'ct.owner_id', 'ct.full_name', 'ct.role', 'ct.email', 'ct.phone', 'ct.is_primary', 'ct.created_at', 'COALESCE(s.name, c.name, \'\') AS owner_name'],
                'joins' => "LEFT JOIN suppliers s ON ct.owner_type = 'SUPPLIER' AND s.id = ct.owner_id"
                         . " LEFT JOIN customers c ON ct.owner_type = 'CUSTOMER' AND c.id = ct.owner_id",
                'search' => ['ct.full_name', 'ct.email', 'ct.phone', 's.name', 'c.name'],
                'filters' => ['owner_type' => 'ct.owner_type', 'owner_id' => 'ct.owner_id'],
                'order' => 'ct.full_name ASC', 'required' => ['full_name'], 'boolean' => ['is_primary'],
                'fillable' => ['owner_type', 'owner_id', 'full_name', 'role', 'email', 'phone', 'is_primary'],
            ],

            'product_suppliers' => [
                'table' => 'product_suppliers', 'alias' => 'ps',
                'columns' => ['ps.id', 'ps.product_id', 'ps.supplier_id', 'ps.supplier_sku', 'ps.unit_price', 'ps.currency', 'ps.min_order_qty', 'ps.pack_size', 'ps.lead_time_days', 'ps.is_preferred', 'ps.last_price', 'ps.last_purchase_at', 'p.name AS product_name', 's.name AS supplier_name'],
                'joins' => 'LEFT JOIN products p ON p.id = ps.product_id LEFT JOIN suppliers s ON s.id = ps.supplier_id',
                'search' => ['ps.supplier_sku', 'p.name', 's.name'],
                'filters' => ['product_id' => 'ps.product_id', 'supplier_id' => 'ps.supplier_id', 'is_preferred' => 'ps.is_preferred'],
                'order' => 'ps.id DESC', 'required' => ['product_id', 'supplier_id'],
                'numeric' => ['unit_price', 'min_order_qty', 'pack_size', 'lead_time_days', 'last_price'],
                'boolean' => ['is_preferred'],
                'fillable' => ['product_id', 'supplier_id', 'supplier_sku', 'unit_price', 'currency', 'min_order_qty', 'pack_size', 'lead_time_days', 'is_preferred'],
            ],

            'supplier_contracts' => [
                'table' => 'supplier_contracts', 'alias' => 'sc',
                'columns' => ['sc.id', 'sc.supplier_id', 'sc.reference', 'sc.title', 'sc.start_date', 'sc.end_date', 'sc.value', 'sc.currency', 'sc.status', 'sc.terms', 'sc.created_at', 's.name AS supplier_name'],
                'joins' => 'LEFT JOIN suppliers s ON s.id = sc.supplier_id',
                'search' => ['sc.reference', 'sc.title', 's.name'],
                'filters' => ['supplier_id' => 'sc.supplier_id', 'status' => 'sc.status'],
                'order' => 'sc.end_date DESC', 'module' => 'PURCHASING', 'required' => ['supplier_id', 'reference'],
                'numeric' => ['value'],
                'fillable' => ['supplier_id', 'reference', 'title', 'start_date', 'end_date', 'value', 'currency', 'status', 'terms'],
            ],

            'warehouses' => [
                'table' => 'warehouses', 'alias' => 'w',
                'columns' => ['w.id', 'w.site_id', 'w.code', 'w.name', 'w.warehouse_type', 'w.manager_id', 'w.address_line1', 'w.city', 'w.country', 'w.total_area_m2', 'w.usable_area_m2', 'w.max_pallet_positions', 'w.temperature_min', 'w.temperature_max', 'w.is_active', 'w.created_at'],
                'search' => ['w.code', 'w.name', 'w.city'],
                'filters' => ['is_active' => 'w.is_active', 'warehouse_type' => 'w.warehouse_type', 'country' => 'w.country'],
                'order' => 'w.name ASC',
                'soft_delete' => true, 'module' => 'WAREHOUSE', 'required' => ['code', 'name'],
                'numeric' => ['total_area_m2', 'usable_area_m2', 'max_pallet_positions', 'temperature_min', 'temperature_max'],
                'boolean' => ['is_active'],
                'fillable' => ['site_id', 'code', 'name', 'warehouse_type', 'manager_id', 'address_line1', 'city', 'country', 'total_area_m2', 'usable_area_m2', 'max_pallet_positions', 'temperature_min', 'temperature_max', 'is_active'],
            ],

            'zones' => [
                'table' => 'zones', 'alias' => 'z',
                'columns' => ['z.id', 'z.warehouse_id', 'z.code', 'z.name', 'z.zone_type', 'z.pick_priority', 'z.is_active', 'z.created_at', 'w.name AS warehouse_name'],
                'joins' => 'LEFT JOIN warehouses w ON w.id = z.warehouse_id',
                'search' => ['z.code', 'z.name'],
                'filters' => ['warehouse_id' => 'z.warehouse_id', 'zone_type' => 'z.zone_type', 'is_active' => 'z.is_active'],
                'order' => 'w.name ASC, z.code ASC', 'module' => 'WAREHOUSE', 'required' => ['warehouse_id', 'code', 'name'],
                'numeric' => ['pick_priority'], 'boolean' => ['is_active'],
                'fillable' => ['warehouse_id', 'code', 'name', 'zone_type', 'pick_priority', 'is_active'],
            ],

            'racks' => [
                'table' => 'racks', 'alias' => 'r',
                'columns' => ['r.id', 'r.zone_id', 'r.code', 'r.name', 'r.aisle', 'r.bay', 'r.levels_count', 'r.max_weight_kg', 'r.x_position', 'r.y_position', 'r.is_active', 'z.name AS zone_name', 'w.name AS warehouse_name'],
                'joins' => 'LEFT JOIN zones z ON z.id = r.zone_id LEFT JOIN warehouses w ON w.id = z.warehouse_id',
                'search' => ['r.code', 'r.name', 'r.aisle'],
                'filters' => ['zone_id' => 'r.zone_id', 'is_active' => 'r.is_active'],
                'order' => 'r.code ASC', 'module' => 'WAREHOUSE', 'required' => ['zone_id', 'code'],
                'numeric' => ['levels_count', 'max_weight_kg', 'x_position', 'y_position'], 'boolean' => ['is_active'],
                'fillable' => ['zone_id', 'code', 'name', 'aisle', 'bay', 'levels_count', 'max_weight_kg', 'x_position', 'y_position', 'is_active'],
            ],

            'locations' => [
                'table' => 'locations', 'alias' => 'l',
                'columns' => ['l.id', 'l.warehouse_id', 'l.zone_id', 'l.rack_id', 'l.code', 'l.full_code', 'l.level_no', 'l.bin_position', 'l.location_type', 'l.pick_sequence', 'l.max_weight_kg', 'l.max_volume_m3', 'l.max_qty', 'l.is_pickable', 'l.is_receivable', 'l.is_blocked', 'l.is_active', 'l.created_at', 'w.name AS warehouse_name', 'z.name AS zone_name'],
                'joins' => 'LEFT JOIN warehouses w ON w.id = l.warehouse_id LEFT JOIN zones z ON z.id = l.zone_id',
                'search' => ['l.code', 'l.full_code'],
                'filters' => [
                    'warehouse_id' => 'l.warehouse_id', 'zone_id' => 'l.zone_id',
                    'location_type' => 'l.location_type', 'is_blocked' => 'l.is_blocked',
                    'is_active' => 'l.is_active',
                ],
                'order' => 'l.full_code ASC', 'module' => 'WAREHOUSE', 'required' => ['warehouse_id', 'code'],
                'numeric' => ['level_no', 'pick_sequence', 'max_weight_kg', 'max_volume_m3', 'max_qty'],
                'boolean' => ['is_pickable', 'is_receivable', 'is_blocked', 'is_active'],
                'fillable' => ['warehouse_id', 'zone_id', 'rack_id', 'code', 'full_code', 'level_no', 'bin_position', 'location_type', 'pick_sequence', 'max_weight_kg', 'max_volume_m3', 'max_qty', 'is_pickable', 'is_receivable', 'is_active'],
            ],

            'product_variants' => [
                'table' => 'product_variants', 'alias' => 'pv',
                'columns' => ['pv.id', 'pv.product_id', 'pv.sku', 'pv.name', 'pv.attributes', 'pv.barcode', 'pv.cost_price', 'pv.selling_price', 'pv.is_active', 'p.name AS product_name'],
                'joins' => 'LEFT JOIN products p ON p.id = pv.product_id',
                'search' => ['pv.sku', 'pv.name', 'pv.barcode'],
                'filters' => ['product_id' => 'pv.product_id', 'is_active' => 'pv.is_active'],
                'order' => 'p.name ASC, pv.name ASC', 'required' => ['product_id', 'sku'],
                'numeric' => ['cost_price', 'selling_price'], 'boolean' => ['is_active'],
                'fillable' => ['product_id', 'sku', 'name', 'attributes', 'barcode', 'cost_price', 'selling_price', 'is_active'],
            ],

            'lots' => [
                'table' => 'lots', 'alias' => 'lt',
                'columns' => ['lt.id', 'lt.product_id', 'lt.lot_number', 'lt.supplier_id', 'lt.manufacture_date', 'lt.expiry_date', 'lt.received_date', 'lt.status', 'lt.notes', 'lt.created_at', 'p.name AS product_name', 's.name AS supplier_name'],
                'joins' => 'LEFT JOIN products p ON p.id = lt.product_id LEFT JOIN suppliers s ON s.id = lt.supplier_id',
                'search' => ['lt.lot_number', 'p.name'],
                'filters' => ['product_id' => 'lt.product_id', 'supplier_id' => 'lt.supplier_id', 'status' => 'lt.status'],
                'order' => 'lt.expiry_date ASC', 'module' => 'STOCK', 'required' => ['product_id', 'lot_number'],
                'fillable' => ['product_id', 'lot_number', 'supplier_id', 'manufacture_date', 'expiry_date', 'status', 'notes'],
            ],

            'serial_numbers' => [
                'table' => 'serial_numbers', 'alias' => 'sn',
                'columns' => ['sn.id', 'sn.product_id', 'sn.lot_id', 'sn.serial', 'sn.status', 'sn.location_id', 'sn.received_at', 'sn.shipped_at', 'sn.customer_id', 'p.name AS product_name', 'l.full_code AS location_code'],
                'joins' => 'LEFT JOIN products p ON p.id = sn.product_id LEFT JOIN locations l ON l.id = sn.location_id',
                'search' => ['sn.serial', 'p.name'],
                'filters' => ['product_id' => 'sn.product_id', 'status' => 'sn.status', 'location_id' => 'sn.location_id'],
                'order' => 'sn.id DESC', 'module' => 'STOCK', 'required' => ['product_id', 'serial'],
                'fillable' => ['product_id', 'lot_id', 'serial', 'status', 'location_id'],
            ],

            'sites' => [
                'table' => 'sites', 'alias' => 'si',
                'columns' => ['si.id', 'si.code', 'si.name', 'si.address_line1', 'si.city', 'si.country', 'si.is_active'],
                'search' => ['si.code', 'si.name', 'si.city'],
                'filters' => ['is_active' => 'si.is_active', 'country' => 'si.country'],
                'order' => 'si.name ASC', 'module' => 'WAREHOUSE', 'required' => ['name'],
                'boolean' => ['is_active'],
                'fillable' => ['code', 'name', 'address_line1', 'city', 'country', 'is_active'],
            ],
        ];
    }

    // ==================================================================
    //  FORMULAIRES DES ÉCRANS DE RÉFÉRENTIEL
    // ==================================================================

    /**
     * Présentation des champs éditables d'une ressource.
     *
     * La liste des champs n'est PAS décrite ici : elle vient de `fillable`, la
     * whitelist que l'API applique déjà. Un champ absent de `fillable` ne peut
     * donc jamais apparaître dans un formulaire, et `required` reprend la liste
     * calculée par le socle CRUD (colonnes obligatoires du schéma comprises).
     * Ce descripteur n'ajoute que la présentation : libellé français, contrôle
     * adapté, vocabulaire des énumérations et source des listes de relation.
     *
     * @return array<string,array<string,array<string,mixed>>>
     */
    private static function fieldDescriptors(): array
    {
        $statutLot = [
            'AVAILABLE'  => 'Disponible',
            'QUARANTINE' => 'Quarantaine',
            'BLOCKED'    => 'Bloqué',
            'EXPIRED'    => 'Expiré',
            'CONSUMED'   => 'Consommé',
        ];

        $statutSerie = [
            'IN_STOCK' => 'En stock',
            'RESERVED' => 'Réservé',
            'SHIPPED'  => 'Expédié',
            'RETURNED' => 'Retourné',
            'SCRAPPED' => 'Mis au rebut',
            'LOST'     => 'Perdu',
        ];

        $typeZone = [
            'RECEIVING'  => 'Réception',
            'STORAGE'    => 'Stockage',
            'PICKING'    => 'Prélèvement',
            'PACKING'    => 'Colisage',
            'SHIPPING'   => 'Expédition',
            'QUARANTINE' => 'Quarantaine',
            'RETURNS'    => 'Retours',
            'CROSSDOCK'  => 'Cross-docking',
            'DANGER'     => 'Produits dangereux',
        ];

        $typeEmplacement = [
            'BULK'    => 'Vrac',
            'PALLET'  => 'Palette',
            'SHELF'   => 'Étagère',
            'BIN'     => 'Casier',
            'FLOOR'   => 'Au sol',
            'DOCK'    => 'Quai',
            'STAGING' => 'Zone tampon',
        ];

        $statutContrat = [
            'DRAFT'      => 'Brouillon',
            'ACTIVE'     => 'Actif',
            'EXPIRED'    => 'Expiré',
            'TERMINATED' => 'Résilié',
        ];

        return [
            'lots' => [
                'product_id'       => ['libelle' => 'Produit', 'type' => 'select', 'source' => 'products'],
                'lot_number'       => ['libelle' => 'N° de lot', 'type' => 'text'],
                'supplier_id'      => ['libelle' => 'Fournisseur', 'type' => 'select', 'source' => 'suppliers'],
                'manufacture_date' => ['libelle' => 'Date de fabrication', 'type' => 'date'],
                'expiry_date'      => ['libelle' => 'Date d\'expiration', 'type' => 'date'],
                'status'           => ['libelle' => 'Statut', 'type' => 'select', 'options' => $statutLot],
                'notes'            => ['libelle' => 'Notes', 'type' => 'textarea'],
            ],

            'serial_numbers' => [
                'product_id'  => ['libelle' => 'Produit', 'type' => 'select', 'source' => 'products'],
                'serial'      => ['libelle' => 'Numéro de série', 'type' => 'text'],
                'lot_id'      => ['libelle' => 'Lot', 'type' => 'select', 'source' => 'lots'],
                'status'      => ['libelle' => 'Statut', 'type' => 'select', 'options' => $statutSerie],
                'location_id' => ['libelle' => 'Emplacement', 'type' => 'select', 'source' => 'locations'],
            ],

            'sites' => [
                'code'          => ['libelle' => 'Code', 'type' => 'text', 'aide' => 'Ex. SITE-LYON'],
                'name'          => ['libelle' => 'Nom', 'type' => 'text'],
                'address_line1' => ['libelle' => 'Adresse', 'type' => 'text'],
                'city'          => ['libelle' => 'Ville', 'type' => 'text'],
                'country'       => ['libelle' => 'Pays', 'type' => 'text'],
                'is_active'     => ['libelle' => 'Site actif', 'type' => 'checkbox'],
            ],

            'zones' => [
                'warehouse_id'  => ['libelle' => 'Entrepôt', 'type' => 'select', 'source' => 'warehouses'],
                'code'          => ['libelle' => 'Code', 'type' => 'text', 'aide' => 'Ex. STOCK-A'],
                'name'          => ['libelle' => 'Nom', 'type' => 'text'],
                'zone_type'     => ['libelle' => 'Type de zone', 'type' => 'select', 'options' => $typeZone],
                'pick_priority' => ['libelle' => 'Priorité de prélèvement', 'type' => 'number', 'aide' => 'Ordre croissant : 10 passe avant 60.'],
                'is_active'     => ['libelle' => 'Zone active', 'type' => 'checkbox'],
            ],

            'racks' => [
                'zone_id'       => ['libelle' => 'Zone', 'type' => 'select', 'source' => 'zones'],
                'code'          => ['libelle' => 'Code', 'type' => 'text'],
                'name'          => ['libelle' => 'Nom', 'type' => 'text'],
                'aisle'         => ['libelle' => 'Allée', 'type' => 'text'],
                'bay'           => ['libelle' => 'Travée', 'type' => 'text'],
                'levels_count'  => ['libelle' => 'Niveaux', 'type' => 'number', 'pas' => '1'],
                'max_weight_kg' => ['libelle' => 'Charge maximale (kg)', 'type' => 'number', 'pas' => '0.01'],
                'is_active'     => ['libelle' => 'Rack actif', 'type' => 'checkbox'],
            ],

            'locations' => [
                'warehouse_id'  => ['libelle' => 'Entrepôt', 'type' => 'select', 'source' => 'warehouses'],
                'zone_id'       => ['libelle' => 'Zone', 'type' => 'select', 'source' => 'zones'],
                'rack_id'       => ['libelle' => 'Rack', 'type' => 'select', 'source' => 'racks'],
                'code'          => ['libelle' => 'Code', 'type' => 'text'],
                'full_code'     => ['libelle' => 'Code complet', 'type' => 'text', 'aide' => 'Adresse logistique unique de l\'emplacement.'],
                'level_no'      => ['libelle' => 'Niveau', 'type' => 'number', 'pas' => '1'],
                'bin_position'  => ['libelle' => 'Position dans le niveau', 'type' => 'text'],
                'location_type' => ['libelle' => 'Type', 'type' => 'select', 'options' => $typeEmplacement],
                'pick_sequence' => ['libelle' => 'Ordre de prélèvement', 'type' => 'number', 'pas' => '1'],
                'max_weight_kg' => ['libelle' => 'Charge maximale (kg)', 'type' => 'number', 'pas' => '0.01'],
                'max_volume_m3' => ['libelle' => 'Volume maximal (m³)', 'type' => 'number', 'pas' => '0.001'],
                'max_qty'       => ['libelle' => 'Capacité (unités)', 'type' => 'number', 'pas' => '0.01'],
                'is_pickable'   => ['libelle' => 'Prélevable', 'type' => 'checkbox'],
                'is_receivable' => ['libelle' => 'Réceptionnable', 'type' => 'checkbox'],
                'is_active'     => ['libelle' => 'Emplacement actif', 'type' => 'checkbox'],
            ],

            'product_variants' => [
                'product_id'    => ['libelle' => 'Produit parent', 'type' => 'select', 'source' => 'products'],
                'sku'           => ['libelle' => 'SKU de la variante', 'type' => 'text'],
                'name'          => ['libelle' => 'Libellé', 'type' => 'text', 'aide' => 'Ex. Coloris noir'],
                'attributes'    => ['libelle' => 'Attributs (JSON)', 'type' => 'json', 'aide' => 'Objet JSON, ex. {"coloris": "Noir"}.'],
                'barcode'       => ['libelle' => 'Code-barres', 'type' => 'text'],
                'cost_price'    => ['libelle' => 'Prix de revient', 'type' => 'number', 'pas' => '0.01'],
                'selling_price' => ['libelle' => 'Prix de vente', 'type' => 'number', 'pas' => '0.01'],
                'is_active'     => ['libelle' => 'Variante active', 'type' => 'checkbox'],
            ],

            'unit_conversions' => [
                'from_unit_id' => ['libelle' => 'Unité de départ', 'type' => 'select', 'source' => 'units'],
                'to_unit_id'   => ['libelle' => 'Unité d\'arrivée', 'type' => 'select', 'source' => 'units'],
                'factor'       => ['libelle' => 'Facteur', 'type' => 'number', 'pas' => '0.000001', 'aide' => 'Une unité de départ = facteur × unité d\'arrivée.'],
                'product_id'   => ['libelle' => 'Produit', 'type' => 'select', 'source' => 'products', 'aide' => 'Vide : conversion générale, valable pour tous les produits.'],
            ],

            'contacts' => [
                'owner_type' => ['libelle' => 'Type de tiers', 'type' => 'select', 'options' => ['SUPPLIER' => 'Fournisseur', 'CUSTOMER' => 'Client']],
                'owner_id'   => ['libelle' => 'Tiers', 'type' => 'select', 'sources' => ['suppliers', 'customers'], 'depends_on' => 'owner_type'],
                'full_name'  => ['libelle' => 'Nom complet', 'type' => 'text'],
                'role'       => ['libelle' => 'Fonction', 'type' => 'text', 'aide' => 'Ex. Responsable achats'],
                'email'      => ['libelle' => 'Email', 'type' => 'email'],
                'phone'      => ['libelle' => 'Téléphone', 'type' => 'tel'],
                'is_primary' => ['libelle' => 'Contact principal', 'type' => 'checkbox'],
            ],

            'supplier_contracts' => [
                'supplier_id' => ['libelle' => 'Fournisseur', 'type' => 'select', 'source' => 'suppliers'],
                'reference'   => ['libelle' => 'Référence', 'type' => 'text', 'aide' => 'Ex. CTR-2026-001'],
                'title'       => ['libelle' => 'Intitulé', 'type' => 'text'],
                'start_date'  => ['libelle' => 'Début de validité', 'type' => 'date'],
                'end_date'    => ['libelle' => 'Fin de validité', 'type' => 'date'],
                'value'       => ['libelle' => 'Montant négocié', 'type' => 'number', 'pas' => '0.01'],
                'currency'    => ['libelle' => 'Devise', 'type' => 'text', 'aide' => 'Code ISO à trois lettres, ex. XOF.'],
                'status'      => ['libelle' => 'Statut', 'type' => 'select', 'options' => $statutContrat],
                'terms'       => ['libelle' => 'Conditions', 'type' => 'textarea'],
            ],

            'categories' => [
                'code'        => ['libelle' => 'Code', 'type' => 'text', 'aide' => 'Ex. CAT-BOISSONS.'],
                'name'        => ['libelle' => 'Nom', 'type' => 'text'],
                'parent_id'   => ['libelle' => 'Catégorie parente', 'type' => 'select', 'source' => 'categories', 'aide' => 'Vide : catégorie racine.'],
                'description' => ['libelle' => 'Description', 'type' => 'textarea'],
                'is_active'   => ['libelle' => 'Catégorie active', 'type' => 'checkbox'],
            ],

            'brands' => [
                'code'        => ['libelle' => 'Code', 'type' => 'text', 'aide' => 'Ex. MARQUE-01.'],
                'name'        => ['libelle' => 'Nom', 'type' => 'text'],
                'country'     => ['libelle' => 'Pays', 'type' => 'text'],
                'website'     => ['libelle' => 'Site web', 'type' => 'text', 'aide' => 'Adresse complète, ex. https://exemple.com.'],
                'description' => ['libelle' => 'Description', 'type' => 'textarea'],
                'is_active'   => ['libelle' => 'Marque active', 'type' => 'checkbox'],
            ],

            'units' => [
                'code'           => ['libelle' => 'Code', 'type' => 'text', 'aide' => 'Ex. PCS, KG, L.'],
                'name'           => ['libelle' => 'Nom', 'type' => 'text'],
                'symbol'         => ['libelle' => 'Symbole', 'type' => 'text', 'aide' => 'Symbole affiché dans les tableaux (ex. kg).'],
                'category'       => ['libelle' => 'Catégorie d’unité', 'type' => 'select', 'options' => ['QUANTITY' => 'Quantité', 'WEIGHT' => 'Poids', 'VOLUME' => 'Volume', 'LENGTH' => 'Longueur', 'TIME' => 'Temps', 'SURFACE' => 'Surface']],
                'is_base'        => ['libelle' => 'Unité de base', 'type' => 'checkbox'],
                'decimal_places' => ['libelle' => 'Décimales', 'type' => 'number', 'pas' => '1'],
                'is_active'      => ['libelle' => 'Unité active', 'type' => 'checkbox'],
            ],

            'suppliers' => [
                'code'               => ['libelle' => 'Code', 'type' => 'text', 'aide' => 'Ex. FRN-0001.'],
                'name'               => ['libelle' => 'Nom commercial', 'type' => 'text'],
                'legal_name'         => ['libelle' => 'Raison sociale', 'type' => 'text'],
                'email'              => ['libelle' => 'E-mail', 'type' => 'email'],
                'phone'              => ['libelle' => 'Téléphone', 'type' => 'tel'],
                'website'            => ['libelle' => 'Site web', 'type' => 'text'],
                'address_line1'      => ['libelle' => 'Adresse', 'type' => 'text'],
                'city'               => ['libelle' => 'Ville', 'type' => 'text'],
                'postal_code'        => ['libelle' => 'Code postal', 'type' => 'text'],
                'country'            => ['libelle' => 'Pays', 'type' => 'text'],
                'currency'           => ['libelle' => 'Devise', 'type' => 'text', 'aide' => 'Code ISO à trois lettres, ex. XOF.'],
                'payment_terms_days' => ['libelle' => 'Délai de paiement (jours)', 'type' => 'number', 'pas' => '1'],
                'default_lead_time'  => ['libelle' => 'Délai de livraison (jours)', 'type' => 'number', 'pas' => '1'],
                'incoterm'           => ['libelle' => 'Incoterm', 'type' => 'text', 'aide' => 'Ex. FOB, CIF, EXW.'],
                'min_order_amount'   => ['libelle' => 'Montant minimum de commande', 'type' => 'number', 'pas' => '0.01'],
                'risk_level'         => ['libelle' => 'Niveau de risque', 'type' => 'select', 'options' => ['LOW' => 'Faible', 'MEDIUM' => 'Moyen', 'HIGH' => 'Élevé', 'CRITICAL' => 'Critique']],
                'status'             => ['libelle' => 'Statut', 'type' => 'select', 'options' => ['ACTIVE' => 'Actif', 'ON_HOLD' => 'En attente', 'SUSPENDED' => 'Suspendu', 'BLACKLISTED' => 'Liste noire', 'ARCHIVED' => 'Archivé']],
                'is_preferred'       => ['libelle' => 'Fournisseur préféré', 'type' => 'checkbox'],
                'notes'              => ['libelle' => 'Notes', 'type' => 'textarea'],
            ],

            'customers' => [
                'code'               => ['libelle' => 'Code', 'type' => 'text', 'aide' => 'Ex. CLI-0001.'],
                'name'               => ['libelle' => 'Nom', 'type' => 'text'],
                'customer_type'      => ['libelle' => 'Type de client', 'type' => 'select', 'options' => ['COMPANY' => 'Entreprise', 'INDIVIDUAL' => 'Particulier', 'RESELLER' => 'Revendeur', 'PUBLIC' => 'Secteur public']],
                'email'              => ['libelle' => 'E-mail', 'type' => 'email'],
                'phone'              => ['libelle' => 'Téléphone', 'type' => 'tel'],
                'tax_id'             => ['libelle' => 'N° fiscal', 'type' => 'text'],
                'address_line1'      => ['libelle' => 'Adresse', 'type' => 'text'],
                'city'               => ['libelle' => 'Ville', 'type' => 'text'],
                'postal_code'        => ['libelle' => 'Code postal', 'type' => 'text'],
                'country'            => ['libelle' => 'Pays', 'type' => 'text'],
                'currency'           => ['libelle' => 'Devise', 'type' => 'text', 'aide' => 'Code ISO à trois lettres, ex. XOF.'],
                'payment_terms_days' => ['libelle' => 'Délai de paiement (jours)', 'type' => 'number', 'pas' => '1'],
                'credit_limit'       => ['libelle' => 'Plafond de crédit', 'type' => 'number', 'pas' => '0.01'],
                'segment'            => ['libelle' => 'Segment', 'type' => 'text', 'aide' => 'Ex. Industrie, Santé, Restauration.'],
                'status'             => ['libelle' => 'Statut', 'type' => 'select', 'options' => ['ACTIVE' => 'Actif', 'ON_HOLD' => 'En attente', 'BLOCKED' => 'Bloqué', 'ARCHIVED' => 'Archivé']],
                'notes'              => ['libelle' => 'Notes', 'type' => 'textarea'],
            ],
        ];
    }

    /**
     * Requêtes des listes de relation (clé étrangère → libellé lisible).
     *
     * Ce sont des requêtes figées, sans aucune entrée utilisateur : le nom de
     * la source vient du descripteur ci-dessus, jamais de la requête HTTP.
     *
     * @return array<string,string>
     */
    private static function optionSources(): array
    {
        return [
            'products'   => "SELECT id, CONCAT(sku, ' — ', name) AS label FROM products WHERE deleted_at IS NULL ORDER BY name",
            'suppliers'  => "SELECT id, CONCAT(code, ' — ', name) AS label FROM suppliers WHERE deleted_at IS NULL ORDER BY name",
            'customers'  => "SELECT id, CONCAT(code, ' — ', name) AS label FROM customers WHERE deleted_at IS NULL ORDER BY name",
            'warehouses' => "SELECT id, CONCAT(code, ' — ', name) AS label FROM warehouses WHERE deleted_at IS NULL ORDER BY name",
            'zones'      => "SELECT z.id, CONCAT(w.code, ' / ', z.code, ' — ', z.name) AS label
                             FROM zones z LEFT JOIN warehouses w ON w.id = z.warehouse_id
                             ORDER BY w.code, z.code",
            'racks'      => "SELECT r.id, CONCAT(z.code, ' / ', r.code, ' — ', r.name) AS label
                             FROM racks r LEFT JOIN zones z ON z.id = r.zone_id
                             ORDER BY z.code, r.code",
            'locations'  => 'SELECT id, full_code AS label FROM locations WHERE is_active = 1 ORDER BY full_code',
            'units'      => "SELECT id, CONCAT(code, ' — ', name) AS label FROM units ORDER BY name",
            'lots'       => "SELECT lt.id, CONCAT(lt.lot_number, ' — ', p.name) AS label
                             FROM lots lt LEFT JOIN products p ON p.id = lt.product_id
                             ORDER BY lt.expiry_date DESC LIMIT 300",
            'categories' => "SELECT id, CONCAT(COALESCE(code, ''), ' — ', name) AS label FROM categories ORDER BY name",
        ];
    }

    /**
     * Champs du formulaire d'une ressource, options de listes comprises.
     *
     * @return array<int,array<string,mixed>>
     */
    public function formFields(string $name): array
    {
        $cfg        = $this->resource($name);
        $descriptor = self::fieldDescriptors()[$name] ?? [];
        $sources    = self::optionSources();
        $cache      = [];
        $fields     = [];

        foreach ($descriptor as $column => $meta) {
            if (!in_array($column, $cfg['fillable'], true)) {
                continue;
            }

            $type = (string) ($meta['type'] ?? 'text');

            // Une énumération déclarée en base mais non décrite ici se déduit
            // du schéma : le formulaire reste complet même si le descripteur
            // oublie une valeur.
            $options = $meta['options'] ?? null;
            if ($options === null && $type === 'select') {
                $options = self::enumOptions($cfg['table'], $column);
            }

            $field = [
                'cle'        => $column,
                'libelle'    => (string) ($meta['libelle'] ?? humanize($column)),
                'type'       => $type,
                'requis'     => in_array($column, $cfg['required'], true),
                'aide'       => $meta['aide'] ?? null,
                'pas'        => $meta['pas'] ?? null,
                'options'    => [],
                'depends_on' => $meta['depends_on'] ?? null,
            ];

            if (is_array($options)) {
                foreach ($options as $value => $label) {
                    $field['options'][] = ['valeur' => (string) $value, 'libelle' => (string) $label, 'groupe' => null];
                }
            }

            $relations = $meta['sources'] ?? (isset($meta['source']) ? [$meta['source']] : []);
            foreach ($relations as $source) {
                if (!isset($sources[$source])) {
                    continue;
                }
                $cache[$source] ??= Database::select($sources[$source]);
                foreach ($cache[$source] as $row) {
                    $field['options'][] = [
                        'valeur'  => (string) $row['id'],
                        'libelle' => (string) $row['label'],
                        'groupe'  => $meta['sources'] ?? null
                            ? strtoupper($source === 'suppliers' ? 'SUPPLIER' : ($source === 'customers' ? 'CUSTOMER' : $source))
                            : null,
                    ];
                }
            }

            $fields[] = $field;
        }

        return $fields;
    }

    /**
     * Valeurs possibles d'une colonne ENUM relevées dans le schéma réel.
     *
     * @return array<string,string>|null  valeur => libellé
     */
    private static function enumOptions(string $table, string $column): ?array
    {
        $type = (string) Database::scalar(
            'SELECT COLUMN_TYPE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c',
            [':t' => $table, ':c' => $column]
        );

        if (!str_starts_with($type, 'enum(')) {
            return null;
        }

        preg_match_all("/'([^']*)'/", $type, $matches);

        $options = [];
        foreach ($matches[1] ?? [] as $value) {
            $options[$value] = humanize($value);
        }

        return $options === [] ? null : $options;
    }
}
