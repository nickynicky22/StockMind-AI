<?php
declare(strict_types=1);

namespace App\Core;

/**
 * ClientIp — adresse du client et détection HTTPS.
 *
 * Les en-têtes X-Forwarded-For, X-Real-IP et X-Forwarded-Proto sont fournis
 * par le client. Ils ne sont donc lus que si le client direct est un proxy
 * explicitement déclaré dans TRUSTED_PROXIES.
 */
final class ClientIp
{
    public static function fromServer(array $server): string
    {
        $remote = trim((string) ($server['REMOTE_ADDR'] ?? ''));

        if (!self::trustedProxy($remote)) {
            return $remote !== '' ? $remote : '0.0.0.0';
        }

        foreach (['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP'] as $header) {
            $value = $server[$header] ?? null;
            if (!is_string($value) || $value === '') {
                continue;
            }

            $chain = [];
            foreach (explode(',', $value) as $candidate) {
                $candidate = trim($candidate);
                if (filter_var($candidate, FILTER_VALIDATE_IP) !== false) {
                    $chain[] = $candidate;
                }
            }

            // Un proxy qui ajoute l'adresse réelle à droite ne doit pas laisser
            // un client préfixer une fausse adresse. On prend donc l'adresse
            // non fiable la plus à droite, puis la première si tout est fiable.
            for ($i = count($chain) - 1; $i >= 0; $i--) {
                if (!self::trustedProxy($chain[$i])) {
                    return $chain[$i];
                }
            }
            if ($chain !== []) {
                return $chain[0];
            }
        }

        return $remote !== '' ? $remote : '0.0.0.0';
    }

    public static function isSecure(array $server): bool
    {
        $https = $server['HTTPS'] ?? '';
        if (is_string($https) && $https !== '' && strtolower($https) !== 'off') {
            return true;
        }

        $remote = trim((string) ($server['REMOTE_ADDR'] ?? ''));
        if (self::trustedProxy($remote)) {
            $proto = strtolower(trim((string) ($server['HTTP_X_FORWARDED_PROTO'] ?? '')));
            return $proto === 'https';
        }

        return false;
    }

    private static function trustedProxy(string $remote): bool
    {
        if ($remote === '' || !Config::bool('TRUST_PROXY_HEADERS', false)) {
            return false;
        }

        $trusted = array_filter(array_map(
            'trim',
            explode(',', Config::string('TRUSTED_PROXIES', ''))
        ));

        return in_array($remote, $trusted, true);
    }
}
