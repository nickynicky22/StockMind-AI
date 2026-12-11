<?php
declare(strict_types=1);

/**
 * Amorçage commun : autoloader, configuration, application.
 * Utilisé par public/index.php (web) et par cli/*.php (console).
 */

use App\Core\Application;

require_once __DIR__ . '/autoload.php';

$app = Application::boot(STOCKMIND_BASE_PATH);
$app->loadRoutes(STOCKMIND_BASE_PATH . '/app/routes.php');

return $app;
