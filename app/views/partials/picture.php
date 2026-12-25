<?php
/**
 * Image réutilisable — WebP prioritaire avec repli PNG/JPEG, ou SVG simple.
 *
 * Variables attendues :
 *   $src            chemin web de l'image de repli (obligatoire, ex. /assets/img/illustrations/etat-vide.png)
 *   $alt            texte alternatif (défaut '')
 *   $width, $height dimensions intrinsèques en pixels (recommandé, évite les sauts de mise en page)
 *   $class          classe CSS appliquée à <img>
 *   $loading        'lazy' (défaut) ou 'eager'
 *   $decoding       'async' (défaut) ou 'sync'
 *   $fetchpriority  'high', 'low' ou vide
 *   $sizes          attribut sizes pour les images responsives
 *   $ariaHidden     true pour une image purement décorative
 *   $webp           chemin WebP explicite (sinon dérivé de $src en remplaçant .png/.jpg par .webp)
 *
 * Le <picture> n'est produit que si le fichier .webp existe réellement à côté
 * du repli ; sinon l'image de repli est rendue directement. Un SVG est rendu
 * tel quel, sans conversion.
 */
$src = (string) ($src ?? '');
if ($src === '') {
    return;
}

$alt           = (string) ($alt ?? '');
$width         = isset($width) ? (int) $width : null;
$height        = isset($height) ? (int) $height : null;
$class         = trim((string) ($class ?? ''));
$loading       = (string) ($loading ?? 'lazy');
$decoding      = (string) ($decoding ?? 'async');
$fetchpriority = isset($fetchpriority) ? (string) $fetchpriority : '';
$sizes         = isset($sizes) ? (string) $sizes : '';
$ariaHidden    = !empty($ariaHidden);
$webp          = isset($webp) ? (string) $webp : '';

$isSvg = str_ends_with(strtolower($src), '.svg');
if (!$isSvg && $webp === '') {
    $webp = (string) preg_replace('/\.(png|jpe?g)$/i', '.webp', $src);
}

$webpAvailable = false;
if (!$isSvg && $webp !== '' && $webp !== $src) {
    $webpAvailable = defined('STOCKMIND_BASE_PATH')
        ? is_file(STOCKMIND_BASE_PATH . '/public/' . ltrim($webp, '/'))
        : true;
}

$imgAttributes = ' src="' . e($src) . '" alt="' . e($alt) . '"';
if ($class !== '') {
    $imgAttributes .= ' class="' . e($class) . '"';
}
if ($width !== null && $width > 0) {
    $imgAttributes .= ' width="' . $width . '"';
}
if ($height !== null && $height > 0) {
    $imgAttributes .= ' height="' . $height . '"';
}
if ($loading !== '') {
    $imgAttributes .= ' loading="' . e($loading) . '"';
}
if ($decoding !== '') {
    $imgAttributes .= ' decoding="' . e($decoding) . '"';
}
if ($fetchpriority !== '') {
    $imgAttributes .= ' fetchpriority="' . e($fetchpriority) . '"';
}
if ($ariaHidden) {
    $imgAttributes .= ' aria-hidden="true"';
}

$img = '<img' . $imgAttributes . '>';

if ($webpAvailable) {
    $sourceAttributes = ' type="image/webp" srcset="' . e($webp) . '"';
    if ($sizes !== '') {
        $sourceAttributes .= ' sizes="' . e($sizes) . '"';
    }
    echo '<picture class="img-picture"><source' . $sourceAttributes . '>' . $img . '</picture>';
    return;
}

echo $img;
