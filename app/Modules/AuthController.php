<?php
declare(strict_types=1);

namespace App\Modules;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Notification;
use App\Core\Request;
use App\Core\Response;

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

    /** GET /api/auth/sessions — sessions actives (visibilité de sécurité) */
    public function sessions(Request $request): Response
    {
        $sessions = Database::select(
            'SELECT s.id, s.ip_address, s.user_agent, s.created_at, s.last_activity,
                    u.username, u.first_name, u.last_name
             FROM user_sessions s
             JOIN users u ON u.id = s.user_id
             WHERE s.expires_at > NOW()
             ORDER BY s.last_activity DESC LIMIT 50'
        );

        // Les identifiants de session ne sont jamais exposés en clair
        foreach ($sessions as &$session) {
            $session['id'] = substr((string) $session['id'], 0, 8) . '…';
        }
        unset($session);

        return Response::success($sessions);
    }
}
