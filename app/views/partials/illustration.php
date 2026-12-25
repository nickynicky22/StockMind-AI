<?php
/**
 * Illustration de l'application — enveloppe de partials/picture.php.
 *
 * Variables attendues :
 *   $illu             nom du visuel (sans extension), ex. 'etat-vide-recherche'
 *   $illuAlt          texte alternatif (défaut '' ; laisser vide pour le décor)
 *   $illuClass        classe CSS appliquée à <img>
 *   $illuLoading      'lazy' (défaut) ou 'eager'
 *   $illuFetchpriority 'high', 'low' ou vide
 *   $illuHidden       true (défaut) pour une image décorative (aria-hidden)
 */
$__illuMap = [
    'ia-pilotage' => [738, 622],
    'erreur-reseau' => [702, 532],
    'etat-vide-recherche' => [703, 532],
    'confirmation-succes' => [703, 532],
    'tableau-de-bord' => [703, 532],
    'livraison-commande' => [704, 532],
    'erreur-404' => [904, 532],
    'erreur-500' => [904, 533],
    'colis-atelier' => [702, 532],
    'mouvements-cycle' => [702, 533],
    'confirmation-valide' => [702, 532],
    'fiches-tiers' => [702, 532],
    'bandeau-graphique' => [704, 179],
    'etat-vide-ajout' => [464, 387],
    'bon-commande' => [490, 398],
    'entrees-sorties-stock' => [506, 323],
    'alerte-stock' => [657, 676],
    'confirmation-simple' => [408, 352],
    'accueil' => [1110, 527],
];

$__illuName = (string) ($illu ?? '');
if ($__illuName === '' || !isset($__illuMap[$__illuName])) {
    return;
}

$__illuArgs = [
    'src' => '/assets/img/illustrations/' . $__illuName . '.png',
    'alt' => (string) ($illuAlt ?? ''),
    'width' => $__illuMap[$__illuName][0],
    'height' => $__illuMap[$__illuName][1],
    'class' => (string) ($illuClass ?? ''),
    'loading' => (string) ($illuLoading ?? 'lazy'),
    'decoding' => 'async',
    'fetchpriority' => (string) ($illuFetchpriority ?? ''),
    'sizes' => '',
    'ariaHidden' => array_key_exists('illuHidden', get_defined_vars()) ? (bool) $illuHidden : true,
    'webp' => '',
];

(static function (array $vars): void {
    extract($vars, EXTR_SKIP);
    include __DIR__ . '/picture.php';
})($__illuArgs);
unset($__illuMap, $__illuName, $__illuArgs);
