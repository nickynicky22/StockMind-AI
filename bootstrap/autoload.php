<?php
declare(strict_types=1);

/**
 * Autoloader PSR-4 minimaliste.
 *
 * La plateforme ne dépend d'aucun paquet Composer : ce fichier mappe le
 * namespace App\ sur le dossier app/ et suffit à charger l'ensemble du code.
 * Il constitue le point d'extension si des dépendances externes sont ajoutées
 * plus tard (il suffira alors de charger vendor/autoload.php en amont).
 */

const STOCKMIND_BASE_PATH = __DIR__ . '/..';

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $file     = STOCKMIND_BASE_PATH . '/app/' . str_replace('\\', '/', $relative) . '.php';

    if (is_file($file)) {
        require_once $file;
    }
});

// Chargement des fonctions utilitaires globales
require_once STOCKMIND_BASE_PATH . '/app/Core/helpers.php';
