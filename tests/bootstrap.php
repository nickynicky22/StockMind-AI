<?php
declare(strict_types=1);

/**
 * Amorçage de la suite PHPUnit.
 *
 * - charge l'autoload Composer (classes App\ + fonctions utilitaires) ;
 * - charge la configuration depuis .env, sans ouvrir de session ni démarrer
 *   l'application : les tests unitaires ne doivent dépendre ni du réseau ni
 *   d'un serveur web.
 */

$base = dirname(__DIR__);

if (!defined('STOCKMIND_BASE_PATH')) {
    define('STOCKMIND_BASE_PATH', $base);
}

require $base . '/vendor/autoload.php';

// STOCKMIND_ENV_FILE permet d'exécuter la suite sur une base isolée (par
// exemple un script SQL importé dans un autre SGBD) sans toucher au .env.
$envFile = getenv('STOCKMIND_ENV_FILE');
App\Core\Config::load(is_string($envFile) && $envFile !== '' ? $envFile : $base . '/.env');

if (!function_exists('stockmind_test_base')) {
    /** Chemin absolu d'un fichier du projet, pour les tests. */
    function stockmind_test_base(string $chemin = ''): string
    {
        return STOCKMIND_BASE_PATH . ($chemin === '' ? '' : '/' . ltrim($chemin, '/'));
    }
}
