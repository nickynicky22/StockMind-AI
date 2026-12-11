<?php
declare(strict_types=1);

/**
 * Serveur de développement — script routeur pour le serveur web intégré PHP.
 *
 * À n'utiliser QU'EN DÉVELOPPEMENT. En production, Apache sert l'application :
 * public/.htaccess confie les URL inconnues à public/index.php et laisse
 * Apache servir directement les fichiers existants.
 *
 * Le serveur intégré de PHP ne sait pas faire cette distinction lorsqu'un
 * script routeur lui est fourni : sans ce fichier, toute requête — y compris
 * /assets/css/tokens.css — aboutirait au contrôleur frontal et renverrait 404.
 *
 * Lancement (depuis la racine du projet) :
 *   php -S 127.0.0.1:8080 -t public cli/dev-server.php
 *
 * Le port et l'adresse sont volontairement explicites : la boucle locale
 * uniquement, jamais exposé sur le réseau.
 */

$documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? __DIR__ . '/../public');

if ($documentRoot === false) {
    http_response_code(500);
    echo 'Document root introuvable.';
    return true;
}

$uri  = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$path = urldecode($uri);

// Toute tentative de remontée de répertoire est refusée : le serveur de
// développement ne doit pas pouvoir lire en dehors de public/.
if (str_contains($path, '..') || str_contains($path, "\0")) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Requête invalide.';
    return true;
}

$target = $documentRoot . str_replace('/', DIRECTORY_SEPARATOR, $path);

// 1) Ressource statique existante : le serveur la sert elle-même.
//    Les fichiers .php ne sont jamais servis « tels quels » : ils passent
//    toujours par le contrôleur frontal, comme le ferait Apache.
if ($path !== '/' && is_file($target)) {
    $extension = strtolower((string) pathinfo($target, PATHINFO_EXTENSION));

    if ($extension !== 'php') {
        return false;
    }

    if (basename($target) !== 'index.php') {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Introuvable.';
        return true;
    }
}

// 2) Répertoire contenant une page d'accueil statique (ex. /dev/).
if (is_dir($target)) {
    $index = rtrim($target, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'index.html';
    if (is_file($index)) {
        return false;
    }
}

// 3) Tout le reste est traité par le contrôleur frontal de l'application.
require $documentRoot . DIRECTORY_SEPARATOR . 'index.php';

return true;
