<?php
declare(strict_types=1);

/**
 * StockMind AI — point d'entrée web.
 *
 * Toutes les requêtes (pages et API REST) passent par ce fichier unique.
 */

$app = require __DIR__ . '/../bootstrap/app.php';

$app->run();
