<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Helper utilities for the application.
 */
final class Helper
{
    /**
     * Escape a string for safe HTML output.
     *
     * Utilise `htmlspecialchars` with ENT_QUOTES and UTF-8 encoding.
     *
     * @param string $value Raw string.
     * @return string Escaped string.
     */
    public static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
?>
