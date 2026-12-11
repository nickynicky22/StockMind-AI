<?php
declare(strict_types=1);

/**
 * Générateur de sprite d'icônes.
 *
 * Usage :
 *   php cli/build-icons.php
 *
 * Lit les fichiers SVG de public/assets/icons/src/ et produit
 * public/assets/icons/sprite.svg, un sprite unique de type
 * <symbol id="i-<nom>" viewBox="0 0 24 24">.
 *
 * Pourquoi un sprite local plutôt qu'un CDN ou un appel réseau à l'exécution :
 *   - l'application fonctionne hors ligne (installation WAMP64 locale) ;
 *   - aucun décalage de rendu : les icônes sont prêtes avec la page ;
 *   - une seule requête HTTP pour l'ensemble du jeu d'icônes ;
 *   - la version des icônes est figée dans le dépôt, donc reproductible.
 *
 * Le script est idempotent : relancer la commande régénère un sprite
 * strictement identique tant que les sources n'ont pas changé.
 */

$basePath = dirname(__DIR__);
$srcDir   = $basePath . '/public/assets/icons/src';
$outFile  = $basePath . '/public/assets/icons/sprite.svg';

if (!is_dir($srcDir)) {
    fwrite(STDERR, "Dossier source introuvable : {$srcDir}\n");
    exit(1);
}

$files = glob($srcDir . '/*.svg') ?: [];
sort($files);

if ($files === []) {
    fwrite(STDERR, "Aucun fichier SVG dans {$srcDir}\n");
    exit(1);
}

$symbols = [];
$usedIds = [];
$errors  = [];

foreach ($files as $file) {
    $name = basename($file, '.svg');

    // Les identifiants doivent être exploitables tels quels dans une URL :
    // on refuse tout ce qui n'est pas strictement alphanumérique ou tiret.
    if (preg_match('/^[a-z0-9][a-z0-9-]*$/', $name) !== 1) {
        $errors[] = "Nom de fichier invalide : {$name}.svg";
        continue;
    }

    $id = 'i-' . $name;
    if (isset($usedIds[$id])) {
        $errors[] = "Identifiant dupliqué : {$id}";
        continue;
    }

    $svg = (string) file_get_contents($file);

    // Extraction du contenu interne de <svg>…</svg>
    if (preg_match('#<svg\b[^>]*>(.*)</svg>#s', $svg, $matches) !== 1) {
        $errors[] = "Balise <svg> introuvable dans {$name}.svg";
        continue;
    }

    $inner = trim($matches[1]);
    if ($inner === '') {
        $errors[] = "Icône vide : {$name}.svg";
        continue;
    }

    // viewBox : conservé pour que l'icône s'adapte à toutes les tailles.
    $viewBox = '0 0 24 24';
    if (preg_match('/viewBox="([^"]+)"/', $svg, $vb) === 1) {
        $viewBox = $vb[1];
    }

    // Les attributs de tracé sont portés par le <symbol> : les icônes héritent
    // ainsi de la couleur du texte (currentColor) et d'une épaisseur constante.
    $symbols[] = sprintf(
        '  <symbol id="%s" viewBox="%s" fill="none" stroke="currentColor" '
        . 'stroke-width="2" stroke-linecap="round" stroke-linejoin="round">%s</symbol>',
        $id,
        $viewBox,
        $inner
    );

    $usedIds[$id] = true;
}

if ($errors !== []) {
    fwrite(STDERR, "Génération interrompue :\n  - " . implode("\n  - ", $errors) . "\n");
    exit(1);
}

$header = <<<'SVG'
<?xml version="1.0" encoding="UTF-8"?>
<!--
  StockMind AI — sprite d'icônes.
  Fichier généré par cli/build-icons.php. Ne pas modifier à la main.

  Source : Lucide Icons (https://lucide.dev) — licence ISC.
  Usage  : <svg class="icon"><use href="/assets/icons/sprite.svg#i-package"></use></svg>
-->
<svg xmlns="http://www.w3.org/2000/svg" style="display:none" aria-hidden="true">
SVG;

$content = $header . "\n" . implode("\n", $symbols) . "\n</svg>\n";

if (file_put_contents($outFile, $content) === false) {
    fwrite(STDERR, "Écriture impossible : {$outFile}\n");
    exit(1);
}

printf("Sprite généré : %s\n", $outFile);
printf("  icônes  : %d\n", count($symbols));
printf("  poids   : %s Ko\n", number_format(strlen($content) / 1024, 1, ',', ' '));
