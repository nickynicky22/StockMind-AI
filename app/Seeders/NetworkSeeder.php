<?php
declare(strict_types=1);

namespace App\Seeders;

use App\Core\Database;

/**
 * NetworkSeeder — réseau logistique, tiers et catalogue produit.
 */
final class NetworkSeeder
{
    public static function run(): array
    {
        $stats = [];
        $stats['sites']       = self::sites();
        $stats['warehouses']  = self::warehouses();
        $stats['zones']       = self::zones();
        $stats['racks']       = self::racks();
        $stats['locations']   = self::locations();
        $stats['suppliers']   = self::suppliers();
        $stats['customers']   = self::customers();
        $stats['contacts']    = self::contacts();
        $stats['products']    = self::products();
        $stats['product_variants'] = self::productVariants();
        $stats['product_suppliers'] = self::productSuppliers();
        $stats['contracts']   = self::contracts();

        return $stats;
    }

    // ==================================================================
    // STRUCTURE PHYSIQUE
    // ==================================================================

    public static function siteDefinitions(): array
    {
        return [
            ['SITE-LYON', 'Site principal de Lyon', 'WAREHOUSE', 'Lyon', '69000', 'France', 45.7640, 4.8357],
            ['SITE-PARIS', 'Site logistique Île-de-France', 'WAREHOUSE', 'Gennevilliers', '92230', 'France', 48.9330, 2.2950],
            ['SITE-MARSEILLE', 'Plateforme Sud', 'WAREHOUSE', 'Marseille', '13000', 'France', 43.2965, 5.3698],
            ['SITE-SIEGE', 'Siège administratif', 'HEADQUARTERS', 'Lyon', '69002', 'France', 45.7578, 4.8320],
        ];
    }

    private static function sites(): int
    {
        $count = 0;
        foreach (self::siteDefinitions() as [$code, $name, $type, $city, $postal, $country, $lat, $lng]) {
            $exists = (int) Database::scalar('SELECT COUNT(*) FROM sites WHERE code = :c', [':c' => $code]);
            if ($exists > 0) {
                continue;
            }
            Database::insert('sites', [
                'code' => $code, 'name' => $name, 'site_type' => $type,
                'city' => $city, 'postal_code' => $postal, 'country' => $country,
                'latitude' => $lat, 'longitude' => $lng,
                'timezone' => 'Europe/Paris', 'is_active' => 1,
            ]);
            $count++;
        }
        return $count;
    }

    public static function warehouseDefinitions(): array
    {
        return [
            ['WH-LYON-CENTRAL', 'SITE-LYON', 'Entrepôt central de Lyon', 'CENTRAL', 'Lyon', 'France', 24000, 20000, 12000, null, null],
            ['WH-PARIS-NORD', 'SITE-PARIS', 'Entrepôt Île-de-France Nord', 'REGIONAL', 'Gennevilliers', 'France', 15000, 12500, 8000, null, null],
            ['WH-MARSEILLE-SUD', 'SITE-MARSEILLE', 'Plateforme logistique Sud', 'REGIONAL', 'Marseille', 'France', 11000, 9000, 6000, null, null],
            ['WH-LYON-FROID', 'SITE-LYON', 'Chambre froide Lyon', 'COLD', 'Lyon', 'France', 2500, 1800, 900, 2.0, 6.0],
            ['WH-LYON-TRANSIT', 'SITE-LYON', 'Zone de transit et cross-docking', 'TRANSIT', 'Lyon', 'France', 3000, 2600, 1500, null, null],
        ];
    }

    private static function warehouses(): int
    {
        $count = 0;
        foreach (self::warehouseDefinitions() as [$code, $siteCode, $name, $type, $city, $country, $total, $usable, $pallet, $tmin, $tmax]) {
            $exists = (int) Database::scalar('SELECT COUNT(*) FROM warehouses WHERE code = :c', [':c' => $code]);
            if ($exists > 0) {
                continue;
            }
            $siteId = (int) Database::scalar('SELECT id FROM sites WHERE code = :c', [':c' => $siteCode]);
            if ($siteId === 0) {
                continue;
            }
            Database::insert('warehouses', [
                'site_id' => $siteId, 'code' => $code, 'name' => $name, 'warehouse_type' => $type,
                'city' => $city, 'country' => $country,
                'total_area_m2' => $total, 'usable_area_m2' => $usable, 'max_pallet_positions' => $pallet,
                'temperature_min' => $tmin, 'temperature_max' => $tmax, 'is_active' => 1,
            ]);
            $count++;
        }
        return $count;
    }

    private static function zones(): int
    {
        $templates = [
            ['RECEPTION', 'Zone de réception', 'RECEIVING', 10],
            ['STOCK-A', 'Zone de stockage A — palettier', 'STORAGE', 50],
            ['STOCK-B', 'Zone de stockage B — vrac', 'STORAGE', 60],
            ['PICKING', 'Zone de prélèvement', 'PICKING', 20],
            ['PACKING', 'Zone de colisage', 'PACKING', 30],
            ['EXPEDITION', 'Zone d\'expédition', 'SHIPPING', 40],
            ['QUARANTAINE', 'Zone de quarantaine qualité', 'QUARANTINE', 70],
            ['RETOURS', 'Zone de traitement des retours', 'RETURNS', 80],
        ];

        $count = 0;
        $warehouses = Database::select('SELECT id, code, warehouse_type FROM warehouses WHERE deleted_at IS NULL');

        foreach ($warehouses as $warehouse) {
            $list = $templates;

            if ($warehouse['warehouse_type'] === 'TRANSIT') {
                $list = [
                    ['RECEPTION', 'Zone de réception', 'RECEIVING', 10],
                    ['CROSSDOCK', 'Zone de cross-docking', 'CROSSDOCK', 15],
                    ['EXPEDITION', 'Zone d\'expédition', 'SHIPPING', 40],
                ];
            } elseif ($warehouse['warehouse_type'] === 'COLD') {
                // Un site qui prélève doit aussi pouvoir coliser : sans zone de
                // colisage, la clôture d'une ligne de prélèvement échouerait et
                // le parcours de préparation resterait bloqué en plein flux.
                $list = [
                    ['RECEPTION', 'Sas frigorifique', 'RECEIVING', 10],
                    ['STOCK-FROID', 'Zone négative', 'STORAGE', 20, ],
                    ['PICKING', 'Prélèvement froid', 'PICKING', 30],
                    ['PACKING', 'Colisage froid', 'PACKING', 35],
                    ['EXPEDITION', 'Quai d\'expédition froid', 'SHIPPING', 40],
                ];
            }

            foreach ($list as [$code, $name, $type, $priority]) {
                $exists = (int) Database::scalar(
                    'SELECT COUNT(*) FROM zones WHERE warehouse_id = :w AND code = :c',
                    [':w' => $warehouse['id'], ':c' => $code]
                );
                if ($exists > 0) {
                    continue;
                }
                Database::insert('zones', [
                    'warehouse_id' => (int) $warehouse['id'],
                    'code' => $code, 'name' => $name, 'zone_type' => $type,
                    'pick_priority' => $priority, 'is_active' => 1,
                ]);
                $count++;
            }
        }
        return $count;
    }

    private static function racks(): int
    {
        $count = 0;
        $zones = Database::select(
            "SELECT z.id, z.code AS zone_code, z.warehouse_id, w.code AS warehouse_code
             FROM zones z JOIN warehouses w ON w.id = z.warehouse_id
             WHERE z.zone_type = 'STORAGE'"
        );

        foreach ($zones as $zone) {
            $rackCount = 12;
            for ($i = 1; $i <= $rackCount; $i++) {
                $code = sprintf('R%02d', $i);
                $exists = (int) Database::scalar(
                    'SELECT COUNT(*) FROM racks WHERE zone_id = :z AND code = :c',
                    [':z' => $zone['id'], ':c' => $code]
                );
                if ($exists > 0) {
                    continue;
                }
                Database::insert('racks', [
                    'zone_id'      => (int) $zone['id'],
                    'code'         => $code,
                    'name'         => 'Rack ' . $code . ' (' . $zone['zone_code'] . ')',
                    'aisle'        => chr(64 + (int) ceil($i / 4)),
                    'bay'          => (string) ((($i - 1) % 4) + 1),
                    'levels_count' => 4,
                    'max_weight_kg' => 1200,
                    'x_position'   => $i * 3.5,
                    'y_position'   => 0,
                    'is_active'    => 1,
                ]);
                $count++;
            }
        }
        return $count;
    }

    private static function locations(): int
    {
        $count = 0;

        $zones = Database::select(
            'SELECT z.id, z.code AS zone_code, z.zone_type, z.warehouse_id, w.code AS warehouse_code
             FROM zones z JOIN warehouses w ON w.id = z.warehouse_id'
        );

        foreach ($zones as $zone) {
            $warehouseCode = (string) $zone['warehouse_code'];
            $zoneCode      = (string) $zone['zone_code'];

            // Emplacements palettiers (4 niveaux) dans les zones de stockage
            if ($zone['zone_type'] === 'STORAGE') {
                $racks = Database::select('SELECT id, code FROM racks WHERE zone_id = :z', [':z' => $zone['id']]);
                foreach ($racks as $rack) {
                    for ($level = 1; $level <= 4; $level++) {
                        $code = sprintf('%s-%s-%s-%02d', $warehouseCode, $zoneCode, $rack['code'], $level);

                        $exists = (int) Database::scalar('SELECT COUNT(*) FROM locations WHERE code = :c', [':c' => $code]);
                        if ($exists > 0) {
                            continue;
                        }

                        Database::insert('locations', [
                            'warehouse_id'   => (int) $zone['warehouse_id'],
                            'zone_id'        => (int) $zone['id'],
                            'rack_id'        => (int) $rack['id'],
                            'code'           => $code,
                            'full_code'      => $code,
                            'level_no'       => $level,
                            'location_type'  => $level === 1 ? 'BULK' : 'PALLET',
                            'pick_sequence'  => ((int) $rack['id'] * 10) + $level,
                            'max_weight_kg'  => $level === 1 ? 900 : 700,
                            'max_volume_m3'  => 1.8,
                            'max_qty'        => $level === 1 ? 600 : 400,
                            'is_pickable'    => $level === 1 ? 1 : 0,
                            'is_receivable'  => 1,
                            'is_blocked'     => 0,
                            'is_active'      => 1,
                        ]);
                        $count++;
                    }
                }
                continue;
            }

            // Emplacements au sol pour les autres zones fonctionnelles
            $slots = match ($zone['zone_type']) {
                'PICKING'    => 24,
                'PACKING'    => 8,
                'RECEIVING'  => 6,
                'SHIPPING'   => 8,
                'QUARANTINE' => 6,
                'RETURNS'    => 6,
                'CROSSDOCK'  => 8,
                default      => 4,
            };

            for ($i = 1; $i <= $slots; $i++) {
                $code = sprintf('%s-%s-%03d', $warehouseCode, $zoneCode, $i);

                $exists = (int) Database::scalar('SELECT COUNT(*) FROM locations WHERE code = :c', [':c' => $code]);
                if ($exists > 0) {
                    continue;
                }

                Database::insert('locations', [
                    'warehouse_id'      => (int) $zone['warehouse_id'],
                    'zone_id'           => (int) $zone['id'],
                    'code'              => $code,
                    'full_code'         => $code,
                    'location_type'     => in_array($zone['zone_type'], ['SHIPPING', 'RECEIVING', 'CROSSDOCK'], true) ? 'DOCK' : 'FLOOR',
                    'pick_sequence'     => $i,
                    'max_weight_kg'     => 2000,
                    'max_volume_m3'     => 8.0,
                    'max_qty'           => 2000,
                    'is_pickable'       => $zone['zone_type'] === 'PICKING' ? 1 : 0,
                    'is_receivable'     => in_array($zone['zone_type'], ['RECEIVING', 'QUARANTINE', 'RETURNS'], true) ? 1 : 0,
                    'is_blocked'        => 0,
                    'is_active'         => 1,
                ]);
                $count++;
            }
        }

        return $count;
    }

    // ==================================================================
    // FOURNISSEURS
    // ==================================================================

    public static function supplierDefinitions(): array
    {
        return [
            ['F-001', 'TechnoVision Distribution', 'TechnoVision SAS', 'Paris', 'France', 7, 30, 'EUR', 0.88, 'LOW'],
            ['F-002', 'PowerX Industrie GmbH', 'PowerX Industrie GmbH', 'Stuttgart', 'Allemagne', 14, 45, 'EUR', 0.72, 'MEDIUM'],
            ['F-003', 'AquaPure S.p.A.', 'AquaPure Italia S.p.A.', 'Milan', 'Italie', 12, 30, 'EUR', 0.81, 'LOW'],
            ['F-004', 'Nordik Furniture AB', 'Nordik Furniture AB', 'Göteborg', 'Suède', 21, 60, 'EUR', 0.65, 'HIGH'],
            ['F-005', 'SafeGuard Protection', 'SafeGuard SAS', 'Lyon', 'France', 5, 15, 'EUR', 0.93, 'LOW'],
            ['F-006', 'PackPro Solutions BV', 'PackPro Solutions B.V.', 'Rotterdam', 'Pays-Bas', 9, 30, 'EUR', 0.86, 'LOW'],
            ['F-007', 'NutriFarm Alimentación', 'NutriFarm S.L.', 'Valence', 'Espagne', 16, 45, 'EUR', 0.74, 'MEDIUM'],
            ['F-008', 'RobustTools Sp. z o.o.', 'RobustTools Sp. z o.o.', 'Pozna?', 'Pologne', 18, 60, 'EUR', 0.58, 'HIGH'],
            ['F-009', 'OmniTech Components', 'OmniTech Electronics Ltd', 'Shenzhen', 'Chine', 45, 30, 'USD', 0.61, 'HIGH'],
            ['F-010', 'CleanLab Professional', 'CleanLab NV', 'Anvers', 'Belgique', 8, 30, 'EUR', 0.89, 'LOW'],
            ['F-011', 'Mediterra Fresh', 'Mediterra Fresh SARL', 'Marseille', 'France', 4, 15, 'EUR', 0.91, 'LOW'],
            ['F-012', 'EuroCable Systems', 'EuroCable Systems GmbH', 'Munich', 'Allemagne', 11, 45, 'EUR', 0.78, 'MEDIUM'],
        ];
    }

    private static function suppliers(): int
    {
        $count = 0;
        foreach (self::supplierDefinitions() as [$code, $name, $legal, $city, $country, $leadTime, $payment, $currency, $rating, $risk]) {
            $exists = (int) Database::scalar('SELECT COUNT(*) FROM suppliers WHERE code = :c', [':c' => $code]);
            if ($exists > 0) {
                continue;
            }

            Database::insert('suppliers', [
                'code'              => $code,
                'name'              => $name,
                'legal_name'        => $legal,
                'email'             => strtolower(str_replace([' ', '.'], ['', ''], $code)) . '@fournisseur-demo.fr',
                'phone'             => '+33 4 ' . str_pad((string) random_int(10000000, 99999999), 8, '0'),
                'city'              => $city,
                'country'           => $country,
                'currency'          => $currency,
                'payment_terms_days' => $payment,
                'incoterm'          => $country === 'France' ? 'DAP' : 'CIF',
                'default_lead_time' => $leadTime,
                'min_order_amount'  => 250,
                'rating'            => $rating,
                'risk_level'        => $risk,
                'status'            => 'ACTIVE',
                'is_preferred'      => $rating > 0.85 ? 1 : 0,
                'notes'             => 'Fournisseur de référence pour la gamme ' . $name . '.',
            ]);
            $count++;
        }
        return $count;
    }

    // ==================================================================
    // CLIENTS
    // ==================================================================

    public static function customerDefinitions(): array
    {
        return [
            ['C-001', 'Groupe RetailMax', 'COMPANY', 'Paris', 'France', 'Grande distribution', 250000],
            ['C-002', 'Bureautique Pro SARL', 'COMPANY', 'Lyon', 'France', 'Revendeur B2B', 120000],
            ['C-003', 'Hôtel Le Panorama', 'COMPANY', 'Nice', 'France', 'Hôtellerie', 60000],
            ['C-004', 'Industries Martin & Fils', 'COMPANY', 'Grenoble', 'France', 'Industrie', 180000],
            ['C-005', 'Clinique Saint-Michel', 'COMPANY', 'Toulouse', 'France', 'Santé', 95000],
            ['C-006', 'Résidences Les Cèdres', 'COMPANY', 'Bordeaux', 'France', 'Immobilier', 45000],
            ['C-007', 'TechHub Coworking', 'COMPANY', 'Lille', 'France', 'Espaces de travail', 35000],
            ['C-008', 'Distri Sud SAS', 'RESELLER', 'Marseille', 'France', 'Distributeur', 200000],
            ['C-009', 'Restaurant Le Gourmet', 'COMPANY', 'Lyon', 'France', 'Restauration', 25000],
            ['C-010', 'Municipalité de Villeurbanne', 'PUBLIC', 'Villeurbanne', 'France', 'Secteur public', 150000],
            ['C-011', 'Atelier Créatif Dubois', 'COMPANY', 'Nantes', 'France', 'Artisanat', 30000],
            ['C-012', 'Logistique Atlantique', 'COMPANY', 'Rennes', 'France', 'Transport', 110000],
            ['C-013', 'Coopérative Agricole Sud', 'COMPANY', 'Avignon', 'France', 'Agriculture', 85000],
            ['C-014', 'Centre Commercial Part-Dieu', 'COMPANY', 'Lyon', 'France', 'Commerce', 160000],
            ['C-015', 'École Supérieure Technique', 'PUBLIC', 'Grenoble', 'France', 'Éducation', 40000],
        ];
    }

    private static function customers(): int
    {
        $count = 0;
        foreach (self::customerDefinitions() as [$code, $name, $type, $city, $country, $segment, $creditLimit]) {
            $exists = (int) Database::scalar('SELECT COUNT(*) FROM customers WHERE code = :c', [':c' => $code]);
            if ($exists > 0) {
                continue;
            }

            Database::insert('customers', [
                'code'               => $code,
                'name'               => $name,
                'customer_type'      => $type,
                'email'              => 'contact@' . strtolower(preg_replace('/[^a-z0-9]/i', '', $code)) . '-client.fr',
                'phone'              => '+33 ' . random_int(1, 9) . ' ' . str_pad((string) random_int(10000000, 99999999), 8, '0'),
                'city'               => $city,
                'country'            => $country,
                'currency'           => 'EUR',
                'payment_terms_days' => $type === 'PUBLIC' ? 45 : 30,
                'credit_limit'       => $creditLimit,
                'outstanding_balance' => random_int(0, (int) ($creditLimit * 0.35)),
                'segment'            => $segment,
                'status'             => 'ACTIVE',
            ]);
            $count++;
        }
        return $count;
    }

    // ==================================================================
    // CONTACTS
    // ==================================================================

    /**
     * Interlocuteurs d'un tiers.
     *
     * Les noms sont tirés de deux viviers fixes parcourus par un curseur :
     * le jeu de démonstration reste déterministe d'une installation à l'autre,
     * ce qui rend les tests et les captures d'écran reproductibles.
     */
    private static function contacts(): int
    {
        if ((int) Database::scalar('SELECT COUNT(*) FROM contacts') > 0) {
            return 0;
        }

        $firstNames = [
            'Camille', 'Julien', 'Sofia', 'Marc', 'Inès', 'Thomas', 'Laura', 'Nicolas', 'Élodie', 'Karim',
            'Chloé', 'Vincent', 'Amandine', 'Pierre', 'Nadia', 'Hugo', 'Sarah', 'Antoine', 'Manon', 'Rachid',
            'Claire', 'David', 'Julie', 'Olivier', 'Sophie', 'Mehdi', 'Céline', 'Bruno', 'Émilie', 'Laurent',
        ];
        $lastNames = [
            'Bernard', 'Moreau', 'Rossi', 'Lefèvre', 'Nguyen', 'Petit', 'Girard', 'Dubois', 'Faure', 'Benali',
            'Rousseau', 'Mercier', 'Blanc', 'Guérin', 'Haddad', 'Leroy', 'Fontaine', 'Chevalier', 'Marchand', 'Silva',
            'Perrin', 'Bonnet', 'Dupont', 'Renaud', 'Colin', 'Barbier', 'Lucas', 'Aubert', 'Gérard', 'Muller',
        ];

        $roles = [
            'SUPPLIER' => [
                'Responsable commercial', 'Responsable achats', 'Service clientèle',
                'Direction commerciale', 'Comptabilité fournisseurs',
            ],
            'CUSTOMER' => [
                'Responsable achats', 'Comptabilité fournisseurs', 'Gestionnaire de parc',
                'Direction générale', 'Responsable logistique',
            ],
        ];

        $owners = [
            ['SUPPLIER', Database::select('SELECT id, code FROM suppliers WHERE deleted_at IS NULL ORDER BY code')],
            ['CUSTOMER', Database::select('SELECT id, code FROM customers WHERE deleted_at IS NULL ORDER BY code')],
        ];

        $rows   = [];
        $cursor = 0;

        foreach ($owners as [$type, $list]) {
            // Décalage du vivier selon le type : deux tiers différents ne
            // reçoivent pas les mêmes noms au même rang.
            $offset = $type === 'SUPPLIER' ? 0 : 11;

            foreach ($list as $index => $owner) {
                // Domaine de messagerie cohérent avec le code du tiers
                $domain = strtolower(str_replace(['_', ' '], ['-', ''], (string) $owner['code'])) . '-demo.fr';
                $count  = 2 + ($index % 2);

                for ($position = 0; $position < $count; $position++) {
                    $first = $firstNames[($cursor + $offset) % count($firstNames)];
                    $last  = $lastNames[($cursor * 7 + $offset + 3) % count($lastNames)];
                    $cursor++;

                    $rows[] = [
                        'owner_type' => $type,
                        'owner_id'   => (int) $owner['id'],
                        'full_name'  => $first . ' ' . $last,
                        'role'       => $roles[$type][($index + $position) % count($roles[$type])],
                        'email'      => self::slug($first . ' ' . $last) . '@' . $domain,
                        'phone'      => sprintf(
                            '+33 %d %02d %02d %02d %02d',
                            1 + ($cursor % 9),
                            $cursor % 100,
                            ($cursor * 3) % 100,
                            ($cursor * 7) % 100,
                            ($cursor * 11) % 100
                        ),
                        'is_primary' => $position === 0 ? 1 : 0,
                    ];
                }
            }
        }

        foreach ($rows as $row) {
            Database::insert('contacts', $row);
        }

        return count($rows);
    }

    // ==================================================================
    // PRODUITS
    // ==================================================================

    /**
     * Catalogue produit : [sku, nom, catégorie, marque, type, unité, coût, prix, péremption, lot, série, délai]
     */
    public static function productDefinitions(): array
    {
        return [
            // Informatique & périphériques
            ['ELEC-INFO-001', 'Ordinateur portable ProBook 15"', 'ELEC-INFO', 'TCHNO', 'GOODS', 'PCE', 620.00, 899.00, 0, 0, 1, 14],
            ['ELEC-INFO-002', 'Écran 27" QHD ErgoStand', 'ELEC-INFO', 'TCHNO', 'GOODS', 'PCE', 195.00, 289.00, 0, 0, 1, 14],
            ['ELEC-INFO-003', 'Station d\'accueil USB-C 12-en-1', 'ELEC-INFO', 'OMNITECH', 'GOODS', 'PCE', 68.00, 119.00, 0, 0, 0, 21],
            ['ELEC-INFO-004', 'Clavier mécanique AZERTY rétroéclairé', 'ELEC-INFO', 'TCHNO', 'GOODS', 'PCE', 42.00, 79.00, 0, 0, 0, 14],
            ['ELEC-INFO-005', 'Souris ergonomique sans fil', 'ELEC-INFO', 'TCHNO', 'GOODS', 'PCE', 21.00, 39.90, 0, 0, 0, 14],
            ['ELEC-INFO-006', 'Disque SSD NVMe 1 To', 'ELEC-INFO', 'OMNITECH', 'GOODS', 'PCE', 78.00, 129.00, 0, 0, 1, 21],
            ['ELEC-INFO-007', 'Imprimante laser multifonction A4', 'ELEC-INFO', 'TCHNO', 'GOODS', 'PCE', 245.00, 379.00, 0, 0, 1, 18],
            ['ELEC-INFO-008', 'Toner laser noir haute capacité', 'ELEC-INFO', 'OMNITECH', 'CONSUMABLE', 'PCE', 48.00, 89.00, 0, 1, 0, 12],

            // Mobilité & téléphonie
            ['ELEC-MOB-001', 'Smartphone professionnel 5G 128 Go', 'ELEC-MOB', 'TCHNO', 'GOODS', 'PCE', 385.00, 549.00, 0, 0, 1, 16],
            ['ELEC-MOB-002', 'Tablette tactile 11" 128 Go', 'ELEC-MOB', 'TCHNO', 'GOODS', 'PCE', 310.00, 459.00, 0, 0, 1, 16],
            ['ELEC-MOB-003', 'Batterie externe 20 000 mAh', 'ELEC-MOB', 'OMNITECH', 'GOODS', 'PCE', 26.00, 49.90, 0, 0, 0, 21],
            ['ELEC-MOB-004', 'Casque Bluetooth réduction de bruit', 'ELEC-AUD', 'TCHNO', 'GOODS', 'PCE', 118.00, 199.00, 0, 0, 0, 16],

            // Audio & vidéo
            ['ELEC-AUD-001', 'Vidéoprojecteur Full HD 4000 lumens', 'ELEC-AUD', 'TCHNO', 'GOODS', 'PCE', 420.00, 649.00, 0, 0, 1, 21],
            ['ELEC-AUD-002', 'Barre de son professionnelle 120 W', 'ELEC-AUD', 'TCHNO', 'GOODS', 'PCE', 165.00, 259.00, 0, 0, 0, 18],
            ['ELEC-AUD-003', 'Microphone conférence USB', 'ELEC-AUD', 'OMNITECH', 'GOODS', 'PCE', 72.00, 129.00, 0, 0, 0, 18],

            // Réseau & connectique
            ['ELEC-NET-001', 'Switch Gigabit 24 ports', 'ELEC-NET', 'OMNITECH', 'GOODS', 'PCE', 138.00, 219.00, 0, 0, 1, 21],
            ['ELEC-NET-002', 'Point d\'accès Wi-Fi 6 dual band', 'ELEC-NET', 'OMNITECH', 'GOODS', 'PCE', 112.00, 179.00, 0, 0, 1, 21],
            ['ELEC-NET-003', 'Câble réseau Cat6A blindé — 305 m', 'ELEC-NET', 'EUROCABLE', 'GOODS', 'BOX', 145.00, 229.00, 0, 0, 0, 11],
            ['ELEC-NET-004', 'Baie de brassage 42U', 'ELEC-NET', 'EUROCABLE', 'GOODS', 'PCE', 385.00, 579.00, 0, 0, 1, 11],
            ['ELEC-NET-005', 'Connecteur RJ45 Cat6 (sachet de 100)', 'ELEC-NET', 'EUROCABLE', 'CONSUMABLE', 'BOX', 32.00, 59.90, 0, 1, 0, 11],

            // Électroménager de cuisine
            ['HOME-KIT-001', 'Machine à café professionnelle 2 groupes', 'HOME-KIT', 'AQUA', 'GOODS', 'PCE', 1250.00, 1890.00, 0, 0, 1, 12],
            ['HOME-KIT-002', 'Four à convection 10 niveaux', 'HOME-KIT', 'AQUA', 'GOODS', 'PCE', 2100.00, 3150.00, 0, 0, 1, 12],
            ['HOME-KIT-003', 'Lave-vaisselle professionnel 500 couverts/h', 'HOME-KIT', 'AQUA', 'GOODS', 'PCE', 1780.00, 2690.00, 0, 0, 1, 12],
            ['HOME-KIT-004', 'Réfrigérateur 2 portes 1400 L', 'HOME-KIT', 'AQUA', 'GOODS', 'PCE', 1590.00, 2390.00, 0, 0, 1, 14],
            ['HOME-KIT-005', 'Micro-ondes professionnel 1800 W', 'HOME-KIT', 'AQUA', 'GOODS', 'PCE', 420.00, 649.00, 0, 0, 1, 14],

            // Entretien & propreté
            ['HOME-CLEAN-001', 'Aspirateur eau et poussière 30 L', 'HOME-CLEAN', 'AQUA', 'GOODS', 'PCE', 285.00, 439.00, 0, 0, 1, 12],
            ['HOME-CLEAN-002', 'Nettoyeur vapeur professionnel', 'HOME-CLEAN', 'AQUA', 'GOODS', 'PCE', 340.00, 519.00, 0, 0, 1, 12],
            ['CONSO-MAINT-001', 'Détergent multi-surfaces concentré 5 L', 'CONSO-MAINT', 'CLEANLAB', 'CONSUMABLE', 'L', 8.50, 18.90, 1, 1, 0, 8],
            ['CONSO-MAINT-002', 'Désinfectant surfaces alimentaires 5 L', 'CONSO-MAINT', 'CLEANLAB', 'CONSUMABLE', 'L', 11.20, 24.50, 1, 1, 0, 8],
            ['CONSO-MAINT-003', 'Savon liquide professionnel 5 L', 'CONSO-MAINT', 'CLEANLAB', 'CONSUMABLE', 'L', 6.80, 15.90, 1, 1, 0, 8],

            // Mobilier & rangement
            ['HOME-FUR-001', 'Bureau ajustable en hauteur 160 cm', 'HOME-FUR', 'NORDIK', 'GOODS', 'PCE', 420.00, 689.00, 0, 0, 0, 21],
            ['HOME-FUR-002', 'Chaise ergonomique lombaire', 'HOME-FUR', 'NORDIK', 'GOODS', 'PCE', 195.00, 329.00, 0, 0, 0, 21],
            ['HOME-FUR-003', 'Caisson mobile 3 tiroirs', 'HOME-FUR', 'NORDIK', 'GOODS', 'PCE', 115.00, 199.00, 0, 0, 0, 21],
            ['HOME-FUR-004', 'Étagère métallique 5 niveaux', 'HOME-FUR', 'NORDIK', 'GOODS', 'PCE', 88.00, 149.00, 0, 0, 0, 21],
            ['HOME-FUR-005', 'Vestiaire métallique 2 portes', 'HOME-FUR', 'NORDIK', 'GOODS', 'PCE', 245.00, 399.00, 0, 0, 1, 21],

            // Outillage professionnel
            ['INDUS-TOOL-001', 'Perceuse à percussion sans fil 18 V', 'INDUS-TOOL', 'POWERX', 'GOODS', 'PCE', 148.00, 239.00, 0, 0, 1, 14],
            ['INDUS-TOOL-002', 'Meuleuse d\'angle 125 mm', 'INDUS-TOOL', 'POWERX', 'GOODS', 'PCE', 89.00, 149.00, 0, 0, 1, 14],
            ['INDUS-TOOL-003', 'Coffret d\'outils 1/2" 94 pièces', 'INDUS-TOOL', 'ROBUST', 'GOODS', 'PCE', 178.00, 289.00, 0, 0, 0, 18],
            ['INDUS-TOOL-004', 'Chariot de service 3 plateaux', 'INDUS-TOOL', 'ROBUST', 'GOODS', 'PCE', 132.00, 219.00, 0, 0, 0, 18],
            ['INDUS-TOOL-005', 'Échelle télescopique aluminium 4,4 m', 'INDUS-TOOL', 'ROBUST', 'GOODS', 'PCE', 165.00, 279.00, 0, 0, 1, 18],
            ['INDUS-TOOL-006', 'Compresseur d\'air 100 L 3 CV', 'INDUS-TOOL', 'POWERX', 'GOODS', 'PCE', 465.00, 719.00, 0, 0, 1, 18],

            // Sécurité & protection
            ['INDUS-SAFE-001', 'Casque de chantier ventilé', 'INDUS-SAFE', 'SAFEGU', 'GOODS', 'PCE', 12.50, 24.90, 0, 0, 0, 5],
            ['INDUS-SAFE-002', 'Lunettes de protection anti-buée', 'INDUS-SAFE', 'SAFEGU', 'GOODS', 'PCE', 8.90, 18.50, 0, 0, 0, 5],
            ['INDUS-SAFE-003', 'Gants de manutention nitrile (paire)', 'INDUS-SAFE', 'SAFEGU', 'CONSUMABLE', 'PCE', 4.20, 9.90, 0, 0, 0, 5],
            ['INDUS-SAFE-004', 'Chaussures de sécurité S3', 'INDUS-SAFE', 'SAFEGU', 'GOODS', 'PCE', 58.00, 99.00, 0, 0, 0, 5],
            ['INDUS-SAFE-005', 'Gilet haute visibilité classe 2', 'INDUS-SAFE', 'SAFEGU', 'GOODS', 'PCE', 9.80, 19.90, 0, 0, 0, 5],
            ['INDUS-SAFE-006', 'Harnais antichute complet', 'INDUS-SAFE', 'SAFEGU', 'GOODS', 'PCE', 148.00, 245.00, 0, 0, 1, 8],

            // Composants électriques
            ['INDUS-ELEC-001', 'Disjoncteur différentiel 30 mA 20 A', 'INDUS-ELEC', 'EUROCABLE', 'GOODS', 'PCE', 28.00, 52.00, 0, 0, 0, 11],
            ['INDUS-ELEC-002', 'Coffret électrique étanche IP65 24 modules', 'INDUS-ELEC', 'EUROCABLE', 'GOODS', 'PCE', 68.00, 119.00, 0, 0, 0, 11],
            ['INDUS-ELEC-003', 'Rallonge électrique 25 m IP44', 'INDUS-ELEC', 'EUROCABLE', 'GOODS', 'PCE', 42.00, 79.00, 0, 0, 0, 11],
            ['INDUS-ELEC-004', 'Projecteur LED 150 W IP66', 'INDUS-ELEC', 'EUROCABLE', 'GOODS', 'PCE', 85.00, 149.00, 0, 0, 0, 11],

            // Emballages & palettes
            ['CONSO-PACK-001', 'Carton double cannelure 600x400x400', 'CONSO-PACK', 'PACKPRO', 'PACKAGING', 'BOX', 2.40, 4.90, 0, 0, 0, 9],
            ['CONSO-PACK-002', 'Palette Europe bois 1200x800', 'CONSO-PACK', 'PACKPRO', 'PACKAGING', 'PLT', 14.50, 27.00, 0, 0, 0, 9],
            ['CONSO-PACK-003', 'Film étirable 500 mm 23 µm', 'CONSO-PACK', 'PACKPRO', 'CONSUMABLE', 'PCE', 6.80, 14.50, 0, 1, 0, 9],
            ['CONSO-PACK-004', 'Ruban adhésif PP 48 mm (lot de 6)', 'CONSO-PACK', 'PACKPRO', 'CONSUMABLE', 'BOX', 7.20, 15.90, 0, 1, 0, 9],
            ['CONSO-PACK-005', 'Étiquette logistique adhésive (rouleau 500)', 'CONSO-PACK', 'PACKPRO', 'CONSUMABLE', 'PCE', 9.80, 19.90, 0, 1, 0, 9],

            // Épicerie sèche
            ['FOOD-DRY-001', 'Riz long grain 10 kg', 'FOOD-DRY', 'NUTFARM', 'GOODS', 'KG', 12.80, 24.90, 1, 1, 0, 16],
            ['FOOD-DRY-002', 'Farine T55 professionnelle 25 kg', 'FOOD-DRY', 'NUTFARM', 'GOODS', 'KG', 14.20, 28.50, 1, 1, 0, 16],
            ['FOOD-DRY-003', 'Huile d\'olive vierge extra 5 L', 'FOOD-DRY', 'NUTFARM', 'GOODS', 'L', 28.50, 52.00, 1, 1, 0, 16],
            ['FOOD-DRY-004', 'Sucre semoule 25 kg', 'FOOD-DRY', 'NUTFARM', 'GOODS', 'KG', 16.80, 32.00, 1, 1, 0, 16],
            ['FOOD-DRY-005', 'Café en grains 1 kg (lot de 6)', 'FOOD-DRY', 'NUTFARM', 'GOODS', 'BOX', 42.00, 78.00, 1, 1, 0, 16],

            // Produits frais
            ['FOOD-FRESH-001', 'Beurre doux plaquette 1 kg', 'FOOD-FRESH', 'MEDITERRA', 'GOODS', 'KG', 7.20, 13.90, 1, 1, 0, 4],
            ['FOOD-FRESH-002', 'Crème fraîche épaisse 5 L', 'FOOD-FRESH', 'MEDITERRA', 'GOODS', 'L', 9.40, 17.50, 1, 1, 0, 4],
            ['FOOD-FRESH-003', 'Fromage râpé 2 kg', 'FOOD-FRESH', 'MEDITERRA', 'GOODS', 'KG', 13.80, 26.50, 1, 1, 0, 4],
            ['FOOD-FRESH-004', 'Saumon frais filet (kg)', 'FOOD-FRESH', 'MEDITERRA', 'GOODS', 'KG', 18.90, 34.50, 1, 1, 0, 4],
            ['FOOD-FRESH-005', 'Yaourt nature 125 g (pack de 16)', 'FOOD-FRESH', 'MEDITERRA', 'GOODS', 'BOX', 8.60, 16.90, 1, 1, 0, 4],
        ];
    }

    private static function products(): int
    {
        $count = 0;
        $categories = self::lookup('categories');
        $brands     = self::lookup('brands');
        $units      = self::lookup('units', 'code');

        foreach (self::productDefinitions() as [$sku, $name, $categoryCode, $brandCode, $type, $unitCode, $cost, $price, $perishable, $lot, $serial, $leadTime]) {
            $exists = (int) Database::scalar('SELECT COUNT(*) FROM products WHERE sku = :s', [':s' => $sku]);
            if ($exists > 0) {
                continue;
            }

            $categoryId   = $categories[$categoryCode] ?? null;
            $brandId      = $brands[$brandCode] ?? null;
            $unitId       = $units[$unitCode] ?? null;

            // Politique de stock dérivée de la valeur et de la criticité
            $valueTier    = $cost > 500 ? 'high' : ($cost > 50 ? 'mid' : 'low');
            $safetyStock  = match ($valueTier) { 'high' => 3.0, 'mid' => 12.0, 'low' => 40.0 };
            $reorderPoint = $safetyStock + ($valueTier === 'high' ? 2 : ($valueTier === 'mid' ? 10 : 30));
            $maxStock     = $reorderPoint * ($valueTier === 'high' ? 2.5 : 3.5);
            $reorderQty   = max(1, round($reorderPoint * 1.6));

            Database::insert('products', [
                'sku'               => $sku,
                'name'              => $name,
                'description'       => $name . ' — référence ' . $sku,
                'category_id'       => $categoryId,
                'brand_id'          => $brandId,
                'unit_id'           => $unitId,
                'purchase_unit_id'  => $unitId,
                'barcode'           => self::ean13($sku),
                'product_type'      => $type,
                'weight_kg'         => round($cost / 100, 3),
                'volume_m3'         => round($cost / 3000, 5),
                'is_perishable'     => $perishable,
                'shelf_life_days'   => $perishable ? ($leadTime < 5 ? 21 : 180) : null,
                'requires_lot'      => $lot,
                'requires_serial'   => $serial,
                'is_hazardous'      => str_contains($sku, 'MAINT') || str_contains($sku, 'ELEC-002'),
                'min_stock'         => $safetyStock * 0.6,
                'max_stock'         => $maxStock,
                'safety_stock'      => $safetyStock,
                'reorder_point'     => $reorderPoint,
                'reorder_quantity'  => $reorderQty,
                'reorder_policy'    => 'MIN_MAX',
                'lead_time_days'    => $leadTime,
                'cost_price'        => $cost,
                'last_cost_price'   => $cost,
                'selling_price'     => $price,
                'tax_rate'          => $perishable ? 5.5 : 20.0,
                'currency'          => 'EUR',
                'valuation_method'  => 'AVERAGE',
                'is_active'         => 1,
                'is_sellable'       => 1,
                'is_purchasable'    => 1,
            ]);
            $count++;
        }
        return $count;
    }

    /**
     * Déclinaisons du catalogue : SKU parent => liste de variantes.
     *
     * Chaque variante s'écrit [suffixe de SKU, libellé, attributs, facteur de
     * coût, facteur de prix]. Les facteurs traduisent la réalité commerciale :
     * une finition ou une pointure supérieure coûte et se vend un peu plus cher,
     * un conditionnement en lot se facture au multiple de la pièce.
     */
    public static function variantDefinitions(): array
    {
        return [
            'HOME-FUR-001' => [
                ['CHENE', 'Finition chêne clair', ['finition' => 'Chêne clair', 'largeur' => '160 cm'], 1.00, 1.00],
                ['NOYER', 'Finition noyer', ['finition' => 'Noyer', 'largeur' => '160 cm'], 1.06, 1.08],
                ['BLANC', 'Finition blanc mat', ['finition' => 'Blanc mat', 'largeur' => '160 cm'], 0.98, 1.00],
            ],
            'HOME-FUR-002' => [
                ['NOIR', 'Coloris noir', ['coloris' => 'Noir'], 1.00, 1.00],
                ['GRIS', 'Coloris gris anthracite', ['coloris' => 'Gris anthracite'], 1.00, 1.00],
                ['BLEU', 'Coloris bleu océan', ['coloris' => 'Bleu océan'], 1.02, 1.03],
            ],
            'HOME-FUR-004' => [
                ['GRIS', 'Coloris gris', ['coloris' => 'Gris'], 1.00, 1.00],
                ['BLEU', 'Coloris bleu', ['coloris' => 'Bleu'], 1.00, 1.00],
            ],
            'HOME-FUR-005' => [
                ['2P', 'Configuration deux portes', ['configuration' => '2 portes'], 1.00, 1.00],
                ['3P', 'Configuration trois portes', ['configuration' => '3 portes'], 1.22, 1.18],
            ],
            'INDUS-SAFE-001' => [
                ['BLANC', 'Coloris blanc', ['coloris' => 'Blanc'], 1.00, 1.00],
                ['JAUNE', 'Coloris jaune haute visibilité', ['coloris' => 'Jaune'], 1.03, 1.05],
            ],
            'INDUS-SAFE-004' => [
                ['40', 'Pointure 40', ['pointure' => '40'], 1.00, 1.00],
                ['41', 'Pointure 41', ['pointure' => '41'], 1.00, 1.00],
                ['42', 'Pointure 42', ['pointure' => '42'], 1.00, 1.00],
                ['43', 'Pointure 43', ['pointure' => '43'], 1.00, 1.00],
                ['44', 'Pointure 44', ['pointure' => '44'], 1.02, 1.03],
            ],
            'ELEC-INFO-004' => [
                ['LINEAIRE', 'Commutateurs linéaires silencieux', ['switch' => 'Linéaire silencieux'], 1.00, 1.00],
                ['TACTILE', 'Commutateurs tactiles', ['switch' => 'Tactile'], 1.05, 1.06],
            ],
            'CONSO-PACK-001' => [
                ['L25', 'Lot de 25 cartons', ['conditionnement' => 'Lot de 25'], 24.00, 24.00],
                ['P100', 'Palette de 100 cartons', ['conditionnement' => 'Palette de 100'], 95.00, 95.00],
            ],
        ];
    }

    private static function productVariants(): int
    {
        if ((int) Database::scalar('SELECT COUNT(*) FROM product_variants') > 0) {
            return 0;
        }

        $parents = [];
        foreach (Database::select('SELECT id, sku, cost_price, selling_price FROM products') as $product) {
            $parents[(string) $product['sku']] = $product;
        }

        $count = 0;
        foreach (self::variantDefinitions() as $parentSku => $variants) {
            $parent = $parents[$parentSku] ?? null;
            if ($parent === null) {
                continue;
            }

            foreach ($variants as $rank => [$suffix, $label, $attributes, $costFactor, $priceFactor]) {
                $sku    = $parentSku . '-' . $suffix;
                $exists = (int) Database::scalar('SELECT COUNT(*) FROM product_variants WHERE sku = :s', [':s' => $sku]);
                if ($exists > 0) {
                    continue;
                }

                Database::insert('product_variants', [
                    'product_id'    => (int) $parent['id'],
                    'sku'           => $sku,
                    'name'          => $label,
                    'attributes'    => json_encode($attributes, JSON_UNESCAPED_UNICODE),
                    'barcode'       => self::ean13($parentSku . $rank . (string) $parent['id']),
                    'cost_price'    => round((float) $parent['cost_price'] * $costFactor, 2),
                    'selling_price' => round((float) $parent['selling_price'] * $priceFactor, 2),
                    'is_active'     => 1,
                ]);
                $count++;
            }
        }

        return $count;
    }

    private static function productSuppliers(): int
    {
        $count = 0;

        // Chaque produit est associé à son fournisseur selon la marque
        $mapping = [
            'TCHNO'     => 'F-001',
            'POWERX'    => 'F-002',
            'AQUA'      => 'F-003',
            'NORDIK'    => 'F-004',
            'SAFEGU'    => 'F-005',
            'PACKPRO'   => 'F-006',
            'NUTFARM'   => 'F-007',
            'ROBUST'    => 'F-008',
            'OMNITECH'  => 'F-009',
            'CLEANLAB'  => 'F-010',
            'EUROCABLE' => 'F-012',
            'MEDITERRA' => 'F-011',
        ];

        $products = Database::select(
            'SELECT p.id, p.sku, p.cost_price, p.lead_time_days, p.reorder_quantity, b.code AS brand_code
             FROM products p LEFT JOIN brands b ON b.id = p.brand_id'
        );

        // Fournisseurs alternatifs pour créer une vraie concurrence
        $alternatives = ['F-011', 'F-012'];

        foreach ($products as $product) {
            $primaryCode = $mapping[$product['brand_code'] ?? ''] ?? 'F-001';
            $primaryId   = (int) Database::scalar('SELECT id FROM suppliers WHERE code = :c', [':c' => $primaryCode]);
            if ($primaryId === 0) {
                continue;
            }

            $exists = (int) Database::scalar(
                'SELECT COUNT(*) FROM product_suppliers WHERE product_id = :p AND supplier_id = :s',
                [':p' => $product['id'], ':s' => $primaryId]
            );

            if ($exists === 0) {
                Database::insert('product_suppliers', [
                    'product_id'     => (int) $product['id'],
                    'supplier_id'    => $primaryId,
                    'supplier_sku'   => $product['sku'] . '-S',
                    'unit_price'     => $product['cost_price'],
                    'currency'       => 'EUR',
                    'min_order_qty'  => max(1, (int) ($product['reorder_quantity'] * 0.5)),
                    'pack_size'      => 1,
                    'lead_time_days' => (int) $product['lead_time_days'],
                    'is_preferred'   => 1,
                ]);
                $count++;
            }

            // Offre alternative sur une partie du catalogue (tous les 3 produits)
            if (((int) $product['id']) % 3 === 0) {
                $altCode = $alternatives[((int) $product['id']) % 2];
                $altId   = (int) Database::scalar('SELECT id FROM suppliers WHERE code = :c', [':c' => $altCode]);
                if ($altId === 0) {
                    continue;
                }

                $existsAlt = (int) Database::scalar(
                    'SELECT COUNT(*) FROM product_suppliers WHERE product_id = :p AND supplier_id = :s',
                    [':p' => $product['id'], ':s' => $altId]
                );

                if ($existsAlt === 0) {
                    Database::insert('product_suppliers', [
                        'product_id'     => (int) $product['id'],
                        'supplier_id'    => $altId,
                        'supplier_sku'   => $product['sku'] . '-ALT',
                        'unit_price'     => round((float) $product['cost_price'] * 1.07, 4),
                        'currency'       => 'EUR',
                        'min_order_qty'  => max(1, (int) ($product['reorder_quantity'] * 0.8)),
                        'pack_size'      => 1,
                        'lead_time_days' => (int) $product['lead_time_days'] + random_int(-2, 6),
                        'is_preferred'   => 0,
                    ]);
                    $count++;
                }
            }
        }

        return $count;
    }

    private static function contracts(): int
    {
        $count = 0;
        $suppliers = Database::select('SELECT id, code, name FROM suppliers WHERE status = :s LIMIT 8', [':s' => 'ACTIVE']);

        foreach ($suppliers as $index => $supplier) {
            $reference = sprintf('CTR-%s-%03d', date('Y'), $index + 1);
            $exists = (int) Database::scalar('SELECT COUNT(*) FROM supplier_contracts WHERE reference = :r', [':r' => $reference]);
            if ($exists > 0) {
                continue;
            }

            Database::insert('supplier_contracts', [
                'supplier_id' => (int) $supplier['id'],
                'reference'   => $reference,
                'title'       => 'Accord-cadre annuel — ' . $supplier['name'],
                'start_date'  => date('Y-01-01'),
                'end_date'    => date('Y-12-31'),
                'value'       => random_int(50000, 400000),
                'currency'    => 'EUR',
                'status'      => 'ACTIVE',
                'terms'       => 'Conditions négociées : remise sur volume à partir de 10 000 € de commande cumulée, '
                               . 'délai de paiement 30 jours fin de mois, pénalités de retard de 0,5 % par semaine entamée.',
            ]);
            $count++;
        }
        return $count;
    }

    // ==================================================================
    // UTILITAIRES
    // ==================================================================

    /** Construit une table de correspondance code => id. */
    private static function lookup(string $table, string $keyColumn = 'code'): array
    {
        $table = \App\Core\Database::assertIdentifier($table);
        $rows = Database::select("SELECT id, {$keyColumn} AS code_key FROM {$table}");
        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row['code_key']] = (int) $row['id'];
        }
        return $map;
    }

    /** Réduit un libellé à une forme utilisable dans une adresse électronique. */
    private static function slug(string $value): string
    {
        $value = strtr($value, [
            'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ã' => 'a',
            'ç' => 'c', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
            'î' => 'i', 'ï' => 'i', 'í' => 'i', 'ô' => 'o', 'ö' => 'o', 'ó' => 'o',
            'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u', 'ÿ' => 'y', 'ñ' => 'n',
            'À' => 'A', 'Â' => 'A', 'Ä' => 'A', 'Ç' => 'C', 'È' => 'E', 'É' => 'E',
            'Ê' => 'E', 'Ë' => 'E', 'Î' => 'I', 'Ï' => 'I', 'Ô' => 'O', 'Ö' => 'O',
            'Ù' => 'U', 'Û' => 'U', 'Ü' => 'U', 'Ñ' => 'N',
        ]);

        $value = strtolower($value);
        $value = preg_replace('/[^a-z0-9]+/', '.', $value) ?? '';

        return trim($value, '.');
    }

    /** Génère un code-barres EAN-13 cohérent avec sa clé de contrôle. */
    public static function ean13(string $seed): string
    {
        $digits = preg_replace('/\D/', '', $seed) ?: '0';
        $base   = str_pad(substr($digits, 0, 12), 12, '3', STR_PAD_LEFT);
        $base   = '34' . substr($base, 2, 10);

        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum += (int) $base[$i] * ($i % 2 === 0 ? 1 : 3);
        }
        $check = (10 - ($sum % 10)) % 10;

        return $base . $check;
    }
}
