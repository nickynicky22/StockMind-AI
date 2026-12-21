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
            ['SITE-ABIDJAN', 'Site principal d\'Abidjan', 'WAREHOUSE', 'Abidjan', '00225', 'Côte d\'Ivoire', 5.3599, -4.0083],
            ['SITE-SANPEDRO', 'Site logistique de San Pedro', 'WAREHOUSE', 'San Pedro', '00225', 'Côte d\'Ivoire', 4.7485, -6.6363],
            ['SITE-BOUAKE', 'Plateforme régionale de Bouaké', 'WAREHOUSE', 'Bouaké', '00225', 'Côte d\'Ivoire', 7.6906, -5.0198],
            ['SITE-SIEGE', 'Siège administratif d\'Abidjan', 'HEADQUARTERS', 'Abidjan', '00225', 'Côte d\'Ivoire', 5.3240, -4.0180],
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
                'timezone' => 'Africa/Abidjan', 'is_active' => 1,
            ]);
            $count++;
        }
        return $count;
    }

    public static function warehouseDefinitions(): array
    {
        return [
            ['WH-ABIDJAN-CENTRAL', 'SITE-ABIDJAN', 'Entrepôt central d\'Abidjan', 'CENTRAL', 'Abidjan', 'Côte d\'Ivoire', 24000, 20000, 12000, null, null],
            ['WH-SANPEDRO-PORT', 'SITE-SANPEDRO', 'Entrepôt portuaire de San Pedro', 'REGIONAL', 'San Pedro', 'Côte d\'Ivoire', 15000, 12500, 8000, null, null],
            ['WH-BOUAKE-NORD', 'SITE-BOUAKE', 'Entrepôt régional de Bouaké', 'REGIONAL', 'Bouaké', 'Côte d\'Ivoire', 11000, 9000, 6000, null, null],
            ['WH-ABIDJAN-FROID', 'SITE-ABIDJAN', 'Chambre froide d\'Abidjan', 'COLD', 'Abidjan', 'Côte d\'Ivoire', 2500, 1800, 900, 2.0, 6.0],
            ['WH-ABIDJAN-TRANSIT', 'SITE-ABIDJAN', 'Zone de transit et cross-docking', 'TRANSIT', 'Abidjan', 'Côte d\'Ivoire', 3000, 2600, 1500, null, null],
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
            ['F-001', 'IvoireTech Distribution', 'IvoireTech SARL', 'Abidjan', 'Côte d\'Ivoire', 7, 30, 'XOF', 0.88, 'LOW'],
            ['F-002', 'AfriTools Industrie', 'AfriTools SARL', 'Bouaké', 'Côte d\'Ivoire', 14, 45, 'XOF', 0.72, 'MEDIUM'],
            ['F-003', 'FroidIvoire Électroménager', 'FroidIvoire SARL', 'Abidjan', 'Côte d\'Ivoire', 12, 30, 'XOF', 0.81, 'LOW'],
            ['F-004', 'Mobilier Baoulé', 'Mobilier Baoulé SARL', 'Yamoussoukro', 'Côte d\'Ivoire', 21, 60, 'XOF', 0.65, 'HIGH'],
            ['F-005', 'Sécurité Plus CI', 'Sécurité Plus CI SARL', 'Abidjan', 'Côte d\'Ivoire', 5, 15, 'XOF', 0.93, 'LOW'],
            ['F-006', 'Emballage Ivoire', 'Emballage Ivoire SARL', 'San Pedro', 'Côte d\'Ivoire', 9, 30, 'XOF', 0.86, 'LOW'],
            ['F-007', 'Terroir CI Alimentation', 'Terroir CI SA', 'Korhogo', 'Côte d\'Ivoire', 16, 45, 'XOF', 0.74, 'MEDIUM'],
            ['F-008', 'Outils Robustes CI', 'Outils Robustes CI SARL', 'Bouaké', 'Côte d\'Ivoire', 18, 60, 'XOF', 0.58, 'HIGH'],
            ['F-009', 'Abidjan Composants', 'Abidjan Composants SARL', 'Abidjan', 'Côte d\'Ivoire', 45, 30, 'XOF', 0.61, 'HIGH'],
            ['F-010', 'Propreté Ivoire', 'Propreté Ivoire SARL', 'Abidjan', 'Côte d\'Ivoire', 8, 30, 'XOF', 0.89, 'LOW'],
            ['F-011', 'Frais du Littoral', 'Frais du Littoral SARL', 'San Pedro', 'Côte d\'Ivoire', 4, 15, 'XOF', 0.91, 'LOW'],
            ['F-012', 'Câble Ivoire', 'Câble Ivoire SA', 'Yamoussoukro', 'Côte d\'Ivoire', 11, 45, 'XOF', 0.78, 'MEDIUM'],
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
                'email'             => strtolower(str_replace([' ', '.'], ['', ''], $code)) . '@fournisseur-demo.ci',
                'phone'             => self::phoneNumber(random_int(0, 99999999)),
                'city'              => $city,
                'country'           => $country,
                'currency'          => $currency,
                'payment_terms_days' => $payment,
                'incoterm'          => $country === 'Côte d\'Ivoire' ? 'DAP' : 'CIF',
                'default_lead_time' => $leadTime,
                'min_order_amount'  => 150000,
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
            ['C-001', 'Groupe RetailMax CI', 'COMPANY', 'Abidjan', 'Côte d\'Ivoire', 'Grande distribution', 164000000],
            ['C-002', 'Bureautique Pro Abidjan', 'COMPANY', 'Abidjan', 'Côte d\'Ivoire', 'Revendeur B2B', 79000000],
            ['C-003', 'Hôtel Le Panorama', 'COMPANY', 'Assinie', 'Côte d\'Ivoire', 'Hôtellerie', 40000000],
            ['C-004', 'Industries Kouassi & Fils', 'COMPANY', 'Bouaké', 'Côte d\'Ivoire', 'Industrie', 118000000],
            ['C-005', 'Clinique Saint-Michel d\'Abidjan', 'COMPANY', 'Abidjan', 'Côte d\'Ivoire', 'Santé', 62000000],
            ['C-006', 'Résidences Les Palmiers', 'COMPANY', 'Abidjan', 'Côte d\'Ivoire', 'Immobilier', 30000000],
            ['C-007', 'TechHub Cocody', 'COMPANY', 'Abidjan', 'Côte d\'Ivoire', 'Espaces de travail', 23000000],
            ['C-008', 'Distri Sud San Pedro', 'RESELLER', 'San Pedro', 'Côte d\'Ivoire', 'Distributeur', 131000000],
            ['C-009', 'Restaurant Le Maquis d\'Or', 'COMPANY', 'Yamoussoukro', 'Côte d\'Ivoire', 'Restauration', 16000000],
            ['C-010', 'Mairie de Yopougon', 'PUBLIC', 'Abidjan', 'Côte d\'Ivoire', 'Secteur public', 98000000],
            ['C-011', 'Atelier Créatif Akissi', 'COMPANY', 'Abidjan', 'Côte d\'Ivoire', 'Artisanat', 20000000],
            ['C-012', 'Logistique Littoral CI', 'COMPANY', 'San Pedro', 'Côte d\'Ivoire', 'Transport', 72000000],
            ['C-013', 'Coopérative Agricole de Daloa', 'COMPANY', 'Daloa', 'Côte d\'Ivoire', 'Agriculture', 56000000],
            ['C-014', 'Centre Commercial Cap Nord', 'COMPANY', 'Korhogo', 'Côte d\'Ivoire', 'Commerce', 105000000],
            ['C-015', 'École Supérieure Technique de Bouaké', 'PUBLIC', 'Bouaké', 'Côte d\'Ivoire', 'Éducation', 26000000],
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
                'email'              => 'contact@' . strtolower(preg_replace('/[^a-z0-9]/i', '', $code)) . '-client.ci',
                'phone'              => self::phoneNumber(random_int(0, 99999999)),
                'city'               => $city,
                'country'            => $country,
                'currency'           => 'XOF',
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
            'Kouassi', 'Aya', 'Yao', 'Aminata', 'Konan', 'Fatoumata', 'Koffi', 'Aïcha', 'Serge', 'Mariam',
            'Adjoua', 'Ibrahim', 'Affoué', 'Jean-Marc', 'Bintou', 'Aristide', 'Nadège', 'Moussa', 'Estelle', 'Franck',
            'Salimata', 'Hervé', 'Kadidja', 'Patrick', 'Solange', 'Mamadou', 'Clarisse', 'Souleymane', 'Prisca', 'Éric',
        ];
        $lastNames = [
            'Yao', 'Konan', 'Koffi', 'Traoré', 'Diabaté', 'Ouattara', 'Coulibaly', 'Bamba', 'Kouamé', 'N\'Guessan',
            'Assi', 'Aka', 'Koné', 'Touré', 'Soro', 'Gbogbo', 'Zadi', 'Dadié', 'N\'Dri', 'Ehouman',
            'Bony', 'Gnahoré', 'Amani', 'Tia', 'Kacou', 'Guei', 'Doumbia', 'Sanogo', 'Sylla', 'Kouassi',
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
                $domain = strtolower(str_replace(['_', ' '], ['-', ''], (string) $owner['code'])) . '-demo.ci';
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
                        'phone'      => self::phoneNumber($cursor * 7919),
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
            ['ELEC-INFO-001', 'Ordinateur portable ProBook 15"', 'ELEC-INFO', 'TCHNO', 'GOODS', 'PCE', 620000.00, 899000.00, 0, 0, 1, 14],
            ['ELEC-INFO-002', 'Écran 27" QHD ErgoStand', 'ELEC-INFO', 'TCHNO', 'GOODS', 'PCE', 195000.00, 289000.00, 0, 0, 1, 14],
            ['ELEC-INFO-003', 'Station d\'accueil USB-C 12-en-1', 'ELEC-INFO', 'OMNITECH', 'GOODS', 'PCE', 68000.00, 119000.00, 0, 0, 0, 21],
            ['ELEC-INFO-004', 'Clavier mécanique AZERTY rétroéclairé', 'ELEC-INFO', 'TCHNO', 'GOODS', 'PCE', 42000.00, 79000.00, 0, 0, 0, 14],
            ['ELEC-INFO-005', 'Souris ergonomique sans fil', 'ELEC-INFO', 'TCHNO', 'GOODS', 'PCE', 21000.00, 39900.00, 0, 0, 0, 14],
            ['ELEC-INFO-006', 'Disque SSD NVMe 1 To', 'ELEC-INFO', 'OMNITECH', 'GOODS', 'PCE', 78000.00, 129000.00, 0, 0, 1, 21],
            ['ELEC-INFO-007', 'Imprimante laser multifonction A4', 'ELEC-INFO', 'TCHNO', 'GOODS', 'PCE', 245000.00, 379000.00, 0, 0, 1, 18],
            ['ELEC-INFO-008', 'Toner laser noir haute capacité', 'ELEC-INFO', 'OMNITECH', 'CONSUMABLE', 'PCE', 48000.00, 89000.00, 0, 1, 0, 12],

            // Mobilité & téléphonie
            ['ELEC-MOB-001', 'Smartphone professionnel 5G 128 Go', 'ELEC-MOB', 'TCHNO', 'GOODS', 'PCE', 385000.00, 549000.00, 0, 0, 1, 16],
            ['ELEC-MOB-002', 'Tablette tactile 11" 128 Go', 'ELEC-MOB', 'TCHNO', 'GOODS', 'PCE', 310000.00, 459000.00, 0, 0, 1, 16],
            ['ELEC-MOB-003', 'Batterie externe 20 000 mAh', 'ELEC-MOB', 'OMNITECH', 'GOODS', 'PCE', 26000.00, 49900.00, 0, 0, 0, 21],
            ['ELEC-MOB-004', 'Casque Bluetooth réduction de bruit', 'ELEC-AUD', 'TCHNO', 'GOODS', 'PCE', 118000.00, 199000.00, 0, 0, 0, 16],

            // Audio & vidéo
            ['ELEC-AUD-001', 'Vidéoprojecteur Full HD 4000 lumens', 'ELEC-AUD', 'TCHNO', 'GOODS', 'PCE', 420000.00, 649000.00, 0, 0, 1, 21],
            ['ELEC-AUD-002', 'Barre de son professionnelle 120 W', 'ELEC-AUD', 'TCHNO', 'GOODS', 'PCE', 165000.00, 259000.00, 0, 0, 0, 18],
            ['ELEC-AUD-003', 'Microphone conférence USB', 'ELEC-AUD', 'OMNITECH', 'GOODS', 'PCE', 72000.00, 129000.00, 0, 0, 0, 18],

            // Réseau & connectique
            ['ELEC-NET-001', 'Switch Gigabit 24 ports', 'ELEC-NET', 'OMNITECH', 'GOODS', 'PCE', 138000.00, 219000.00, 0, 0, 1, 21],
            ['ELEC-NET-002', 'Point d\'accès Wi-Fi 6 dual band', 'ELEC-NET', 'OMNITECH', 'GOODS', 'PCE', 112000.00, 179000.00, 0, 0, 1, 21],
            ['ELEC-NET-003', 'Câble réseau Cat6A blindé — 305 m', 'ELEC-NET', 'EUROCABLE', 'GOODS', 'BOX', 145000.00, 229000.00, 0, 0, 0, 11],
            ['ELEC-NET-004', 'Baie de brassage 42U', 'ELEC-NET', 'EUROCABLE', 'GOODS', 'PCE', 385000.00, 579000.00, 0, 0, 1, 11],
            ['ELEC-NET-005', 'Connecteur RJ45 Cat6 (sachet de 100)', 'ELEC-NET', 'EUROCABLE', 'CONSUMABLE', 'BOX', 32000.00, 59900.00, 0, 1, 0, 11],

            // Électroménager de cuisine
            ['HOME-KIT-001', 'Machine à café professionnelle 2 groupes', 'HOME-KIT', 'AQUA', 'GOODS', 'PCE', 1250000.00, 1890000.00, 0, 0, 1, 12],
            ['HOME-KIT-002', 'Four à convection 10 niveaux', 'HOME-KIT', 'AQUA', 'GOODS', 'PCE', 2100000.00, 3150000.00, 0, 0, 1, 12],
            ['HOME-KIT-003', 'Lave-vaisselle professionnel 500 couverts/h', 'HOME-KIT', 'AQUA', 'GOODS', 'PCE', 1780000.00, 2690000.00, 0, 0, 1, 12],
            ['HOME-KIT-004', 'Réfrigérateur 2 portes 1400 L', 'HOME-KIT', 'AQUA', 'GOODS', 'PCE', 1590000.00, 2390000.00, 0, 0, 1, 14],
            ['HOME-KIT-005', 'Micro-ondes professionnel 1800 W', 'HOME-KIT', 'AQUA', 'GOODS', 'PCE', 420000.00, 649000.00, 0, 0, 1, 14],

            // Entretien & propreté
            ['HOME-CLEAN-001', 'Aspirateur eau et poussière 30 L', 'HOME-CLEAN', 'AQUA', 'GOODS', 'PCE', 285000.00, 439000.00, 0, 0, 1, 12],
            ['HOME-CLEAN-002', 'Nettoyeur vapeur professionnel', 'HOME-CLEAN', 'AQUA', 'GOODS', 'PCE', 340000.00, 519000.00, 0, 0, 1, 12],
            ['CONSO-MAINT-001', 'Détergent multi-surfaces concentré 5 L', 'CONSO-MAINT', 'CLEANLAB', 'CONSUMABLE', 'L', 5500.00, 10900.00, 1, 1, 0, 8],
            ['CONSO-MAINT-002', 'Désinfectant surfaces alimentaires 5 L', 'CONSO-MAINT', 'CLEANLAB', 'CONSUMABLE', 'L', 7200.00, 13500.00, 1, 1, 0, 8],
            ['CONSO-MAINT-003', 'Savon liquide professionnel 5 L', 'CONSO-MAINT', 'CLEANLAB', 'CONSUMABLE', 'L', 4800.00, 9500.00, 1, 1, 0, 8],

            // Mobilier & rangement
            ['HOME-FUR-001', 'Bureau ajustable en hauteur 160 cm', 'HOME-FUR', 'NORDIK', 'GOODS', 'PCE', 420000.00, 689000.00, 0, 0, 0, 21],
            ['HOME-FUR-002', 'Chaise ergonomique lombaire', 'HOME-FUR', 'NORDIK', 'GOODS', 'PCE', 195000.00, 329000.00, 0, 0, 0, 21],
            ['HOME-FUR-003', 'Caisson mobile 3 tiroirs', 'HOME-FUR', 'NORDIK', 'GOODS', 'PCE', 115000.00, 199000.00, 0, 0, 0, 21],
            ['HOME-FUR-004', 'Étagère métallique 5 niveaux', 'HOME-FUR', 'NORDIK', 'GOODS', 'PCE', 88000.00, 149000.00, 0, 0, 0, 21],
            ['HOME-FUR-005', 'Vestiaire métallique 2 portes', 'HOME-FUR', 'NORDIK', 'GOODS', 'PCE', 245000.00, 399000.00, 0, 0, 1, 21],

            // Outillage professionnel
            ['INDUS-TOOL-001', 'Perceuse à percussion sans fil 18 V', 'INDUS-TOOL', 'POWERX', 'GOODS', 'PCE', 148000.00, 239000.00, 0, 0, 1, 14],
            ['INDUS-TOOL-002', 'Meuleuse d\'angle 125 mm', 'INDUS-TOOL', 'POWERX', 'GOODS', 'PCE', 89000.00, 149000.00, 0, 0, 1, 14],
            ['INDUS-TOOL-003', 'Coffret d\'outils 1/2" 94 pièces', 'INDUS-TOOL', 'ROBUST', 'GOODS', 'PCE', 178000.00, 289000.00, 0, 0, 0, 18],
            ['INDUS-TOOL-004', 'Chariot de service 3 plateaux', 'INDUS-TOOL', 'ROBUST', 'GOODS', 'PCE', 132000.00, 219000.00, 0, 0, 0, 18],
            ['INDUS-TOOL-005', 'Échelle télescopique aluminium 4,4 m', 'INDUS-TOOL', 'ROBUST', 'GOODS', 'PCE', 165000.00, 279000.00, 0, 0, 1, 18],
            ['INDUS-TOOL-006', 'Compresseur d\'air 100 L 3 CV', 'INDUS-TOOL', 'POWERX', 'GOODS', 'PCE', 465000.00, 719000.00, 0, 0, 1, 18],

            // Sécurité & protection
            ['INDUS-SAFE-001', 'Casque de chantier ventilé', 'INDUS-SAFE', 'SAFEGU', 'GOODS', 'PCE', 12500.00, 24900.00, 0, 0, 0, 5],
            ['INDUS-SAFE-002', 'Lunettes de protection anti-buée', 'INDUS-SAFE', 'SAFEGU', 'GOODS', 'PCE', 8900.00, 18500.00, 0, 0, 0, 5],
            ['INDUS-SAFE-003', 'Gants de manutention nitrile (paire)', 'INDUS-SAFE', 'SAFEGU', 'CONSUMABLE', 'PCE', 4200.00, 9900.00, 0, 0, 0, 5],
            ['INDUS-SAFE-004', 'Chaussures de sécurité S3', 'INDUS-SAFE', 'SAFEGU', 'GOODS', 'PCE', 58000.00, 99000.00, 0, 0, 0, 5],
            ['INDUS-SAFE-005', 'Gilet haute visibilité classe 2', 'INDUS-SAFE', 'SAFEGU', 'GOODS', 'PCE', 9800.00, 19900.00, 0, 0, 0, 5],
            ['INDUS-SAFE-006', 'Harnais antichute complet', 'INDUS-SAFE', 'SAFEGU', 'GOODS', 'PCE', 148000.00, 245000.00, 0, 0, 1, 8],

            // Composants électriques
            ['INDUS-ELEC-001', 'Disjoncteur différentiel 30 mA 20 A', 'INDUS-ELEC', 'EUROCABLE', 'GOODS', 'PCE', 28000.00, 52000.00, 0, 0, 0, 11],
            ['INDUS-ELEC-002', 'Coffret électrique étanche IP65 24 modules', 'INDUS-ELEC', 'EUROCABLE', 'GOODS', 'PCE', 68000.00, 119000.00, 0, 0, 0, 11],
            ['INDUS-ELEC-003', 'Rallonge électrique 25 m IP44', 'INDUS-ELEC', 'EUROCABLE', 'GOODS', 'PCE', 42000.00, 79000.00, 0, 0, 0, 11],
            ['INDUS-ELEC-004', 'Projecteur LED 150 W IP66', 'INDUS-ELEC', 'EUROCABLE', 'GOODS', 'PCE', 85000.00, 149000.00, 0, 0, 0, 11],

            // Emballages & palettes
            ['CONSO-PACK-001', 'Carton double cannelure 600x400x400', 'CONSO-PACK', 'PACKPRO', 'PACKAGING', 'BOX', 2400.00, 4900.00, 0, 0, 0, 9],
            ['CONSO-PACK-002', 'Palette Europe bois 1200x800', 'CONSO-PACK', 'PACKPRO', 'PACKAGING', 'PLT', 14500.00, 27000.00, 0, 0, 0, 9],
            ['CONSO-PACK-003', 'Film étirable 500 mm 23 µm', 'CONSO-PACK', 'PACKPRO', 'CONSUMABLE', 'PCE', 6800.00, 14500.00, 0, 1, 0, 9],
            ['CONSO-PACK-004', 'Ruban adhésif PP 48 mm (lot de 6)', 'CONSO-PACK', 'PACKPRO', 'CONSUMABLE', 'BOX', 7200.00, 15900.00, 0, 1, 0, 9],
            ['CONSO-PACK-005', 'Étiquette logistique adhésive (rouleau 500)', 'CONSO-PACK', 'PACKPRO', 'CONSUMABLE', 'PCE', 9800.00, 19900.00, 0, 1, 0, 9],

            // Épicerie sèche
            ['FOOD-DRY-001', 'Riz local parfumé 10 kg', 'FOOD-DRY', 'NUTFARM', 'GOODS', 'KG', 8500.00, 12900.00, 1, 1, 0, 16],
            ['FOOD-DRY-002', 'Farine de blé T55 25 kg', 'FOOD-DRY', 'NUTFARM', 'GOODS', 'KG', 14500.00, 22000.00, 1, 1, 0, 16],
            ['FOOD-DRY-003', 'Huile de palme rouge 5 L', 'FOOD-DRY', 'NUTFARM', 'GOODS', 'L', 6500.00, 11500.00, 1, 1, 0, 16],
            ['FOOD-DRY-004', 'Sucre roux local 25 kg', 'FOOD-DRY', 'NUTFARM', 'GOODS', 'KG', 16000.00, 24000.00, 1, 1, 0, 16],
            ['FOOD-DRY-005', 'Café ivoirien en grains 1 kg (lot de 6)', 'FOOD-DRY', 'NUTFARM', 'GOODS', 'BOX', 30000.00, 54000.00, 1, 1, 0, 16],

            // Produits frais
            ['FOOD-FRESH-001', 'Attiéké frais (kg)', 'FOOD-FRESH', 'MEDITERRA', 'GOODS', 'KG', 900.00, 1800.00, 1, 1, 0, 4],
            ['FOOD-FRESH-002', 'Banane plantain mûre (kg)', 'FOOD-FRESH', 'MEDITERRA', 'GOODS', 'KG', 600.00, 1200.00, 1, 1, 0, 4],
            ['FOOD-FRESH-003', 'Poisson fumé (kg)', 'FOOD-FRESH', 'MEDITERRA', 'GOODS', 'KG', 4500.00, 8500.00, 1, 1, 0, 4],
            ['FOOD-FRESH-004', 'Ignames fraîches (kg)', 'FOOD-FRESH', 'MEDITERRA', 'GOODS', 'KG', 500.00, 1100.00, 1, 1, 0, 4],
            ['FOOD-FRESH-005', 'Gari de manioc (kg)', 'FOOD-FRESH', 'MEDITERRA', 'GOODS', 'KG', 800.00, 1600.00, 1, 1, 0, 4],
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

            // Politique de stock dérivée de la valeur (seuils exprimés en FCFA) et de la criticité
            $valueTier    = $cost > 300000 ? 'high' : ($cost > 30000 ? 'mid' : 'low');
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
                'tax_rate'          => $perishable ? 9.0 : 18.0,
                'currency'          => 'XOF',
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
                    'currency'       => 'XOF',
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
                        'currency'       => 'XOF',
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
                'value'       => random_int(5000000, 40000000),
                'currency'    => 'XOF',
                'status'      => 'ACTIVE',
                'terms'       => 'Conditions négociées : remise sur volume à partir de 5 000 000 FCFA de commande cumulée, '
                               . 'délai de paiement 30 jours fin de mois, pénalités de retard de 0,5 % par semaine entamée.',
            ]);
            $count++;
        }
        return $count;
    }

    // ==================================================================
    // UTILITAIRES
    // ==================================================================

    /** Numéro mobile ivoirien au format +225 07 XX XX XX XX, déterministe. */
    private static function phoneNumber(int $sequence): string
    {
        $num = str_pad((string) abs($sequence % 100000000), 8, '0', STR_PAD_LEFT);

        return '+225 07 ' . substr($num, 0, 2) . ' ' . substr($num, 2, 2) . ' ' . substr($num, 4, 2) . ' ' . substr($num, 6, 2);
    }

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
