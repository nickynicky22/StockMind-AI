<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Auth — authentification et gestion de session.
 *
 * Sécurité appliquée :
 *  - mots de passe hachés via password_hash() (bcrypt/argon selon PHP)
 *  - verrouillage temporaire après N tentatives échouées
 *  - régénération de l'identifiant de session à la connexion (anti-fixation)
 *  - jeton CSRF pour toutes les requêtes mutantes
 *  - cookie de session HttpOnly + SameSite=Lax
 */
final class Auth
{
    private static ?array $user = null;

    private static bool $resolved = false;

    /** @var string[]|null */
    private static ?array $permissions = null;

    /** Indique si l'on s'exécute hors contexte web (CLI, tâche planifiée). */
    public static function isCli(): bool
    {
        return PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg';
    }

    /**
     * Démarre la session PHP avec des paramètres sûrs.
     * En ligne de commande, aucune session n'est ouverte : il n'y a ni cookie
     * ni utilisateur, et tenter de démarrer une session ne produirait que des
     * avertissements inutiles.
     */
    public static function startSession(): void
    {
        if (self::isCli()) {
            return;
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');

        $secure = ClientIp::isSecure($_SERVER)
            || Config::bool('SESSION_SECURE', false)
            || Config::string('APP_ENV', 'production') === 'production';

        session_name(Config::string('SESSION_NAME', 'stockmind_session'));
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        // Pour localhost/127.0.0.1, domaine vide est préférable
        $domain = '';
        if (str_starts_with($host, 'localhost') || $host === '127.0.0.1') {
            $domain = '';
        }
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => $domain,
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    /**
     * Tente une connexion.
     *
     * @return array{ok:bool,message:string,user?:array}
     */
    public static function attempt(string $identifier, string $password, string $ip, string $userAgent): array
    {
        $identifier = trim($identifier);
        if ($identifier === '' || $password === '') {
            return ['ok' => false, 'message' => 'Identifiant et mot de passe requis.'];
        }

        // Limite globale par adresse IP : le verrouillage par compte ne protège
        // pas contre la tentative de milliers d'identifiants différents.
        $maxIp = max(0, Config::int('SECURITY_MAX_IP_ATTEMPTS', 60));
        if ($maxIp > 0 && $ip !== '' && $ip !== '0.0.0.0') {
            $window = max(1, Config::int('SECURITY_IP_WINDOW_MINUTES', 15));
            $since  = gmdate('Y-m-d H:i:s', time() - $window * 60);
            $recents = (int) Database::scalar(
                'SELECT COUNT(*) FROM login_attempts
                  WHERE ip_address = :ip AND successful = 0 AND created_at >= :since',
                [':ip' => $ip, ':since' => $since]
            );
            if ($recents >= $maxIp) {
                self::recordAttempt($identifier, $ip, false, 'ip_rate_limited');
                return ['ok' => false, 'message' => 'Trop de tentatives depuis cette adresse. Réessayez plus tard.'];
            }
        }

        $user = Database::selectOne(
            'SELECT * FROM users WHERE (username = :ident OR email = :email) AND deleted_at IS NULL LIMIT 1',
            [':ident' => $identifier, ':email' => $identifier]
        );

        if ($user === null) {
            self::recordAttempt($identifier, $ip, false, 'utilisateur_inconnu');
            return ['ok' => false, 'message' => 'Identifiants incorrects.'];
        }

        if ((int) $user['is_active'] !== 1) {
            self::recordAttempt($identifier, $ip, false, 'compte_desactive');
            return ['ok' => false, 'message' => 'Ce compte est désactivé. Contactez un administrateur.'];
        }

        // Verrouillage temporaire (UTC)
        $nowUtc = time();
        if ($user['locked_until'] !== null) {
            $lockTs = strtotime((string) $user['locked_until'] . ' UTC');
            if ($lockTs === false) {
                $lockTs = strtotime((string) $user['locked_until']);
            }
            if ($lockTs > $nowUtc) {
                $minutes = (int) ceil(($lockTs - $nowUtc) / 60);
                self::recordAttempt($identifier, $ip, false, 'compte_verrouille');
                return ['ok' => false, 'message' => "Compte temporairement verrouillé. Réessayez dans {$minutes} minute(s)."];
            }
        }

        if (!password_verify($password, (string) $user['password_hash'])) {
            $attempts  = (int) $user['failed_attempts'] + 1;
            $maxTries  = Config::int('SECURITY_MAX_LOGIN_ATTEMPTS', 5);
            $lockMin   = Config::int('SECURITY_LOCK_MINUTES', 15);

            $update = ['failed_attempts' => $attempts];
            if ($attempts >= $maxTries) {
                $update['locked_until']   = gmdate('Y-m-d H:i:s', $nowUtc + $lockMin * 60);
                $update['failed_attempts'] = 0;
            }
            Database::update('users', $update, 'id = :id', [':id' => $user['id']]);

            self::recordAttempt($identifier, $ip, false, 'mot_de_passe_incorrect');

            $remaining = max(0, $maxTries - $attempts);
            $message   = $attempts >= $maxTries
                ? "Trop de tentatives. Compte verrouillé pendant {$lockMin} minutes."
                : "Identifiants incorrects. Tentatives restantes : {$remaining}.";

            return ['ok' => false, 'message' => $message];
        }

        // Ré-hachage transparent si l'algorithme a évolué
        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
            Database::update(
                'users',
                ['password_hash' => password_hash($password, PASSWORD_DEFAULT)],
                'id = :id',
                [':id' => $user['id']]
            );
        }

        self::login((int) $user['id'], $ip, $userAgent);
        self::recordAttempt($identifier, $ip, true, null);

        return ['ok' => true, 'message' => 'Connexion réussie.', 'user' => self::user() ?? []];
    }

    /** Ouvre la session pour un utilisateur donné. */
    /**
     * Empreinte de la session stockée en base.
     *
     * L'identifiant de cookie n'est jamais écrit tel quel : une copie de la
     * table user_sessions ne permet donc pas de rejouer une session.
     */
    public static function sessionFingerprint(): string
    {
        $id = session_id();
        return is_string($id) && $id !== '' ? hash('sha256', $id) : '';
    }

    public static function login(int $userId, string $ip = '', string $userAgent = ''): void
    {
        self::startSession();
        session_regenerate_id(true);

        $_SESSION['user_id']       = $userId;
        $_SESSION['csrf_token']    = bin2hex(random_bytes(32));
        $_SESSION['login_at']      = time();
        $_SESSION['last_activity'] = time();
        $_SESSION['last_db_touch'] = time();

        Database::update(
            'users',
            [
                'failed_attempts' => 0,
                'locked_until'    => null,
                'last_login_at'   => gmdate('Y-m-d H:i:s'),
                'last_login_ip'   => $ip !== '' ? $ip : null,
            ],
            'id = :id',
            [':id' => $userId]
        );

        // Historique des sessions (visibilité administrateur)
        try {
            Database::insert('user_sessions', [
                'id'            => self::sessionFingerprint(),
                'user_id'       => $userId,
                'ip_address'    => $ip !== '' ? $ip : null,
                'user_agent'    => $userAgent !== '' ? $userAgent : null,
                'created_at'    => gmdate('Y-m-d H:i:s'),
                'last_activity' => gmdate('Y-m-d H:i:s'),
                'expires_at'    => gmdate('Y-m-d H:i:s', time() + Config::int('SESSION_LIFETIME', 7200)),
            ]);
        } catch (\Throwable $e) {
            Logger::warning('Suivi de session non enregistré', ['error' => $e->getMessage()]);
        }

        self::$user        = null;
        self::$permissions = null;
        self::$resolved    = false;

        Audit::log('LOGIN', 'users', (string) $userId, 'Connexion réussie', 'auth');
    }

    public static function logout(): void
    {
        self::startSession();

        $userId = $_SESSION['user_id'] ?? null;
        if ($userId !== null) {
            try {
                Database::delete('user_sessions', 'id = :id', [':id' => self::sessionFingerprint()]);
            } catch (\Throwable $e) {
                Logger::warning('Session non supprimée', ['error' => $e->getMessage()]);
            }
            Audit::log('LOGOUT', 'users', (string) $userId, 'Déconnexion', 'auth');
        }

        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires'  => time() - 42000,
                'path'     => $params['path'],
                'domain'   => $params['domain'],
                'secure'   => (bool) $params['secure'],
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        session_destroy();

        self::$user        = null;
        self::$permissions = null;
        self::$resolved    = false;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function id(): ?int
    {
        $user = self::user();
        return $user === null ? null : (int) $user['id'];
    }

    /** Utilisateur courant, enrichi de ses rôles et permissions. */
    public static function user(): ?array
    {
        if (self::$resolved) {
            return self::$user;
        }

        self::$resolved = true;
        self::startSession();

        $userId = self::isCli() ? null : ($_SESSION['user_id'] ?? null);
        if ($userId === null) {
            return self::$user = null;
        }

        // Une session doit exister en base et ne pas être expirée. Cela rend
        // effective la révocation administrative d'une session ou d'un compte.
        $sessionKey = self::sessionFingerprint();
        if ($sessionKey === '') {
            self::logout();
            return self::$user = null;
        }
        $sessionRow = Database::selectOne(
            'SELECT id FROM user_sessions
              WHERE id = :sid AND user_id = :uid AND expires_at > NOW() LIMIT 1',
            [':sid' => $sessionKey, ':uid' => $userId]
        );
        if ($sessionRow === null) {
            self::logout();
            return self::$user = null;
        }

        // Expiration par inactivité : la session et son enregistrement en base
        // ne doivent pas rester valides au-delà de SESSION_LIFETIME.
        $lifetime = max(1, Config::int('SESSION_LIFETIME', 7200));
        $derniere = (int) ($_SESSION['last_activity'] ?? 0);
        if ($derniere > 0 && (time() - $derniere) > $lifetime) {
            self::logout();
            return self::$user = null;
        }

        $_SESSION['last_activity'] = time();
        $dernierPassage = (int) ($_SESSION['last_db_touch'] ?? 0);
        if ((time() - $dernierPassage) >= 60) {
            try {
                Database::update(
                    'user_sessions',
                    [
                        'last_activity' => gmdate('Y-m-d H:i:s'),
                        'expires_at'    => gmdate('Y-m-d H:i:s', time() + $lifetime),
                    ],
                    'id = :id',
                    [':id' => session_id()]
                );
                $_SESSION['last_db_touch'] = time();
            } catch (\Throwable $e) {
                Logger::warning('Session non actualisée en base', ['error' => $e->getMessage()]);
            }
        }

        $user = Database::selectOne(
            'SELECT id, uuid, username, email, first_name, last_name, phone, job_title, department,
                    avatar_color, locale, is_active, must_change_pwd, last_login_at
             FROM users WHERE id = :id AND is_active = 1 AND deleted_at IS NULL LIMIT 1',
            [':id' => $userId]
        );

        if ($user === null) {
            unset($_SESSION['user_id']);
            return self::$user = null;
        }

        $user['roles']       = self::roleCodes((int) $user['id']);
        $user['permissions'] = self::permissionCodes((int) $user['id']);
        $user['full_name']   = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?: $user['username'];

        return self::$user = $user;
    }

    /** @return string[] */
    private static function roleCodes(int $userId): array
    {
        $rows = Database::select(
            'SELECT r.code FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = :id',
            [':id' => $userId]
        );
        return array_map(static fn (array $r): string => (string) $r['code'], $rows);
    }

    /** @return string[] */
    private static function permissionCodes(int $userId): array
    {
        if (self::$permissions !== null) {
            return self::$permissions;
        }

        $rows = Database::select(
            'SELECT DISTINCT p.code
             FROM user_roles ur
             JOIN role_permissions rp ON rp.role_id = ur.role_id
             JOIN permissions p ON p.id = rp.permission_id
             WHERE ur.user_id = :id',
            [':id' => $userId]
        );

        return self::$permissions = array_map(static fn (array $r): string => (string) $r['code'], $rows);
    }

    public static function isAdmin(): bool
    {
        $user = self::user();
        return $user !== null && in_array('ADMIN', $user['roles'] ?? [], true);
    }

    /**
     * L'utilisateur connecté doit-il renouveler son mot de passe ?
     *
     * Vrai après une création de compte ou une réinitialisation par un
     * administrateur : le routeur bloque alors toute autre opération jusqu'au
     * changement effectif (voir Router::dispatch).
     */
    public static function mustChangePassword(): bool
    {
        $user = self::user();
        return $user !== null && (int) ($user['must_change_pwd'] ?? 0) === 1;
    }

    // ------------------------------------------------------------------
    // CSRF
    // ------------------------------------------------------------------

    public static function csrfToken(): string
    {
        self::startSession();

        if (self::isCli()) {
            return '';
        }

        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return (string) $_SESSION['csrf_token'];
    }

    public static function verifyCsrf(mixed $token): bool
    {
        // Hors contexte web, il n'y a pas de session à protéger
        if (self::isCli()) {
            return true;
        }

        self::startSession();

        if (!is_string($token) || $token === '' || empty($_SESSION['csrf_token'])) {
            return false;
        }
        return hash_equals((string) $_SESSION['csrf_token'], $token);
    }

    /**
     * Changement de mot de passe avec vérification de l'ancien.
     *
     * @return array{ok:bool,message:string,field?:string}
     */
    public static function changePassword(int $userId, string $current, string $new): array
    {
        $user = Database::selectOne(
            'SELECT username, email, password_hash FROM users WHERE id = :id',
            [':id' => $userId]
        );
        if ($user === null) {
            return ['ok' => false, 'message' => 'Utilisateur introuvable.'];
        }
        if (!password_verify($current, (string) $user['password_hash'])) {
            return ['ok' => false, 'message' => 'Le mot de passe actuel est incorrect.', 'field' => 'current_password'];
        }
        if (password_verify($new, (string) $user['password_hash'])) {
            return ['ok' => false, 'message' => 'Le nouveau mot de passe doit être différent de l\'ancien.', 'field' => 'new_password'];
        }

        // Politique de complexité, appliquée côté serveur : le client ne peut
        // pas la contourner, même en appelant l'API directement.
        $erreur = PasswordPolicy::check($new, [
            (string) $user['username'],
            (string) $user['email'],
            explode('@', (string) $user['email'])[0] ?? '',
        ]);
        if ($erreur !== null) {
            return ['ok' => false, 'message' => $erreur, 'field' => 'new_password'];
        }

        Database::transaction(static function () use ($userId, $new): void {
            Database::update(
                'users',
                [
                    'password_hash'   => password_hash($new, PASSWORD_DEFAULT),
                    'must_change_pwd' => 0,
                    'failed_attempts' => 0,
                    'locked_until'    => null,
                ],
                'id = :id',
                [':id' => $userId]
            );

            // Les autres sessions et les anciens liens de réinitialisation ne
            // doivent plus être utilisables après un changement de mot de passe.
            $sid = self::sessionFingerprint();
            if ($sid !== '') {
                Database::delete(
                    'user_sessions',
                    'user_id = :id AND id <> :sid',
                    [':id' => $userId, ':sid' => $sid]
                );
            } else {
                Database::delete('user_sessions', 'user_id = :id', [':id' => $userId]);
            }
            Database::update(
                'password_resets',
                ['used_at' => gmdate('Y-m-d H:i:s')],
                'user_id = :id AND used_at IS NULL',
                [':id' => $userId]
            );
        });

        Audit::log('PASSWORD_CHANGE', 'users', (string) $userId, 'Mot de passe modifié', 'auth', 'NOTICE');
        return ['ok' => true, 'message' => 'Mot de passe modifié avec succès.'];
    }

    private static function recordAttempt(string $identifier, string $ip, bool $success, ?string $reason): void
    {
        try {
            Database::insert('login_attempts', [
                'username'   => substr($identifier, 0, 190),
                'ip_address' => $ip !== '' ? $ip : null,
                'successful' => $success ? 1 : 0,
                'reason'     => $reason,
            ]);
        } catch (\Throwable $e) {
            Logger::warning('Tentative de connexion non journalisée', ['error' => $e->getMessage()]);
        }
    }
}
