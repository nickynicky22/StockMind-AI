<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use App\Core\PasswordPolicy;

/**
 * PasswordResetService — demande et consommation d'un lien de réinitialisation.
 *
 * Sécurité :
 *   - réponse générique : l'existence d'un compte n'est jamais révélée ;
 *   - jeton aléatoire de 32 octets, stocké uniquement sous forme SHA-256 ;
 *   - validité limitée (PASSWORD_RESET_TTL, 60 minutes par défaut) ;
 *   - usage unique ;
 *   - demande limitée à une par minute et par compte ;
 *   - toutes les sessions du compte sont fermées après le changement.
 */
final class PasswordResetService
{
    /**
     * Crée un jeton et envoie le lien. Retourne toujours sans révéler si le
     * compte existe.
     */
    public static function request(string $email, string $baseUrl, string $ip = ''): void
    {
        $email = trim(mb_strtolower($email));
        $user = Database::selectOne(
            'SELECT id, username, email, is_active FROM users
              WHERE LOWER(email) = :email AND deleted_at IS NULL LIMIT 1',
            [':email' => $email]
        );

        if ($user === null || (int) $user['is_active'] !== 1) {
            // Petit délai constant pour limiter les attaques temporelles.
            usleep(random_int(60_000, 140_000));
            Logger::info('Réinitialisation demandée pour un compte inexistant ou inactif');
            return;
        }

        $userId = (int) $user['id'];
        $recent = (int) Database::scalar(
            'SELECT COUNT(*) FROM password_resets
              WHERE user_id = :id AND created_at > DATE_SUB(NOW(), INTERVAL 60 SECOND)',
            [':id' => $userId]
        );
        if ($recent > 0) {
            Logger::info('Réinitialisation déjà demandée récemment', ['user_id' => $userId]);
            return;
        }

        $token = bin2hex(random_bytes(32));
        $ttl   = max(5, Config::int('PASSWORD_RESET_TTL', 60));

        Database::transaction(static function () use ($userId, $token, $ip, $ttl): void {
            Database::update(
                'password_resets',
                ['used_at' => gmdate('Y-m-d H:i:s')],
                'user_id = :id AND used_at IS NULL',
                [':id' => $userId]
            );
            Database::insert('password_resets', [
                'user_id'      => $userId,
                'token_hash'   => hash('sha256', $token),
                'requested_ip' => $ip !== '' ? $ip : null,
                'expires_at'   => gmdate('Y-m-d H:i:s', time() + $ttl * 60),
                'created_at'   => gmdate('Y-m-d H:i:s'),
            ]);
        });

        $lien = rtrim($baseUrl, '/') . '/reset-password?token=' . $token;
        $corps = implode("\n", [
            'Bonjour ' . ($user['username'] ?? ''),
            '',
            'Une réinitialisation de mot de passe a été demandée pour votre compte StockMind AI.',
            'Ouvrez ce lien dans les ' . $ttl . ' minutes :',
            $lien,
            '',
            'Si vous n’êtes pas à l’origine de cette demande, ignorez cet e-mail.',
            'Aucun mot de passe n’est envoyé par e-mail.',
        ]);

        $envoye = MailService::send(
            (string) $user['email'],
            'Réinitialisation de votre mot de passe StockMind AI',
            $corps
        );

        Audit::log(
            'PASSWORD_RESET_REQUEST',
            'users',
            (string) $userId,
            $envoye ? 'Lien de réinitialisation envoyé' : 'Échec d’envoi du lien de réinitialisation',
            'auth',
            'WARNING'
        );
    }

    /**
     * Consomme un jeton et remplace le mot de passe.
     *
     * @return array{ok:bool,message:string,field?:string}
     */
    public static function reset(string $token, string $password, string $confirmation): array
    {
        if ($token === '' || strlen($token) !== 64 || !ctype_xdigit($token)) {
            return ['ok' => false, 'message' => 'Lien de réinitialisation invalide ou expiré.', 'field' => 'token'];
        }

        if ($password !== $confirmation) {
            return ['ok' => false, 'message' => 'Les deux mots de passe ne correspondent pas.', 'field' => 'confirm_password'];
        }

        $row = Database::selectOne(
            'SELECT pr.id, pr.user_id, u.username, u.email
               FROM password_resets pr
               JOIN users u ON u.id = pr.user_id
              WHERE pr.token_hash = :hash
                AND pr.used_at IS NULL
                AND pr.expires_at > NOW()
                AND u.is_active = 1
                AND u.deleted_at IS NULL
              LIMIT 1',
            [':hash' => hash('sha256', $token)]
        );

        if ($row === null) {
            return ['ok' => false, 'message' => 'Lien de réinitialisation invalide ou expiré.', 'field' => 'token'];
        }

        $erreur = PasswordPolicy::check($password, [
            (string) $row['username'],
            (string) $row['email'],
            explode('@', (string) $row['email'])[0] ?? '',
        ]);
        if ($erreur !== null) {
            return ['ok' => false, 'message' => $erreur, 'field' => 'password'];
        }

        $userId = (int) $row['user_id'];

        Database::transaction(static function () use ($row, $password, $userId): void {
            Database::update(
                'password_resets',
                ['used_at' => gmdate('Y-m-d H:i:s')],
                'id = :id',
                [':id' => (int) $row['id']]
            );
            Database::update(
                'users',
                [
                    'password_hash'   => password_hash($password, PASSWORD_DEFAULT),
                    'must_change_pwd' => 0,
                    'failed_attempts' => 0,
                    'locked_until'    => null,
                ],
                'id = :id',
                [':id' => $userId]
            );
            // Un changement de mot de passe ferme toutes les sessions ouvertes.
            Database::delete('user_sessions', 'user_id = :id', [':id' => $userId]);
        });

        Audit::log('PASSWORD_RESET', 'users', (string) $userId, 'Mot de passe réinitialisé par e-mail', 'auth', 'WARNING');

        return ['ok' => true, 'message' => 'Mot de passe réinitialisé. Vous pouvez vous connecter.'];
    }
}
