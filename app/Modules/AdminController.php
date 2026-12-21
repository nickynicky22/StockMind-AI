<?php
declare(strict_types=1);

namespace App\Modules;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Concerns\PaginatesSql;
use App\Core\Controller;
use App\Core\Database;
use App\Core\EventBus;
use App\Core\PasswordPolicy;
use App\Core\Rbac;
use App\Core\Request;
use App\Core\Response;

/**
 * AdminController — utilisateurs, rôles, permissions, paramètres et audit.
 *
 * L'ensemble de ces routes exige la permission `admin.access` (ou
 * `audit.view` pour la consultation du journal) ; le contrôle est appliqué
 * par le routeur, jamais par le contrôleur lui-même.
 */
final class AdminController extends Controller
{
    use PaginatesSql;

    /* ================================================================== *
     *  UTILISATEURS
     * ================================================================== */

    /** GET /api/admin/users */
    public function users(Request $request): Response
    {
        $where = ['u.deleted_at IS NULL'];
        $params = [];
        $this->addEqual($where, $params, 'u.is_active', $request->query('is_active'), 'active');
        $this->addEqual($where, $params, 'u.department', $request->query('department'), 'dept');
        $this->addSearch($where, $params, ['u.username', 'u.email', 'u.first_name', 'u.last_name'], is_string($request->query('search')) ? $request->query('search') : null);

        if (($role = $request->query('role')) !== null && $role !== '') {
            $where[] = 'EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = u.id AND r.code = :role)';
            $params[':role'] = $role;
        }

        return $this->paginateSql(
            'u.id, u.uuid, u.username, u.email, u.first_name, u.last_name, u.phone,
             u.job_title, u.department, u.avatar_color, u.is_active, u.must_change_pwd,
             u.last_login_at, u.last_login_ip, u.created_at,
             (SELECT GROUP_CONCAT(r.name ORDER BY r.level DESC SEPARATOR ", ")
                FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = u.id) AS roles,
             (SELECT GROUP_CONCAT(r.code ORDER BY r.level DESC SEPARATOR ",")
                FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = u.id) AS role_codes',
            'FROM users u WHERE ' . implode(' AND ', $where),
            $params,
            'u.last_name ASC, u.first_name ASC',
            $this->page($request),
            $this->perPage($request)
        );
    }

    /** GET /api/admin/users/{id} */
    public function userDetail(Request $request, string $id): Response
    {
        $user = Database::selectOne(
            'SELECT id, uuid, username, email, first_name, last_name, phone, job_title,
                    department, avatar_color, locale, is_active, must_change_pwd,
                    failed_attempts, locked_until, last_login_at, last_login_ip, created_at
             FROM users WHERE id = :id AND deleted_at IS NULL',
            [':id' => $id]
        );

        if ($user === null) {
            return Response::notFound('Utilisateur introuvable.');
        }

        $user['roles'] = Database::select(
            'SELECT r.id, r.code, r.name, r.level FROM roles r
             JOIN user_roles ur ON ur.role_id = r.id WHERE ur.user_id = :id ORDER BY r.level DESC',
            [':id' => $id]
        );

        $user['permissions'] = Database::select(
            'SELECT DISTINCT p.code FROM permissions p
             JOIN role_permissions rp ON rp.permission_id = p.id
             JOIN user_roles ur ON ur.role_id = rp.role_id
             WHERE ur.user_id = :id ORDER BY p.code ASC',
            [':id' => $id]
        );

        $user['dernieres_actions'] = Audit::history('user', (string) $id, 20);

        return Response::success($user);
    }

    /** POST /api/admin/users */
    public function createUser(Request $request): Response
    {
        [$ok, $data] = $this->validate($request, [
            'username'    => 'required|string|min:3|max:60|unique:users,username',
            'email'       => 'required|email|max:190|unique:users,email',
            'password'    => 'required|string|password_strength:username,email|max:200',
            'first_name'  => 'required|string|max:80',
            'last_name'   => 'required|string|max:80',
            'role_codes'  => 'required|array',
            'job_title'   => 'sometimes|string|max:120',
            'department'  => 'sometimes|string|max:120',
            'phone'       => 'sometimes|string|max:40',
        ], [
            'username' => 'identifiant', 'email' => 'adresse e-mail', 'password' => 'mot de passe',
            'first_name' => 'prénom', 'last_name' => 'nom', 'role_codes' => 'rôles',
        ]);
        if (!$ok) {
            return $data;
        }

        return Database::transaction(function () use ($data) {
            $userId = Database::insert('users', [
                'uuid'           => uuid(),
                'username'       => $data['username'],
                'email'          => $data['email'],
                'password_hash'  => password_hash((string) $data['password'], PASSWORD_DEFAULT),
                'first_name'     => $data['first_name'],
                'last_name'      => $data['last_name'],
                'phone'          => $data['phone'] ?? null,
                'job_title'      => $data['job_title'] ?? null,
                'department'     => $data['department'] ?? null,
                'avatar_color'   => $this->colorFor((string) $data['username']),
                'locale'         => 'fr_FR',
                'is_active'      => 1,
                'must_change_pwd' => 1,
            ]);

            Rbac::syncUserRoles($userId, array_values(array_filter((array) $data['role_codes'], 'is_string')), Auth::id());
            Rbac::flush();

            Audit::log('CREATE', 'user', (string) $userId, (string) $data['username'], 'ADMIN', 'INFO', null, [
                'roles' => $data['role_codes'],
            ]);
            EventBus::emit('USER_CREATED', ['username' => $data['username'], 'roles' => $data['role_codes']], 'user', $userId);

            return Response::created(['id' => $userId], 'Utilisateur créé avec succès.');
        });
    }

    /** PUT /api/admin/users/{id} */
    public function updateUser(Request $request, string $id): Response
    {
        $user = Database::selectOne('SELECT * FROM users WHERE id = :id AND deleted_at IS NULL', [':id' => $id]);
        if ($user === null) {
            return Response::notFound('Utilisateur introuvable.');
        }

        $data = array_intersect_key($request->all(), array_flip([
            'email', 'first_name', 'last_name', 'phone', 'job_title', 'department',
            'locale', 'is_active', 'must_change_pwd',
        ]));

        if (isset($data['email'])) {
            $taken = Database::scalar('SELECT COUNT(*) FROM users WHERE email = :e AND id <> :id', [':e' => $data['email'], ':id' => (int) $id]);
            if ((int) $taken > 0) {
                return Response::validation(['email' => ["Cette adresse e-mail est déjà utilisée."]]);
            }
        }

        if ($data === [] && !is_array($request->input('role_codes'))) {
            return Response::error('EMPTY_PAYLOAD', 'Aucun champ modifiable fourni.', 422);
        }

        return Database::transaction(function () use ($data, $id, $request, $user) {
            if ($data !== []) {
                foreach (['is_active', 'must_change_pwd'] as $flag) {
                    if (array_key_exists($flag, $data)) {
                        $data[$flag] = (int) (bool) $data[$flag];
                    }
                }
                Database::update('users', $data, 'id = :id', [':id' => (int) $id]);
            }

            if (is_array($request->input('role_codes'))) {
                Rbac::syncUserRoles((int) $id, array_values(array_filter($request->input('role_codes'), 'is_string')), Auth::id());
                Rbac::flush();
            }

            Audit::updated('user', (string) $id, (string) $user['username'], 'ADMIN', $user, $data);

            return Response::success(['id' => (int) $id], 'Utilisateur mis à jour.');
        });
    }

    /** POST /api/admin/users/{id}/reset-password */
    public function resetPassword(Request $request, string $id): Response
    {
        [$ok, $data] = $this->validate($request, [
            'password' => 'required|string|min:12|max:200',
        ], ['password' => 'nouveau mot de passe']);
        if (!$ok) {
            return $data;
        }

        $user = Database::selectOne('SELECT username, email FROM users WHERE id = :id', [':id' => $id]);
        if ($user === null) {
            return Response::notFound('Utilisateur introuvable.');
        }

        // Le mot de passe communiqué par l'administrateur doit lui aussi
        // respecter la politique : un mot de passe provisoire faible rendrait
        // le changement obligatoire à la première connexion inutile.
        $erreur = PasswordPolicy::check((string) $data['password'], [
            (string) $user['username'],
            (string) $user['email'],
            explode('@', (string) $user['email'])[0] ?? '',
        ], 'nouveau mot de passe');
        if ($erreur !== null) {
            return Response::validation(['password' => [$erreur]]);
        }

        Database::update('users', [
            'password_hash'    => password_hash((string) $data['password'], PASSWORD_DEFAULT),
            'must_change_pwd'  => 1,
            'failed_attempts'  => 0,
            'locked_until'     => null,
        ], 'id = :id', [':id' => (int) $id]);

        Audit::log('PASSWORD_RESET', 'user', (string) $id, (string) $user['username'], 'ADMIN', 'WARNING');

        return Response::success(null, 'Mot de passe réinitialisé. L\'utilisateur devra le changer à sa prochaine connexion.');
    }

    /** POST /api/admin/users/{id}/toggle */
    public function toggleUser(Request $request, string $id): Response
    {
        $user = Database::selectOne('SELECT username, is_active FROM users WHERE id = :id', [':id' => $id]);
        if ($user === null) {
            return Response::notFound('Utilisateur introuvable.');
        }

        if ((int) $user['is_active'] === 1 && (int) $id === (int) Auth::id()) {
            return Response::conflict('Vous ne pouvez pas désactiver votre propre compte.');
        }

        $newState = (int) $user['is_active'] === 1 ? 0 : 1;
        Database::update('users', ['is_active' => $newState], 'id = :id', [':id' => (int) $id]);

        // La désactivation invalide immédiatement toutes les sessions ouvertes
        if ($newState === 0) {
            Database::delete('user_sessions', 'user_id = :id', [':id' => (int) $id]);
        }

        Audit::log($newState === 1 ? 'ACTIVATE' : 'DEACTIVATE', 'user', (string) $id, (string) $user['username'], 'ADMIN', 'WARNING');

        return Response::success(['is_active' => $newState], $newState === 1 ? 'Compte réactivé.' : 'Compte désactivé.');
    }

    /** DELETE /api/admin/users/{id}/sessions — ferme toutes les sessions du compte. */
    public function revokeUserSessions(Request $request, string $id): Response
    {
        $user = Database::selectOne(
            'SELECT username FROM users WHERE id = :id AND deleted_at IS NULL',
            [':id' => $id]
        );
        if ($user === null) {
            return Response::notFound('Utilisateur introuvable.');
        }
        if ((int) $id === (int) Auth::id()) {
            return Response::conflict('Utilisez la déconnexion pour fermer votre propre session.');
        }

        $closed = Database::delete('user_sessions', 'user_id = :id', [':id' => (int) $id]);
        Audit::log('SESSIONS_REVOKE', 'user', (string) $id, (string) $user['username'], 'ADMIN', 'WARNING', null, [
            'sessions_fermees' => $closed,
        ]);

        return Response::success(['sessions_fermees' => $closed], 'Sessions du compte fermées.');
    }

    /** DELETE /api/admin/users/{id} */
    public function deleteUser(Request $request, string $id): Response
    {
        $user = Database::selectOne('SELECT username, is_active FROM users WHERE id = :id AND deleted_at IS NULL', [':id' => $id]);
        if ($user === null) {
            return Response::notFound('Utilisateur introuvable.');
        }

        if ((int) $id === (int) Auth::id()) {
            return Response::conflict('Vous ne pouvez pas supprimer votre propre compte.');
        }

        Database::update('users', ['deleted_at' => date('Y-m-d H:i:s')], 'id = :id', [':id' => (int) $id]);
        Database::delete('user_sessions', 'user_id = :id', [':id' => (int) $id]);
        Audit::log('DELETE', 'user', (string) $id, (string) $user['username'], 'ADMIN', 'WARNING');

        return Response::success(null, 'Utilisateur supprimé.');
    }

    /* ================================================================== *
     *  RÔLES ET PERMISSIONS
     * ================================================================== */

    /** GET /api/admin/roles */
    public function roles(Request $request): Response
    {
        return Response::success(Database::select(
            'SELECT r.*,
                    (SELECT COUNT(*) FROM user_roles ur WHERE ur.role_id = r.id) AS utilisateurs,
                    (SELECT COUNT(*) FROM role_permissions rp WHERE rp.role_id = r.id) AS permissions
             FROM roles r ORDER BY r.level DESC, r.name ASC'
        ));
    }

    /** GET /api/admin/roles/matrix — matrice complète rôles et permissions */
    public function matrix(Request $request): Response
    {
        $roles = Database::select('SELECT id, code, name, level, is_system FROM roles ORDER BY level DESC, id ASC');
        $tree = Rbac::permissionTree();
        $links = Database::select('SELECT rp.role_id, p.code FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id');
        $matrix = [];
        foreach ($links as $link) {
            $matrix[(int) $link['role_id']][$link['code']] = true;
        }

        return Response::success([
            'roles'      => $roles,
            'arbre'      => $tree,
            'role_perms' => $matrix,
        ]);
    }

    /** GET /api/admin/roles/{id} */
    public function roleDetail(Request $request, string $id): Response
    {
        $role = Database::selectOne('SELECT * FROM roles WHERE id = :id', [':id' => $id]);
        if ($role === null) {
            return Response::notFound('Rôle introuvable.');
        }

        $role['permissions'] = Database::select(
            'SELECT p.id, p.code, p.module, p.action, p.description
             FROM permissions p JOIN role_permissions rp ON rp.permission_id = p.id
             WHERE rp.role_id = :id ORDER BY p.module ASC, p.code ASC',
            [':id' => $id]
        );

        $role['utilisateurs'] = Database::select(
            'SELECT u.id, u.username, u.first_name, u.last_name FROM users u
             JOIN user_roles ur ON ur.user_id = u.id WHERE ur.role_id = :id ORDER BY u.last_name ASC',
            [':id' => $id]
        );

        return Response::success($role);
    }

    /** GET /api/admin/permissions */
    public function permissions(Request $request): Response
    {
        return Response::success([
            'arbre' => Rbac::permissionTree(),
            'liste' => Database::select('SELECT id, code, module, action, description FROM permissions ORDER BY module ASC, code ASC'),
            'modules' => Database::select('SELECT module, COUNT(*) AS total FROM permissions GROUP BY module ORDER BY module ASC'),
        ]);
    }

    /** PUT /api/admin/roles/{id}/permissions */
    public function syncRolePermissions(Request $request, string $id): Response
    {
        $codes = $request->input('permission_codes');
        if (!is_array($codes)) {
            return Response::error('INVALID_PAYLOAD', 'Le paramètre « permission_codes » doit être un tableau.', 422);
        }

        $role = Database::selectOne('SELECT code, is_system FROM roles WHERE id = :id', [':id' => $id]);
        if ($role === null) {
            return Response::notFound('Rôle introuvable.');
        }
        if ($role['code'] === 'ADMIN') {
            return Response::conflict('Le rôle administrateur conserve toujours l\'ensemble des permissions.');
        }

        Rbac::syncRolePermissions((int) $id, array_values(array_filter($codes, 'is_string')));
        Rbac::flush();

        Audit::log('PERMISSIONS_SYNC', 'role', (string) $id, (string) $role['code'], 'ADMIN', 'WARNING', null, [
            'permissions' => count($codes),
        ]);

        return Response::success(null, 'Permissions du rôle mises à jour.');
    }

    /* ================================================================== *
     *  PARAMÈTRES
     * ================================================================== */

    /** GET /api/admin/settings */
    public function settings(Request $request): Response
    {
        $rows = Database::select('SELECT * FROM settings ORDER BY category ASC, setting_key ASC');

        $grouped = [];
        foreach ($rows as $row) {
            $grouped[$row['category'] ?? 'GENERAL'][] = $row;
        }

        return Response::success(['parametres' => $rows, 'par_categorie' => $grouped]);
    }

    /** PUT /api/admin/settings */
    public function updateSettings(Request $request): Response
    {
        $values = $request->input('settings');
        if (!is_array($values) || $values === []) {
            return Response::error('INVALID_PAYLOAD', 'Le paramètre « settings » doit être un objet non vide.', 422);
        }

        $updated = [];
        $rejected = [];

        foreach ($values as $key => $value) {
            $setting = Database::selectOne(
                'SELECT setting_key, value_type, is_editable FROM settings WHERE setting_key = :k',
                [':k' => (string) $key]
            );

            if ($setting === null || (int) $setting['is_editable'] !== 1) {
                $rejected[] = (string) $key;
                continue;
            }

            $stored = match ($setting['value_type']) {
                'INT', 'INTEGER'         => (string) (int) $value,
                'FLOAT', 'DECIMAL'       => (string) (float) $value,
                'BOOL', 'BOOLEAN'        => filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false',
                'JSON'                   => is_string($value) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE),
                default => is_scalar($value) ? (string) $value : json_encode($value),
            };

            Database::update('settings', [
                'setting_value' => $stored,
                'updated_by'    => Auth::id(),
                'updated_at'    => now(),
            ], 'setting_key = :k', [':k' => (string) $key]);

            $updated[] = (string) $key;
        }

        Audit::log('SETTINGS_UPDATE', 'settings', 'global', 'Paramètres système', 'ADMIN', 'WARNING', null, [
            'modifies' => $updated, 'rejetes' => $rejected,
        ]);
        EventBus::emit('SETTINGS_UPDATED', ['modifies' => $updated, 'rejetes' => $rejected], 'settings', null);

        return Response::success(
            ['mis_a_jour' => $updated, 'rejetes' => $rejected],
            count($updated) . ' paramètre(s) mis à jour.'
        );
    }

    /* ================================================================== *
     *  AUDIT ET SÉCURITÉ
     * ================================================================== */

    /** GET /api/admin/audit */
    public function audit(Request $request): Response
    {
        return Response::paginated(Audit::search(
            $this->filters($request, [
                'user_id', 'action', 'entity_type', 'module', 'severity',
                'date_from', 'date_to', 'search',
            ]),
            $this->page($request),
            $this->perPage($request, 50)
        ));
    }

    /** GET /api/admin/audit/statistics */
    public function auditStatistics(Request $request): Response
    {
        return Response::success(Audit::statistics($request->queryInt('days', 30)));
    }

    /** GET /api/admin/audit/history/{entityType}/{entityId} */
    public function auditHistory(Request $request, string $entityType, string $entityId): Response
    {
        return Response::success(Audit::history($entityType, $entityId, 100));
    }

    /** GET /api/admin/security */
    public function security(Request $request): Response
    {
        return Response::success([
            'connexions_echouees' => Database::select(
                "SELECT username, COUNT(*) AS tentatives, MAX(created_at) AS derniere, MAX(ip_address) AS derniere_ip
                 FROM login_attempts
                 WHERE successful = 0 AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                 GROUP BY username ORDER BY tentatives DESC LIMIT 50"
            ),
            'comptes_verrouilles' => Database::select(
                'SELECT id, username, email, failed_attempts, locked_until
                 FROM users WHERE locked_until IS NOT NULL AND locked_until > NOW() ORDER BY locked_until DESC'
            ),
            'sessions_actives' => (int) Database::scalar('SELECT COUNT(*) FROM user_sessions WHERE expires_at > NOW()'),
            'utilisateurs_inactifs' => Database::select(
                "SELECT id, username, email, last_login_at FROM users
                 WHERE deleted_at IS NULL AND is_active = 1
                   AND (last_login_at IS NULL OR last_login_at < DATE_SUB(NOW(), INTERVAL 90 DAY))
                 ORDER BY last_login_at IS NULL DESC, last_login_at ASC LIMIT 50"
            ),
            'resume' => [
                'echecs_7j'      => (int) Database::scalar('SELECT COUNT(*) FROM login_attempts WHERE successful = 0 AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)'),
                'succes_7j'      => (int) Database::scalar('SELECT COUNT(*) FROM login_attempts WHERE successful = 1 AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)'),
                'evenements_24h' => (int) Database::scalar('SELECT COUNT(*) FROM audit_log WHERE created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)'),
                'critiques_24h'  => (int) Database::scalar("SELECT COUNT(*) FROM audit_log WHERE severity IN ('CRITICAL','WARNING') AND created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)"),
            ],
        ]);
    }

    /** GET /api/admin/health — état de santé de la plateforme */
    public function health(Request $request): Response
    {
        $tables = (int) Database::scalar(
            'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'
        );
        $sizeMb = (float) Database::scalar(
            'SELECT COALESCE(SUM(data_length + index_length), 0) / 1048576
             FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'
        );

        $checks = [
            'base_de_donnees' => ['ok' => $tables > 0, 'detail' => "{$tables} tables, " . round($sizeMb, 1) . ' Mo'],
            'espace_disque'   => $this->diskCheck(),
            'php'             => ['ok' => PHP_VERSION_ID >= 80200, 'detail' => 'PHP ' . PHP_VERSION],
            'extensions'      => ['ok' => extension_loaded('pdo_mysql'), 'detail' => 'pdo_mysql ' . (extension_loaded('pdo_mysql') ? 'active' : 'absente')],
        ];

        $ok = !in_array(false, array_column($checks, 'ok'), true);

        return Response::success([
            'etat'         => $ok ? 'OK' : 'DEGRADE',
            'controles'    => $checks,
            'tables'       => $tables,
            'taille_mo'    => round($sizeMb, 2),
            'evenements'   => EventBus::dispatchedCount(),
            'verifie_le'   => now(),
        ]);
    }

    /** @return array{ok:bool,detail:string} */
    private function diskCheck(): array
    {
        $path  = STOCKMIND_BASE_PATH;
        $free  = @disk_free_space($path);
        $total = @disk_total_space($path);

        if ($free === false || $total === false || (float) $total <= 0.0) {
            return ['ok' => true, 'detail' => 'non mesurable'];
        }

        $usedPct = round((1 - (float) $free / (float) $total) * 100, 1);

        return [
            'ok'     => $usedPct < 92,
            'detail' => $usedPct . ' % utilisé, ' . round((float) $free / 1073741824, 1) . ' Go libres',
        ];
    }

    /** Couleur d'avatar déterministe à partir de l'identifiant. */
    private function colorFor(string $username): string
    {
        $palette = ['#2563eb', '#7c3aed', '#db2777', '#dc2626', '#ea580c', '#ca8a04', '#16a34a', '#0891b2', '#4f46e5', '#0d9488'];
        return $palette[abs(crc32($username)) % count($palette)];
    }
}
