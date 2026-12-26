<?php
declare(strict_types=1);

namespace App\Seeders;

use App\Core\Config;
use App\Core\Database;

/**
 * ReferenceSeeder — données de référence : sécurité, référentiels, paramètres.
 *
 * Idempotent : chaque insertion vérifie l'existence préalable.
 * Le mot de passe provisoire n'est jamais publié dans la documentation : il est
 * affiché par cli/install.php et doit être changé à la première connexion.
 */
final class ReferenceSeeder
{
    public const DEFAULT_PASSWORD = 'Stockmind2026!';

    public static function run(): array
    {
        $stats = [];
        $stats['permissions'] = self::permissions();
        $stats['roles']       = self::roles();
        $stats['role_links']  = self::rolePermissions();
        $stats['users']       = self::users();
        $stats['units']       = self::units();
        $stats['categories']  = self::categories();
        $stats['brands']      = self::brands();
        $stats['settings']    = self::settings();
        $stats['documents']   = self::documents();

        return $stats;
    }

    // ==================================================================
    // PERMISSIONS
    // ==================================================================

    public static function permissionMap(): array
    {
        return [
            'dashboard' => ['view', 'customize'],
            'products'  => ['view', 'create', 'update', 'delete', 'export', 'import'],
            'categories' => ['view', 'create', 'update', 'delete'],
            'brands'    => ['view', 'create', 'update', 'delete'],
            'units'     => ['view', 'create', 'update', 'delete'],
            'suppliers' => ['view', 'create', 'update', 'delete', 'score', 'export'],
            'customers' => ['view', 'create', 'update', 'delete', 'export'],
            'warehouses' => ['view', 'create', 'update', 'delete'],
            'locations' => ['view', 'create', 'update', 'delete', 'bulk'],
            'stock'     => ['view', 'adjust', 'transfer', 'reserve', 'release', 'block', 'unblock', 'export'],
            'movements' => ['view', 'export'],
            'inventory' => ['view', 'create', 'count', 'validate', 'cancel'],
            'purchases' => ['view', 'create', 'update', 'approve', 'receive', 'control', 'cancel', 'export'],
            'sales'     => ['view', 'create', 'update', 'reserve', 'pick', 'ship', 'deliver', 'cancel', 'export'],
            'returns'   => ['view', 'create', 'inspect', 'process', 'cancel'],
            'wms'       => ['view', 'assign', 'putaway', 'pick', 'pack', 'ship', 'replenish', 'crossdock'],
            'alerts'    => ['view', 'acknowledge', 'resolve', 'dismiss', 'scan', 'configure'],
            'analytics' => ['view', 'run', 'export'],
            'ai'        => ['copilot', 'forecast_view', 'forecast_run', 'anomaly_view', 'anomaly_investigate',
                            'recommendation_view', 'recommendation_manage', 'decision_view', 'decision_approve',
                            'decision_reject', 'simulation_run', 'configure'],
            'audit'     => ['view', 'export'],
            'users'     => ['view', 'create', 'update', 'delete', 'manage_roles', 'reset_password'],
            'roles'     => ['view', 'create', 'update', 'delete'],
            'settings'  => ['view', 'update'],
            'events'    => ['view', 'replay'],
            'documents' => ['view', 'create', 'update', 'delete'],
            'reports'   => ['view', 'export', 'generate'],
        ];
    }

    private static function permissions(): int
    {
        $count = 0;
        $descriptions = [
            'view' => 'Consulter', 'create' => 'Créer', 'update' => 'Modifier', 'delete' => 'Supprimer',
            'export' => 'Exporter', 'import' => 'Importer', 'approve' => 'Approuver',
            'adjust' => 'Ajuster', 'transfer' => 'Transférer', 'reserve' => 'Réserver',
            'release' => 'Libérer', 'block' => 'Bloquer', 'unblock' => 'Débloquer',
            'count' => 'Compter', 'validate' => 'Valider', 'cancel' => 'Annuler',
            'receive' => 'Réceptionner', 'control' => 'Contrôler', 'pick' => 'Préparer',
            'pack' => 'Coliser', 'ship' => 'Expédier', 'deliver' => 'Livrer',
            'putaway' => 'Ranger', 'replenish' => 'Réapprovisionner', 'crossdock' => 'Cross-docking',
            'assign' => 'Assigner', 'scan' => 'Lancer une analyse', 'acknowledge' => 'Acquitter',
            'resolve' => 'Résoudre', 'dismiss' => 'Ignorer', 'configure' => 'Configurer',
            'copilot' => 'Utiliser le copilote IA', 'forecast_view' => 'Consulter les prévisions',
            'forecast_run' => 'Lancer une prévision', 'anomaly_view' => 'Consulter les anomalies',
            'anomaly_investigate' => 'Investiguer une anomalie',
            'recommendation_view' => 'Consulter les recommandations',
            'recommendation_manage' => 'Gérer les recommandations',
            'decision_view' => 'Consulter les décisions', 'decision_approve' => 'Approuver une décision IA',
            'decision_reject' => 'Rejeter une décision IA', 'simulation_run' => 'Lancer une simulation',
            'run' => 'Exécuter', 'inspect' => 'Contrôler un retour', 'process' => 'Traiter',
            'manage_roles' => 'Gérer les rôles', 'reset_password' => 'Réinitialiser un mot de passe',
            'bulk' => 'Créer en masse', 'replay' => 'Rejouer', 'generate' => 'Générer',
            'score' => 'Calculer le score', 'customize' => 'Personnaliser',
        ];

        foreach (self::permissionMap() as $module => $actions) {
            foreach ($actions as $action) {
                $code = "{$module}.{$action}";
                $exists = (int) Database::scalar('SELECT COUNT(*) FROM permissions WHERE code = :c', [':c' => $code]);
                if ($exists > 0) {
                    continue;
                }
                Database::insert('permissions', [
                    'code'        => $code,
                    'module'      => $module,
                    'action'      => $action,
                    'description' => ($descriptions[$action] ?? ucfirst($action)) . ' — ' . $module,
                ]);
                $count++;
            }
        }
        return $count;
    }

    // ==================================================================
    // RÔLES
    // ==================================================================

    public static function roleDefinitions(): array
    {
        return [
            'ADMIN' => [
                'name' => 'Administrateur',
                'description' => 'Accès complet à la plateforme, gestion des utilisateurs, rôles et paramètres.',
                'level' => 100,
                'permissions' => ['*'],
            ],
            'DIRECTION' => [
                'name' => 'Direction',
                'description' => 'Vision stratégique : KPI, performances, risques, coûts, validations majeures.',
                'level' => 90,
                'permissions' => [
                    'dashboard.view', 'analytics.view', 'analytics.run', 'analytics.export',
                    'reports.view', 'reports.export', 'reports.generate',
                    'products.view', 'suppliers.view', 'customers.view', 'warehouses.view',
                    'stock.view', 'movements.view', 'inventory.view', 'purchases.view', 'sales.view',
                    'returns.view', 'alerts.view', 'wms.view',
                    'ai.copilot', 'ai.forecast_view', 'ai.anomaly_view', 'ai.recommendation_view',
                    'ai.decision_view', 'ai.decision_approve', 'ai.decision_reject', 'ai.simulation_run',
                    'audit.view', 'purchases.approve', 'events.view', 'documents.view',
                ],
            ],
            'STOCK_MANAGER' => [
                'name' => 'Responsable stock',
                'description' => 'Pilotage des stocks, mouvements, inventaires, ajustements et alertes.',
                'level' => 70,
                'permissions' => [
                    'dashboard.view', 'products.view', 'products.update', 'categories.view', 'brands.view',
                    'units.view', 'warehouses.view', 'locations.view', 'locations.create', 'locations.update',
                    'stock.view', 'stock.adjust', 'stock.transfer', 'stock.reserve', 'stock.release',
                    'stock.block', 'stock.unblock', 'stock.export',
                    'movements.view', 'movements.export',
                    'inventory.view', 'inventory.create', 'inventory.count', 'inventory.validate', 'inventory.cancel',
                    'alerts.view', 'alerts.acknowledge', 'alerts.resolve', 'alerts.scan',
                    'wms.view', 'wms.assign', 'wms.putaway', 'wms.pick', 'wms.replenish',
                    'analytics.view', 'analytics.run', 'reports.view', 'reports.export',
                    'ai.copilot', 'ai.forecast_view', 'ai.forecast_run', 'ai.anomaly_view',
                    'ai.recommendation_view', 'ai.recommendation_manage', 'ai.simulation_run',
                    'suppliers.view', 'purchases.view', 'sales.view', 'returns.view', 'documents.view',
                ],
            ],
            'WAREHOUSE_OPERATOR' => [
                'name' => 'Magasinier',
                'description' => 'Opérations physiques : réception, rangement, picking, colisage, expédition.',
                'level' => 40,
                'permissions' => [
                    'dashboard.view', 'products.view', 'warehouses.view', 'locations.view',
                    'stock.view', 'movements.view', 'inventory.view', 'inventory.count',
                    'wms.view', 'wms.putaway', 'wms.pick', 'wms.pack', 'wms.ship', 'wms.replenish', 'wms.crossdock',
                    'purchases.view', 'purchases.receive', 'sales.view', 'sales.pick', 'returns.view',
                    'returns.inspect', 'alerts.view', 'documents.view',
                ],
            ],
            'PURCHASING' => [
                'name' => 'Responsable achats',
                'description' => 'Demandes d\'achat, commandes fournisseurs, réceptions et performance fournisseur.',
                'level' => 70,
                'permissions' => [
                    'dashboard.view', 'products.view', 'products.create', 'products.update',
                    'categories.view', 'brands.view', 'units.view',
                    'suppliers.view', 'suppliers.create', 'suppliers.update', 'suppliers.score', 'suppliers.export',
                    'purchases.view', 'purchases.create', 'purchases.update', 'purchases.approve',
                    'purchases.receive', 'purchases.control', 'purchases.cancel', 'purchases.export',
                    'warehouses.view', 'locations.view', 'stock.view', 'movements.view',
                    'alerts.view', 'alerts.acknowledge', 'analytics.view', 'reports.view', 'reports.export',
                    'ai.copilot', 'ai.forecast_view', 'ai.forecast_run', 'ai.recommendation_view',
                    'ai.recommendation_manage', 'ai.simulation_run', 'documents.view',
                ],
            ],
            'SALES' => [
                'name' => 'Responsable commercial',
                'description' => 'Commandes clients, disponibilités, réservations, livraisons et retours.',
                'level' => 70,
                'permissions' => [
                    'dashboard.view', 'products.view', 'customers.view', 'customers.create', 'customers.update',
                    'customers.export', 'warehouses.view', 'locations.view',
                    'stock.view', 'stock.reserve', 'stock.release', 'movements.view',
                    'sales.view', 'sales.create', 'sales.update', 'sales.reserve', 'sales.ship',
                    'sales.deliver', 'sales.cancel', 'sales.export',
                    'returns.view', 'returns.create', 'returns.inspect', 'returns.process', 'returns.cancel',
                    'alerts.view', 'analytics.view', 'reports.view', 'reports.export',
                    'ai.copilot', 'ai.forecast_view', 'ai.recommendation_view', 'documents.view',
                ],
            ],
            'ANALYST' => [
                'name' => 'Analyste / Data Analyst',
                'description' => 'Analyse des données, KPI, tendances, rapports et exploitation de l\'historique.',
                'level' => 60,
                'permissions' => [
                    'dashboard.view', 'dashboard.customize',
                    'products.view', 'categories.view', 'brands.view', 'suppliers.view', 'customers.view',
                    'warehouses.view', 'locations.view', 'stock.view', 'movements.view', 'movements.export',
                    'inventory.view', 'purchases.view', 'sales.view', 'returns.view', 'wms.view',
                    'analytics.view', 'analytics.run', 'analytics.export',
                    'reports.view', 'reports.export', 'reports.generate',
                    'alerts.view', 'audit.view', 'audit.export', 'events.view',
                    'ai.copilot', 'ai.forecast_view', 'ai.forecast_run', 'ai.anomaly_view',
                    'ai.anomaly_investigate', 'ai.recommendation_view', 'ai.decision_view',
                    'ai.simulation_run', 'documents.view', 'documents.create',
                ],
            ],
        ];
    }

    private static function roles(): int
    {
        $count = 0;
        foreach (self::roleDefinitions() as $code => $definition) {
            $exists = (int) Database::scalar('SELECT COUNT(*) FROM roles WHERE code = :c', [':c' => $code]);
            if ($exists > 0) {
                continue;
            }
            Database::insert('roles', [
                'code'        => $code,
                'name'        => $definition['name'],
                'description' => $definition['description'],
                'scope'       => 'GLOBAL',
                'is_system'   => 1,
                'level'       => $definition['level'],
            ]);
            $count++;
        }
        return $count;
    }

    private static function rolePermissions(): int
    {
        $allPermissions = array_map(
            static fn (array $row): string => (string) $row['code'],
            Database::select('SELECT code FROM permissions')
        );

        $count = 0;
        foreach (self::roleDefinitions() as $code => $definition) {
            $roleId = (int) Database::scalar('SELECT id FROM roles WHERE code = :c', [':c' => $code]);
            if ($roleId === 0) {
                continue;
            }

            $granted = in_array('*', $definition['permissions'], true)
                ? $allPermissions
                : $definition['permissions'];

            $current = array_map(
                static fn (array $row): string => (string) $row['code'],
                Database::select(
                    'SELECT p.code FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = :id',
                    [':id' => $roleId]
                )
            );

            $toAdd = array_diff($granted, $current);
            if ($toAdd === []) {
                continue;
            }

            $placeholders = implode(',', array_fill(0, count($toAdd), '?'));
            $rows = Database::select(
                "SELECT id FROM permissions WHERE code IN ({$placeholders})",
                array_values($toAdd)
            );

            foreach ($rows as $row) {
                Database::insert('role_permissions', [
                    'role_id'       => $roleId,
                    'permission_id' => (int) $row['id'],
                ]);
                $count++;
            }
        }
        return $count;
    }

    // ==================================================================
    // UTILISATEURS
    // ==================================================================

    public static function userDefinitions(): array
    {
        return [
            ['admin', 'admin@stockmind.local', 'Kouassi', 'Yao', 'ADMIN', 'Administrateur plateforme', 'Systèmes', '#4f46e5'],
            ['direction', 'direction@stockmind.local', 'Aminata', 'Koné', 'DIRECTION', 'Directrice générale', 'Direction', '#0f766e'],
            ['stock', 'stock@stockmind.local', 'Koffi', 'N\'Guessan', 'STOCK_MANAGER', 'Responsable stock', 'Logistique', '#b45309'],
            ['magasinier', 'magasinier@stockmind.local', 'Moussa', 'Traoré', 'WAREHOUSE_OPERATOR', 'Magasinier', 'Entrepôt', '#0369a1'],
            ['achats', 'achats@stockmind.local', 'Aya', 'Kouamé', 'PURCHASING', 'Responsable achats', 'Achats', '#7c3aed'],
            ['commercial', 'commercial@stockmind.local', 'Serge', 'Ouattara', 'SALES', 'Responsable commercial', 'Ventes', '#be123c'],
            ['analyste', 'analyste@stockmind.local', 'Fatoumata', 'Diabaté', 'ANALYST', 'Data analyst', 'Direction', '#15803d'],
        ];
    }

    private static function users(): int
    {
        $count = 0;
        $hash  = password_hash(self::DEFAULT_PASSWORD, PASSWORD_DEFAULT);
        // Le mot de passe livré dans la documentation ne doit pas rester en
        // service : les comptes de démonstration sont créés avec l'indicateur
        // de renouvellement obligatoire, que le routeur applique dès la
        // première connexion (cf. SECURITY_FORCE_PASSWORD_CHANGE).
        $forceChange = Config::bool('SECURITY_FORCE_PASSWORD_CHANGE', true) ? 1 : 0;

        foreach (self::userDefinitions() as [$username, $email, $firstName, $lastName, $role, $jobTitle, $department, $color]) {
            $exists = (int) Database::scalar('SELECT COUNT(*) FROM users WHERE username = :u', [':u' => $username]);
            if ($exists > 0) {
                continue;
            }

            $userId = Database::insert('users', [
                'uuid'          => uuid(),
                'username'      => $username,
                'email'         => $email,
                'password_hash' => $hash,
                'first_name'    => $firstName,
                'last_name'     => $lastName,
                'job_title'     => $jobTitle,
                'department'    => $department,
                'avatar_color'  => $color,
                'locale'        => 'fr',
                'is_active'     => 1,
                'must_change_pwd' => $forceChange,
            ]);

            $roleId = (int) Database::scalar('SELECT id FROM roles WHERE code = :c', [':c' => $role]);
            if ($roleId > 0) {
                Database::insert('user_roles', [
                    'user_id'    => $userId,
                    'role_id'    => $roleId,
                    'granted_at' => now(),
                ]);
            }
            $count++;
        }
        return $count;
    }

    // ==================================================================
    // UNITÉS DE MESURE
    // ==================================================================

    private static function units(): int
    {
        $units = [
            ['PCE', 'Pièce', 'pce', 'QUANTITY', 1, 0],
            ['BOX', 'Carton', 'ctn', 'QUANTITY', 0, 0],
            ['PLT', 'Palette', 'plt', 'QUANTITY', 0, 0],
            ['KG', 'Kilogramme', 'kg', 'WEIGHT', 1, 3],
            ['G', 'Gramme', 'g', 'WEIGHT', 0, 0],
            ['T', 'Tonne', 't', 'WEIGHT', 0, 3],
            ['L', 'Litre', 'L', 'VOLUME', 1, 3],
            ['ML', 'Millilitre', 'mL', 'VOLUME', 0, 0],
            ['M', 'Mètre', 'm', 'LENGTH', 1, 2],
            ['M2', 'Mètre carré', 'm²', 'SURFACE', 1, 2],
            ['M3', 'Mètre cube', 'm³', 'VOLUME', 0, 4],
            ['H', 'Heure', 'h', 'TIME', 1, 2],
            ['J', 'Jour', 'j', 'TIME', 0, 0],
            ['LOT', 'Lot', 'lot', 'QUANTITY', 0, 0],
        ];

        $count = 0;
        foreach ($units as [$code, $name, $symbol, $category, $isBase, $decimals]) {
            $exists = (int) Database::scalar('SELECT COUNT(*) FROM units WHERE code = :c', [':c' => $code]);
            if ($exists > 0) {
                continue;
            }
            Database::insert('units', [
                'code' => $code, 'name' => $name, 'symbol' => $symbol,
                'category' => $category, 'is_base' => $isBase,
                'decimal_places' => $decimals, 'is_active' => 1,
            ]);
            $count++;
        }

        // Conversions standard carton/palette
        $conversions = [['BOX', 'PCE', 12], ['PLT', 'BOX', 48], ['T', 'KG', 1000], ['KG', 'G', 1000], ['L', 'ML', 1000]];
        foreach ($conversions as [$from, $to, $factor]) {
            $fromId = (int) Database::scalar('SELECT id FROM units WHERE code = :c', [':c' => $from]);
            $toId   = (int) Database::scalar('SELECT id FROM units WHERE code = :c', [':c' => $to]);
            if ($fromId === 0 || $toId === 0) {
                continue;
            }
            $exists = (int) Database::scalar(
                'SELECT COUNT(*) FROM unit_conversions WHERE from_unit_id = :f AND to_unit_id = :t AND product_id IS NULL',
                [':f' => $fromId, ':t' => $toId]
            );
            if ($exists === 0) {
                Database::insert('unit_conversions', ['from_unit_id' => $fromId, 'to_unit_id' => $toId, 'factor' => $factor]);
            }
        }

        return $count;
    }

    // ==================================================================
    // CATÉGORIES & MARQUES
    // ==================================================================

    private static function categories(): int
    {
        $tree = [
            'ELEC'  => ['name' => 'Électronique', 'children' => [
                'ELEC-INFO' => 'Informatique & périphériques',
                'ELEC-MOB'  => 'Mobilité & téléphonie',
                'ELEC-AUD'  => 'Audio & vidéo',
                'ELEC-NET'  => 'Réseau & connectique',
            ]],
            'HOME'  => ['name' => 'Maison & électroménager', 'children' => [
                'HOME-KIT'  => 'Électroménager de cuisine',
                'HOME-CLEAN' => 'Entretien & propreté',
                'HOME-FUR'  => 'Mobilier & rangement',
            ]],
            'INDUS' => ['name' => 'Équipement industriel', 'children' => [
                'INDUS-TOOL' => 'Outillage professionnel',
                'INDUS-SAFE' => 'Sécurité & protection',
                'INDUS-ELEC' => 'Composants électriques',
            ]],
            'CONSO' => ['name' => 'Consommables & emballages', 'children' => [
                'CONSO-PACK' => 'Emballages & palettes',
                'CONSO-MAINT' => 'Produits d\'entretien',
            ]],
            'FOOD'  => ['name' => 'Produits alimentaires', 'children' => [
                'FOOD-DRY'  => 'Épicerie sèche',
                'FOOD-FRESH' => 'Produits frais',
            ]],
        ];

        $count = 0;
        foreach ($tree as $parentCode => $parent) {
            $parentId = (int) Database::scalar('SELECT id FROM categories WHERE code = :c', [':c' => $parentCode]);
            if ($parentId === 0) {
                $parentId = Database::insert('categories', [
                    'code' => $parentCode, 'name' => $parent['name'],
                    'description' => 'Catégorie ' . $parent['name'],
                    'path' => $parent['name'], 'is_active' => 1,
                ]);
                $count++;
            }

            foreach ($parent['children'] as $childCode => $childName) {
                $exists = (int) Database::scalar('SELECT COUNT(*) FROM categories WHERE code = :c', [':c' => $childCode]);
                if ($exists > 0) {
                    continue;
                }
                Database::insert('categories', [
                    'parent_id'   => $parentId,
                    'code'        => $childCode,
                    'name'        => $childName,
                    'description' => $childName,
                    'path'        => $parent['name'] . ' / ' . $childName,
                    'is_active'   => 1,
                ]);
                $count++;
            }
        }
        return $count;
    }

    private static function brands(): int
    {
        $brands = [
            ['TCHNO', 'IvoireTech', 'Côte d\'Ivoire', 'Électronique grand public'],
            ['POWERX', 'AfriTools', 'Côte d\'Ivoire', 'Outillage et équipements industriels'],
            ['AQUA', 'FroidIvoire', 'Côte d\'Ivoire', 'Électroménager et froid professionnel'],
            ['NORDIK', 'Mobilier Baoulé', 'Côte d\'Ivoire', 'Mobilier professionnel'],
            ['SAFEGU', 'Sécurité Plus CI', 'Côte d\'Ivoire', 'Équipements de protection individuelle'],
            ['PACKPRO', 'Emballage Ivoire', 'Côte d\'Ivoire', 'Solutions d\'emballage'],
            ['NUTFARM', 'Terroir CI', 'Côte d\'Ivoire', 'Produits alimentaires locaux'],
            ['ROBUST', 'Outils Robustes CI', 'Côte d\'Ivoire', 'Outillage lourd'],
            ['OMNITECH', 'Abidjan Composants', 'Côte d\'Ivoire', 'Composants électroniques'],
            ['CLEANLAB', 'Propreté Ivoire', 'Côte d\'Ivoire', 'Produits d\'entretien professionnels'],
            ['EUROCABLE', 'Câble Ivoire', 'Côte d\'Ivoire', 'Câblage réseau et composants électriques'],
            ['MEDITERRA', 'Frais du Littoral', 'Côte d\'Ivoire', 'Produits frais et réfrigérés'],
        ];

        $count = 0;
        foreach ($brands as [$code, $name, $country, $description]) {
            $exists = (int) Database::scalar('SELECT COUNT(*) FROM brands WHERE code = :c', [':c' => $code]);
            if ($exists > 0) {
                continue;
            }
            Database::insert('brands', [
                'code' => $code, 'name' => $name, 'country' => $country,
                'description' => $description, 'is_active' => 1,
            ]);
            $count++;
        }
        return $count;
    }

    // ==================================================================
    // PARAMÈTRES SYSTÈME
    // ==================================================================

    private static function settings(): int
    {
        $settings = [
            ['company_name', 'Ivoire Distribution', 'STRING', 'general', 'Raison sociale', 'Nom affiché dans l\'interface'],
            ['company_currency', 'XOF', 'STRING', 'general', 'Devise', 'Devise par défaut de la plateforme'],
            ['company_timezone', 'Africa/Abidjan', 'STRING', 'general', 'Fuseau horaire', 'Fuseau de référence'],
            ['stock.valuation_method', 'AVERAGE', 'STRING', 'stock', 'Méthode de valorisation', 'AVERAGE, FIFO, LIFO ou STANDARD'],
            ['stock.low_stock_ratio', '1.0', 'DECIMAL', 'stock', 'Ratio de seuil bas', 'Multiplicateur appliqué au point de commande'],
            ['stock.overstock_days', '90', 'INTEGER', 'stock', 'Seuil de surstock (jours)', 'Couverture au-delà de laquelle le stock est jugé excédentaire'],
            ['stock.dead_stock_days', '90', 'INTEGER', 'stock', 'Seuil de stock dormant (jours)', 'Durée sans mouvement déclenchant une alerte'],
            ['stock.expiry_warning_days', '30', 'INTEGER', 'stock', 'Alerte expiration (jours)', 'Délai avant expiration déclenchant une alerte'],
            ['stock.allow_negative', 'false', 'BOOLEAN', 'stock', 'Autoriser le stock négatif', 'Déconseillé : garantit l\'intégrité des quantités'],
            ['abc.a_threshold', '80', 'DECIMAL', 'analytics', 'Seuil classe A (%)', 'Part cumulée de valeur définissant la classe A'],
            ['abc.b_threshold', '95', 'DECIMAL', 'analytics', 'Seuil classe B (%)', 'Part cumulée de valeur définissant la classe B'],
            ['xyz.x_threshold', '0.25', 'DECIMAL', 'analytics', 'Seuil classe X (CV)', 'Coefficient de variation maximal pour la classe X'],
            ['xyz.y_threshold', '0.5', 'DECIMAL', 'analytics', 'Seuil classe Y (CV)', 'Coefficient de variation maximal pour la classe Y'],
            ['abc.refresh_days', '7', 'INTEGER', 'analytics', 'Période de recalcul ABC/XYZ (jours)', 'Fréquence de reclassification'],
            ['forecast.default_horizon', '30', 'INTEGER', 'ai', 'Horizon de prévision (jours)', 'Horizon par défaut des prévisions de demande'],
            ['forecast.history_days', '365', 'INTEGER', 'ai', 'Profondeur historique (jours)', 'Volume d\'historique utilisé par les modèles'],
            ['forecast.min_observations', '14', 'INTEGER', 'ai', 'Observations minimales', 'Nombre minimal de points pour produire une prévision fiable'],
            ['ai.confidence_threshold', '60', 'DECIMAL', 'ai', 'Seuil de confiance IA (%)', 'En dessous, la recommandation est signalée comme incertaine'],
            ['ai.auto_execute_threshold', '85', 'DECIMAL', 'ai', 'Seuil d\'automatisation (%)', 'Au-dessus, une automatisation peut être envisagée (avec validation)'],
            ['ai.require_human_validation', 'true', 'BOOLEAN', 'ai', 'Validation humaine obligatoire', 'Conserve le contrôle humain sur les décisions à impact'],
            ['alert.dedup_window_hours', '24', 'INTEGER', 'alerts', 'Fenêtre d\'anti-doublon (heures)', 'Délai avant de re-signaler une alerte identique'],
            ['alert.max_per_scan', '500', 'INTEGER', 'alerts', 'Alertes maximales par analyse', 'Protection contre les tempêtes d\'alertes'],
            ['purchasing.approval_threshold', '3000000', 'DECIMAL', 'purchasing', 'Seuil d\'approbation (montant)', 'Au-dessus, une validation supplémentaire est requise'],
            ['wms.pick_strategy', 'FEFO', 'STRING', 'wms', 'Stratégie de prélèvement', 'FIFO, FEFO ou LIFO'],
            ['wms.auto_putaway', 'true', 'BOOLEAN', 'wms', 'Rangement automatique suggéré', 'Propose un emplacement à la réception'],
            ['wms.crossdock_enabled', 'true', 'BOOLEAN', 'wms', 'Cross-docking activé', 'Permet l\'expédition directe sans stockage'],
            ['sales.allow_backorder', 'true', 'BOOLEAN', 'sales', 'Backorders autorisés', 'Accepte les commandes au-delà du stock disponible'],
            ['sales.reservation_ttl_hours', '72', 'INTEGER', 'sales', 'Durée de validité d\'une réservation (heures)', 'Au-delà, la réservation peut être libérée'],
            ['returns.auto_restock', 'false', 'BOOLEAN', 'returns', 'Remise en stock automatique', 'Déconseillé : préférer un contrôle qualité'],
            ['audit.retention_days', '730', 'INTEGER', 'audit', 'Durée de conservation du journal (jours)', 'Conformité et analyse des incidents'],
        ];

        $count = 0;
        foreach ($settings as [$key, $value, $type, $category, $label, $description]) {
            $exists = (int) Database::scalar('SELECT COUNT(*) FROM settings WHERE setting_key = :k', [':k' => $key]);
            if ($exists > 0) {
                continue;
            }
            Database::insert('settings', [
                'setting_key' => $key, 'setting_value' => $value, 'value_type' => $type,
                'category' => $category, 'label' => $label, 'description' => $description,
                'is_editable' => 1,
            ]);
            $count++;
        }
        return $count;
    }

    // ==================================================================
    // DOCUMENTATION INTERNE (RAG du copilote)
    // ==================================================================

    private static function documents(): int
    {
        $documents = [
            [
                'title' => 'Procédure de réception des marchandises',
                'category' => 'PROCEDURE',
                'tags' => 'réception,contrôle,put-away,fournisseur,écart',
                'content' => "Toute réception débute par un contrôle documentaire : la commande fournisseur, le bon de livraison et le bon de transport doivent être concordants.\n\n"
                    . "1. Contrôle quantitatif : comptage des colis puis comptage unitaire par référence. Tout écart est saisi dans la fiche de réception (champ qty_received).\n"
                    . "2. Contrôle qualitatif : vérification de l'état des emballages, de la conformité des références et, pour les produits périssables, de la date limite d'utilisation optimale.\n"
                    . "3. Contrôle des températures pour les produits sous chaîne du froid : la valeur relevée est obligatoirement enregistrée.\n"
                    . "4. Décision qualité : ACCEPTED (conforme), ACCEPTED_WITH_RESERVE (réserves mineures), PARTIALLY_REJECTED ou REJECTED.\n"
                    . "5. Rangement (put-away) : le système propose un emplacement selon la règle de capacité, la famille produit et l'accessibilité. La suggestion reste modifiable par le magasinier.\n\n"
                    . "Tout écart de type SHORTAGE, OVERAGE, DAMAGED, WRONG_ITEM ou QUALITY déclenche automatiquement une alerte et alimente le score de fiabilité du fournisseur.",
            ],
            [
                'title' => 'Politique de gestion des stocks et seuils',
                'category' => 'POLITIQUE',
                'tags' => 'stock,seuil,point de commande,stock de sécurité,EOQ',
                'content' => "Chaque produit dispose de quatre paramètres de pilotage :\n\n"
                    . "- Stock minimum (min_stock) : niveau plancher déclenchant une alerte visuelle.\n"
                    . "- Point de commande (reorder_point) : seuil déclenchant une proposition de réapprovisionnement. Calculé comme la consommation moyenne journalière multipliée par le délai fournisseur, majoré du stock de sécurité.\n"
                    . "- Stock de sécurité (safety_stock) : couverture contre l'irrégularité de la demande et les retards fournisseur.\n"
                    . "- Stock maximum (max_stock) : plafond au-delà duquel un surstock est signalé.\n\n"
                    . "Politiques disponibles : MIN_MAX (commande jusqu'au maximum dès que le point de commande est franchi), FIXED_QTY (quantité fixe), EOQ (quantité économique de commande) et DYNAMIC_AI (quantité proposée par le moteur de recommandation).\n\n"
                    . "La valorisation par défaut est le coût moyen pondéré (AVERAGE). Les méthodes FIFO, LIFO et STANDARD sont également supportées.",
            ],
            [
                'title' => 'Règles de classification ABC / XYZ',
                'category' => 'PROCEDURE',
                'tags' => 'ABC,XYZ,classification,segmentation,stratégie',
                'content' => "La classification ABC s'appuie sur la contribution à la valeur du stock :\n"
                    . "- Classe A : environ 80 % de la valeur consommée, en général 10 à 20 % des références. Suivi rapproché, comptages fréquents, forte attention sur les ruptures.\n"
                    . "- Classe B : de 80 % à 95 % de la valeur cumulée. Suivi intermédiaire.\n"
                    . "- Classe C : le reste. Pilotage allégé, commandes groupées.\n\n"
                    . "La classification XYZ mesure la régularité de la demande via le coefficient de variation :\n"
                    . "- Classe X (CV < 0,25) : demande stable, prévision fiable, optimisation possible des niveaux de stock au plus juste.\n"
                    . "- Classe Y (0,25 ≤ CV < 0,5) : demande saisonnière ou variable, stock de sécurité renforcé.\n"
                    . "- Classe Z (CV ≥ 0,5) : demande très irrégulière, prévision peu fiable, privilégier la réactivité sur la prévision.\n\n"
                    . "Stratégies recommandées : AX = pilotage automatique avec stock tendu ; AZ = réactivité et stock de sécurité élevé ; CX = commandes groupées espacées ; CZ = commande à la demande.",
            ],
            [
                'title' => 'Procédure de traitement des retours clients',
                'category' => 'PROCEDURE',
                'tags' => 'retour,retour client,qualité,remise en stock,avoir',
                'content' => "Un retour client suit le cycle : DEMANDE > APPROBATION > RETOUR EN TRANSIT > RÉCEPTION > CONTRÔLE > TRAITEMENT > CLÔTURE.\n\n"
                    . "À réception, chaque ligne reçoit un état physique : NEW, OPENED, USED, DAMAGED, DEFECTIVE, EXPIRED ou UNKNOWN.\n"
                    . "La décision de traitement (resolution) est ensuite choisie :\n"
                    . "- RESTOCK : remise en stock dans un emplacement de vente, uniquement si l'état est NEW ou OPENED et que l'emballage est intact.\n"
                    . "- QUALITY_CONTROL : transfert vers la zone de quarantaine pour expertise.\n"
                    . "- BLOCKED : stock bloqué, non disponible à la vente, en attente d'arbitrage.\n"
                    . "- SCRAP : destruction avec enregistrement d'une perte valorisée.\n"
                    . "- REPLACEMENT ou REPAIR : réexpédition d'un produit neuf ou remise en état.\n"
                    . "- CREDIT_NOTE : émission d'un avoir au profit du client.\n\n"
                    . "Les retours récurrents par motif alimentent l'analyse qualité et, lorsque le motif est DEFECTIVE, la performance fournisseur.",
            ],
            [
                'title' => 'Procédure de détection et traitement des anomalies',
                'category' => 'PROCEDURE',
                'tags' => 'anomalie,détection,investigation,z-score,contrôle',
                'content' => "Le moteur d'analyse surveille en continu plusieurs familles de signaux :\n"
                    . "- Écarts de ventes : pic ou chute anormale par rapport à la tendance historique (méthode du z-score sur fenêtre glissante).\n"
                    . "- Mouvements inhabituels : volume d'ajustements manuels supérieur à la normale sur un entrepôt ou un opérateur.\n"
                    . "- Écarts d'inventaire : différence entre quantité théorique et quantité comptée dépassant le seuil de tolérance.\n"
                    . "- Dérives fournisseur : allongement progressif des délais de livraison.\n"
                    . "- Stock négatif : indicateur d'une erreur de saisie ou d'un mouvement non enregistré.\n\n"
                    . "Cycle de traitement : DÉTECTION > ANALYSE > ALERTE > INVESTIGATION > ACTION.\n"
                    . "Chaque anomalie peut être marquée CONFIRMED (problème réel), FALSE_POSITIVE (réglage à ajuster) ou RESOLVED après action corrective. Les faux positifs servent à recalibrer les seuils de détection.",
            ],
            [
                'title' => 'Politique d\'approbation des achats',
                'category' => 'POLITIQUE',
                'tags' => 'achat,approbation,validation,seuil,demande d\'achat',
                'content' => "Toute demande d'achat suit le circuit : BESOIN > DEMANDE > APPROBATION > COMMANDE FOURNISSEUR > RÉCEPTION > CONTRÔLE > MISE EN STOCK.\n\n"
                    . "Seuils de validation :\n"
                    . "- Moins de 3 000 000 FCFA : validation par le responsable du service demandeur.\n"
                    . "- De 3 000 000 à 15 000 000 FCFA : validation du responsable achats.\n"
                    . "- Au-delà de 15 000 000 FCFA : validation conjointe du responsable achats et de la direction.\n\n"
                    . "Une demande créée automatiquement par le moteur d'alerte (origine LOW_STOCK_ALERT) ou par l'IA (origine AI_RECOMMENDATION) suit exactement le même circuit d'approbation : aucune commande automatique n'est passée sans validation humaine explicite.\n\n"
                    . "Chaque approbation ou refus est journalisé avec son auteur, sa date et son motif.",
            ],
            [
                'title' => 'Règles FEFO, FIFO et gestion des lots',
                'category' => 'REGLES',
                'tags' => 'FEFO,FIFO,lot,expiration,traçabilité',
                'content' => "Trois règles d'allocation coexistent :\n"
                    . "- FIFO (First In, First Out) : le lot reçu le plus ancien sort en premier. Applicable aux produits non périssables.\n"
                    . "- FEFO (First Expired, First Out) : le lot dont la date d'expiration est la plus proche sort en premier. Obligatoire pour les produits périssables et sous chaîne du froid.\n"
                    . "- LIFO : le lot le plus récent sort en premier. Réservé aux produits en vrac sans suivi de péremption.\n\n"
                    . "La stratégie par défaut est configurée dans les paramètres (wms.pick_strategy) et reste surchargeable par catégorie de produit.\n\n"
                    . "Un lot dont la date d'expiration est dépassée est automatiquement basculé en statut EXPIRED, bloqué et exclu de l'allocation. Sa valeur est signalée comme perte potentielle.",
            ],
            [
                'title' => 'Gouvernance de l\'intelligence artificielle et validation humaine',
                'category' => 'POLITIQUE',
                'tags' => 'IA,intelligence artificielle,validation humaine,décision,éthique',
                'content' => "L'intelligence artificielle assiste la décision, elle ne la remplace pas.\n\n"
                    . "Principes :\n"
                    . "1. Traçabilité : chaque analyse, recommandation et décision générée est enregistrée avec son modèle, son horodatage et son niveau de confiance.\n"
                    . "2. Explicabilité : toute recommandation est accompagnée d'une justification compréhensible par un utilisateur métier.\n"
                    . "3. Validation humaine : les opérations à impact financier ou opérationnel significatif suivent systématiquement le cycle ANALYSE > RECOMMANDATION > EXPLICATION > VALIDATION HUMAINE > EXÉCUTION.\n"
                    . "4. Périmètre de données : le copilote ne répond qu'à partir des données auxquelles l'utilisateur est lui-même autorisé. Il ne contourne jamais le contrôle d'accès.\n"
                    . "5. Réversibilité : toute action exécutée à partir d'une recommandation IA reste annulable et est journalisée dans l'audit.\n"
                    . "6. Amélioration continue : les dataset constitués par l'usage (mouvements, ventes, décisions acceptées ou refusées) serviront à entraîner les futurs modèles spécialisés de la plateforme.",
            ],
        ];

        $count = 0;
        foreach ($documents as $document) {
            $exists = (int) Database::scalar('SELECT COUNT(*) FROM documents WHERE title = :t', [':t' => $document['title']]);
            if ($exists > 0) {
                continue;
            }
            Database::insert('documents', [
                'title'      => $document['title'],
                'category'   => $document['category'],
                'content'    => $document['content'],
                'tags'       => $document['tags'],
                'source'     => 'Documentation interne',
                'version'    => '1.0',
                'is_indexed' => 1,
                'indexed_at' => now(),
            ]);
            $count++;
        }
        return $count;
    }
}
