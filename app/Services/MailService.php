<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Logger;

/**
 * MailService — envoi d'e-mails transactionnels.
 *
 * Deux pilotes sont supportés :
 *   - log  (défaut) : écrit un fichier .eml dans storage/logs/mail/ ;
 *   - mail          : délègue à la fonction mail() du serveur.
 *
 * Aucun secret n'est journalisé. Le corps du message n'apparaît pas dans le
 * journal applicatif : il reste uniquement dans le fichier .eml local.
 */
final class MailService
{
    public static function send(string $to, string $subject, string $body): bool
    {
        $to = trim($to);
        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            Logger::warning('Adresse e-mail destinataire invalide', ['to' => $to]);
            return false;
        }

        $from = trim(Config::string('MAIL_FROM', 'no-reply@stockmind.local'));
        if (filter_var($from, FILTER_VALIDATE_EMAIL) === false) {
            $from = 'no-reply@stockmind.local';
        }
        $fromName = trim(Config::string('MAIL_FROM_NAME', 'StockMind AI'));
        $subject  = trim(str_replace(["\r", "\n"], ' ', $subject));
        $driver   = strtolower(trim(Config::string('MAIL_DRIVER', 'log')));

        if ($driver === 'mail') {
            $headers = [
                'From: ' . self::encodeName($fromName) . " <{$from}>",
                'MIME-Version: 1.0',
                'Content-Type: text/plain; charset=UTF-8',
                'Content-Transfer-Encoding: 8bit',
            ];
            $ok = @mail($to, self::encodeSubject($subject), $body, implode("\r\n", $headers));
            Logger::info($ok ? 'E-mail remis au serveur local' : 'Échec de remise au serveur local', [
                'to' => $to,
                'subject' => $subject,
            ]);
            return $ok;
        }

        $dir = dirname(__DIR__, 2) . '/storage/logs/mail';
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            Logger::error('Dossier de messagerie inaccessible', ['dir' => $dir]);
            return false;
        }

        $file = $dir . '/' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.eml';
        $content = implode("\r\n", [
            'To: ' . $to,
            'From: ' . self::encodeName($fromName) . " <{$from}>",
            'Subject: ' . self::encodeSubject($subject),
            'Date: ' . date(DATE_RFC2822),
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
            '',
            $body,
        ]);

        $ok = @file_put_contents($file, $content, LOCK_EX) !== false;
        Logger::info($ok ? 'E-mail enregistré sur disque (pilote log)' : 'Échec d’écriture de l’e-mail', [
            'to' => $to,
            'subject' => $subject,
            'file' => $ok ? basename($file) : null,
        ]);

        return $ok;
    }

    /** Encode un nom d'affichage contenant des accents. */
    private static function encodeName(string $name): string
    {
        $name = trim(str_replace(["\r", "\n", '"'], '', $name));
        return $name === '' ? '' : '=?UTF-8?B?' . base64_encode($name) . '?=';
    }

    /** Encode le sujet en RFC 2047 pour préserver les accents. */
    private static function encodeSubject(string $subject): string
    {
        return '=?UTF-8?B?' . base64_encode($subject) . '?=';
    }
}
