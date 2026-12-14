<?php
declare(strict_types=1);

namespace App\Modules;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\EventBus;
use App\Core\Notification;
use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Services\PasswordResetService;

/**
 * AuthController — authentification et session.
 */
final class AuthController extends Controller
{
    /** POST /api/auth/login */
    public function login(Request $request): Response
    {
        [$ok, $result] = $this->validate($request, [
            'username' => 'required|string|max:190',
            'password' => 'required|string|max:200',
        ], [
            'username' => 'identifiant',
            'password' => 'mot de passe',
        ]);

        if (!$ok) {
            return $result;
        }

        $attempt = Auth::attempt(
            (string) $result['username'],
            (string) $result['password'],
            $request->ip(),
            $request->userAgent()
        );

        if (!$attempt['ok']) {
            return Response::unauthorized($attempt['message']);
        }

        $user = Auth::user();

        return Response::success([
            'user'       => $user,
            'csrf_token' => Auth::csrfToken(),
            'permissions' => $user['permissions'] ?? [],
            'notifications_non_lues' => Notification::unreadCount((int) $user['id']),
        ], 'Connexion réussie. Bienvenue ' . ($user['full_name'] ?? ''));
    }

    /**
     * POST /api/auth/register — inscription libre, désactivée par défaut.
     *
     * Le compte est créé inactif et sans rôle : il ne peut pas se connecter
     * tant qu'un administrateur ne l'a pas activé et ne lui a pas attribué un
     * rôle. Une instance de production reste donc fermée par défaut.
     */
    public function register(Request $request): Response
    {
        if (!Config::bool('ALLOW_SELF_REGISTRATION', false)) {
            return Response::forbidden('L’inscription libre est désactivée. Contactez un administrateur.');
        }

        [$ok, $data] = $this->validate($request, [
            'username'   => 'required|string|min:3|max:60|unique:users,username',
            'email'      => 'required|email|max:190|unique:users,email',
            'password'   => 'required|string|password_strength:username,email|max:200',
            'first_name' => 'required|string|max:80',
            'last_name'  => 'required|string|max:80',
        ], [
            'username' => 'identifiant', 'email' => 'adresse e-mail', 'password' => 'mot de passe',
            'first_name' => 'prénom', 'last_name' => 'nom',
        ]);
        if (!$ok) {
            return $data;
        }

        $userId = Database::transaction(function () use ($data): int {
            $id = Database::insert('users', [
                'uuid'            => uuid(),
                'username'        => (string) $data['username'],
                'email'           => (string) $data['email'],
                'password_hash'   => password_hash((string) $data['password'], PASSWORD_DEFAULT),
                'first_name'      => (string) $data['first_name'],
                'last_name'       => (string) $data['last_name'],
                'avatar_color'    => '#2563eb',
                'locale'          => 'fr',
                'is_active'       => 0,
                'must_change_pwd' => 1,
            ]);

            Audit::log('REGISTER', 'user', (string) $id, (string) $data['username'], 'auth', 'INFO');
            EventBus::emit('USER_CREATED', [
                'username' => (string) $data['username'],
                'roles'    => [],
                'source'   => 'SELF_REGISTRATION',
            ], 'user', $id);

            return $id;
        });

        return Response::created(
            ['id' => $userId, 'active' => false],
            'Compte créé. Un administrateur doit l’activer et lui attribuer un rôle avant la première connexion.'
        );
    }

    /** POST /api/auth/logout */
    public function logout(Request $request): Response
    {
        Auth::logout();
        return Response::success(null, 'Déconnexion effectuée.');
    }

    /** GET /api/auth/me */
    public function me(Request $request): Response
    {
        $user = Auth::user();
        if ($user === null) {
            return Response::unauthorized();
        }

        $user['notifications_non_lues'] = Notification::unreadCount((int) $user['id']);

        return Response::success([
            'user'       => $user,
            'csrf_token' => Auth::csrfToken(),
            'application' => [
                'nom'             => \App\Core\Config::string('APP_NAME'),
                'societe'         => \App\Core\Config::string('APP_COMPANY'),
                'devise'          => \App\Core\Config::string('DEFAULT_CURRENCY', 'EUR'),
                'ia_active'       => \App\Core\Config::isAiConfigured(),
                'password_policy' => \App\Core\PasswordPolicy::describe(),
                'version'         => '1.0.0',
            ],
        ]);
    }

    /** POST /api/auth/password */
    public function changePassword(Request $request): Response
    {
        [$ok, $result] = $this->validate($request, [
            'current_password' => 'required|string',
            'new_password'     => 'required|string|min:12|max:200',
            'confirm_password' => 'required|string|same:new_password',
        ], [
            'current_password' => 'mot de passe actuel',
            'new_password'     => 'nouveau mot de passe',
            'confirm_password' => 'confirmation',
        ]);

        if (!$ok) {
            return $result;
        }

        $outcome = Auth::changePassword(
            (int) Auth::id(),
            (string) $result['current_password'],
            (string) $result['new_password']
        );

        if (!$outcome['ok']) {
            // Le message est rattaché au champ concerné pour que le formulaire
            // puisse le surligner directement.
            $champ = (string) ($outcome['field'] ?? 'new_password');
            return Response::validation([$champ => [$outcome['message']]]);
        }

        return Response::success(null, $outcome['message']);
    }

    /**
     * PUT /api/auth/profile — mise à jour de son propre profil.
     *
     * L'identifiant, le rôle et l'état du compte ne sont jamais modifiables par
     * cette route : seul un administrateur peut les changer.
     */
    public function updateProfile(Request $request): Response
    {
        $userId = (int) Auth::id();
        $before = Database::selectOne(
            'SELECT id, email, first_name, last_name, phone, job_title, department, locale, avatar_color
               FROM users WHERE id = :id AND deleted_at IS NULL',
            [':id' => $userId]
        );

        if ($before === null) {
            return Response::notFound('Utilisateur introuvable.');
        }

        $fields = array_intersect_key($request->all(), array_flip([
            'email', 'first_name', 'last_name', 'phone', 'job_title', 'department', 'locale', 'avatar_color',
        ]));

        if ($fields === []) {
            return Response::error('EMPTY_PAYLOAD', 'Aucun champ de profil à mettre à jour.', 422);
        }

        $errors = [];
        foreach (['first_name', 'last_name'] as $key) {
            if (array_key_exists($key, $fields) && (trim((string) $fields[$key]) === '' || mb_strlen((string) $fields[$key]) > 80)) {
                $errors[$key] = ['Ce champ est obligatoire et limité à 80 caractères.'];
            }
        }

        if (array_key_exists('email', $fields)) {
            $email = trim((string) $fields['email']);
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 190) {
                $errors['email'] = ['Adresse e-mail invalide.'];
            } else {
                $taken = (int) Database::scalar(
                    'SELECT COUNT(*) FROM users WHERE email = :email AND id <> :id',
                    [':email' => $email, ':id' => $userId]
                );
                if ($taken > 0) {
                    $errors['email'] = ['Cette adresse e-mail est déjà utilisée.'];
                }
                $fields['email'] = $email;
            }
        }

        if (array_key_exists('avatar_color', $fields)
            && preg_match('/^#[0-9a-fA-F]{6}$/', (string) $fields['avatar_color']) !== 1) {
            $errors['avatar_color'] = ['Couleur d’avatar invalide.'];
        }

        if (array_key_exists('locale', $fields)
            && !in_array((string) $fields['locale'], ['fr', 'en'], true)) {
            $errors['locale'] = ['Langue non prise en charge.'];
        }

        foreach (['phone', 'job_title', 'department'] as $key) {
            if (array_key_exists($key, $fields)) {
                $fields[$key] = trim((string) $fields[$key]);
            }
        }

        if ($errors !== []) {
            return Response::validation($errors);
        }

        Database::update('users', $fields, 'id = :id', [':id' => $userId]);

        $after = Database::selectOne(
            'SELECT id, username, email, first_name, last_name, phone, job_title, department, locale, avatar_color
               FROM users WHERE id = :id',
            [':id' => $userId]
        ) ?? [];

        Audit::updated('user', (string) $userId, (string) ($before['email'] ?? 'profil'), 'PROFILE', $before, $fields);

        return Response::success($after, 'Profil mis à jour.');
    }

    /** POST /api/auth/forgot-password — envoie un lien de réinitialisation. */
    public function forgotPassword(Request $request): Response
    {
        [$ok, $data] = $this->validate($request, [
            'email' => 'required|email|max:190',
        ], ['email' => 'adresse e-mail']);

        if (!$ok) {
            return $data;
        }

        PasswordResetService::request(
            (string) $data['email'],
            rtrim(Config::string('APP_URL', 'http://localhost'), '/'),
            $request->ip()
        );

        // Message identique pour un compte existant ou non : aucune énumération.
        return Response::success(
            null,
            'Si un compte correspond à cette adresse, un lien de réinitialisation a été envoyé.'
        );
    }

    /** POST /api/auth/reset-password — consomme le lien et change le mot de passe. */
    public function resetPassword(Request $request): Response
    {
        [$ok, $data] = $this->validate($request, [
            'token'            => 'required|string|size:64',
            'password'         => 'required|string|min:12|max:200',
            'confirm_password' => 'required|string|same:password',
        ], [
            'token'            => 'lien de réinitialisation',
            'password'         => 'nouveau mot de passe',
            'confirm_password' => 'confirmation',
        ]);

        if (!$ok) {
            return $data;
        }

        $resultat = PasswordResetService::reset(
            (string) $data['token'],
            (string) $data['password'],
            (string) $data['confirm_password']
        );

        if (!$resultat['ok']) {
            $champ = (string) ($resultat['field'] ?? 'token');
            return Response::validation([$champ => [$resultat['message']]]);
        }

        return Response::success(null, $resultat['message']);
    }

    /** GET /api/auth/notifications */
    public function notifications(Request $request): Response
    {
        $userId = (int) Auth::id();
        $unreadOnly = (string) $request->query('unread', '') === '1';

        return Response::success([
            'notifications' => Notification::forUser($userId, $unreadOnly, 50),
            'non_lues'      => Notification::unreadCount($userId),
        ]);
    }

    /** POST /api/auth/notifications/read */
    public function markNotificationsRead(Request $request): Response
    {
        $userId = (int) Auth::id();
        $id     = $request->input('id');

        if ($id !== null) {
            Notification::markRead((int) $id, $userId);
        } else {
            Notification::markAllRead($userId);
        }

        return Response::success(['non_lues' => Notification::unreadCount($userId)], 'Notifications marquées comme lues.');
    }

    /** GET /api/auth/sessions — sessions actives du compte courant uniquement. */
    public function sessions(Request $request): Response
    {
        $userId = (int) Auth::id();
        $current = Auth::sessionFingerprint();

        $sessions = Database::select(
            'SELECT s.id, s.ip_address, s.user_agent, s.created_at, s.last_activity, s.expires_at
             FROM user_sessions s
             WHERE s.user_id = :uid AND s.expires_at > NOW()
             ORDER BY s.last_activity DESC LIMIT 50',
            [':uid' => $userId]
        );

        // Les identifiants de session ne sont jamais exposés en clair.
        foreach ($sessions as &$session) {
            $session['courante'] = is_string($current) && $session['id'] === $current;
            $session['id'] = substr((string) $session['id'], 0, 8) . '…';
        }
        unset($session);

        return Response::success($sessions);
    }
}
