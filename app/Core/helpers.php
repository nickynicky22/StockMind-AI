<?php
declare(strict_types=1);

use App\Core\Config;
use App\Core\Database;

if (!function_exists('e')) {
    /**
     * Échappe une valeur destinée au HTML (protection XSS en sortie).
     */
    function e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('currency_label')) {
    /** Libellé court de la devise (FCFA pour le franc CFA). */
    function currency_label(?string $currency = null): string
    {
        $code = strtoupper($currency ?? Config::string('DEFAULT_CURRENCY', 'XOF'));

        return match ($code) {
            'XOF' => 'FCFA',
            'EUR' => '€',
            'USD' => '$',
            default => $code,
        };
    }
}

if (!function_exists('money')) {
    /** Formate un montant selon la devise configurée (sans décimales en FCFA). */
    function money(float|int|string|null $amount, ?string $currency = null, ?int $decimals = null): string
    {
        $currency = $currency ?? Config::string('DEFAULT_CURRENCY', 'XOF');
        $code     = strtoupper($currency);
        $decimals ??= $code === 'XOF' ? 0 : 2;
        $value    = number_format((float) $amount, $decimals, ',', ' ');

        return match ($code) {
            'EUR' => $value . ' €',
            'USD' => '$' . $value,
            'XOF' => $value . ' FCFA',
            default => $value . ' ' . $currency,
        };
    }
}

if (!function_exists('money_compact')) {
    /** Formate un montant en abrégé (M, Md) pour les cartes KPI. */
    function money_compact(float|int|string|null $amount, ?string $currency = null, bool $withCurrency = true): string
    {
        $value = (float) $amount;
        $abs   = abs($value);
        $unit  = currency_label($currency);
        $suffix = $withCurrency ? ' ' . $unit : '';

        if ($abs >= 1_000_000_000) {
            return number_format($value / 1_000_000_000, 2, ',', ' ') . ' Md' . $suffix;
        }
        if ($abs >= 1_000_000) {
            return number_format($value / 1_000_000, 1, ',', ' ') . ' M' . $suffix;
        }

        return $withCurrency ? money($value, $currency) : number_format($value, 0, ',', ' ');
    }
}

if (!function_exists('qty')) {
    /** Formate une quantité : décimales affichées seulement si nécessaire. */
    function qty(float|int|string|null $quantity, int $maxDecimals = 3): string
    {
        $value = (float) $quantity;
        $formatted = rtrim(rtrim(number_format($value, $maxDecimals, ',', ' '), '0'), ',');
        return $formatted === '' ? '0' : $formatted;
    }
}

if (!function_exists('percent')) {
    function percent(float|int|string|null $value, int $decimals = 1): string
    {
        return number_format((float) $value, $decimals, ',', ' ') . ' %';
    }
}

if (!function_exists('uuid')) {
    /** Génère un identifiant unique version 4. */
    function uuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
}

if (!function_exists('now')) {
    function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }
}

if (!function_exists('today')) {
    function today(): string
    {
        return gmdate('Y-m-d');
    }
}

if (!function_exists('dt')) {
    /** Formate une date/heure pour l'affichage francophone. */
    function dt(?string $datetime, bool $withTime = true): string
    {
        if ($datetime === null || $datetime === '' || str_starts_with($datetime, '0000')) {
            return '—';
        }
        $ts = strtotime($datetime);
        if ($ts === false) {
            return '—';
        }
        return date($withTime ? 'd/m/Y H:i' : 'd/m/Y', $ts);
    }
}

if (!function_exists('humanize')) {
    /** Traduit un code technique en libellé lisible. */
    function humanize(?string $code): string
    {
        if ($code === null || $code === '') {
            return '—';
        }
        $map = [
            'DRAFT' => 'Brouillon', 'PENDING' => 'En attente', 'PENDING_APPROVAL' => 'À valider',
            'SUBMITTED' => 'Soumise', 'APPROVED' => 'Approuvée', 'REJECTED' => 'Rejetée',
            'CONVERTED' => 'Convertie', 'CANCELLED' => 'Annulée', 'CLOSED' => 'Clôturée',
            'SENT' => 'Envoyée', 'ACKNOWLEDGED' => 'Confirmée', 'PARTIALLY_RECEIVED' => 'Partiellement reçue',
            'RECEIVED' => 'Reçue', 'DISPUTED' => 'Litige', 'CONFIRMED' => 'Confirmée',
            'RESERVED' => 'Réservée', 'PARTIALLY_RESERVED' => 'Partiellement réservée',
            'PICKING' => 'En préparation', 'PACKING' => 'En colisage', 'READY_TO_SHIP' => 'Prête à expédier',
            'SHIPPED' => 'Expédiée', 'DELIVERED' => 'Livrée', 'PARTIALLY_DELIVERED' => 'Partiellement livrée',
            'INVOICED' => 'Facturée', 'ON_HOLD' => 'Suspendue', 'RETURNED' => 'Retournée',
            'OPEN' => 'Ouverte', 'IN_PROGRESS' => 'En cours', 'COMPLETED' => 'Terminée',
            'ASSIGNED' => 'Assignée', 'BLOCKED' => 'Bloquée', 'PARTIAL' => 'Partiel',
            'VALIDATED' => 'Validé', 'COUNTED' => 'Compté', 'REVIEW' => 'En revue',
            'IN_TRANSIT' => 'En transit', 'RESOLVED' => 'Résolue', 'DISMISSED' => 'Ignorée',
            'NEW' => 'Nouvelle', 'VIEWED' => 'Consultée', 'ACCEPTED' => 'Acceptée',
            'EXECUTED' => 'Exécutée', 'EXPIRED' => 'Expirée', 'FAILED' => 'Échec',
            'CRITICAL' => 'Critique', 'HIGH' => 'Élevée', 'MEDIUM' => 'Moyenne',
            'LOW' => 'Faible', 'INFO' => 'Information', 'NORMAL' => 'Normale', 'URGENT' => 'Urgente',
            'ACTIVE' => 'Actif', 'INACTIVE' => 'Inactif', 'SUSPENDED' => 'Suspendu',
            'QUALITY_CONTROL' => 'Contrôle qualité', 'RESTOCK' => 'Remise en stock',
            'SCRAP' => 'Destruction', 'REPLACEMENT' => 'Remplacement', 'REPAIR' => 'Réparation',
            'CREDIT_NOTE' => 'Avoir', 'AVAILABLE' => 'Disponible', 'QUARANTINE' => 'Quarantaine',
            'CONSUMED' => 'Consommé', 'GOODS' => 'Marchandise', 'RAW_MATERIAL' => 'Matière première',
            'IN_STOCK' => 'En stock', 'SCRAPPED' => 'Rebut', 'LOST' => 'Perdu',
            'TERMINATED' => 'Résilié', 'CUSTOMER' => 'Client', 'SUPPLIER' => 'Fournisseur',
            'CONSUMABLE' => 'Consommable', 'SERVICE' => 'Service', 'PACKAGING' => 'Emballage',
        ];
        return $map[$code] ?? ucfirst(strtolower(str_replace('_', ' ', $code)));
    }
}

if (!function_exists('severity_class')) {
    /** Classe CSS associée à un niveau de sévérité. */
    function severity_class(?string $severity): string
    {
        return match (strtoupper((string) $severity)) {
            'CRITICAL' => 'sev-critical',
            'HIGH', 'ERROR' => 'sev-high',
            'MEDIUM', 'WARNING' => 'sev-medium',
            'LOW' => 'sev-low',
            default => 'sev-info',
        };
    }
}

if (!function_exists('status_class')) {
    /** Classe CSS associée à un statut métier. */
    function status_class(?string $status): string
    {
        return match (strtoupper((string) $status)) {
            'COMPLETED', 'RECEIVED', 'DELIVERED', 'VALIDATED', 'APPROVED', 'RESOLVED', 'CLOSED',
            'ACCEPTED', 'EXECUTED', 'ACTIVE' => 'st-success',
            'CANCELLED', 'REJECTED', 'BLOCKED', 'FAILED', 'EXPIRED', 'SCRAP' => 'st-danger',
            'PENDING', 'DRAFT', 'PENDING_APPROVAL', 'SUBMITTED', 'ON_HOLD', 'IN_PROGRESS',
            'PICKING', 'PACKING' => 'st-warning',
            'SHIPPED', 'IN_TRANSIT', 'SENT', 'CONFIRMED', 'RESERVED' => 'st-info',
            default => 'st-neutral',
        };
    }
}

if (!function_exists('pct_of')) {
    /** Pourcentage d'une partie sur un total, protégé contre la division par zéro. */
    function pct_of(float $part, float $total, int $decimals = 1): float
    {
        return $total == 0.0 ? 0.0 : round($part / $total * 100, $decimals);
    }
}

if (!function_exists('safe_divide')) {
    function safe_divide(float|int $numerator, float|int $denominator, float $fallback = 0.0): float
    {
        return $denominator == 0 ? $fallback : $numerator / $denominator;
    }
}
