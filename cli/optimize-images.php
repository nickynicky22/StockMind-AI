<?php
declare(strict_types=1);

/** Seuil d'opacité (alpha GD : 0 opaque, 127 transparent). En dessous, le pixel est du bruit ignoré. */
const IMAGE_ALPHA_CUTOFF = 120;

/**
 * StockMind AI — optimisation des illustrations et des logos.
 *
 * Transforme des sources PNG / JPEG / WebP en WebP prioritaire + PNG de repli,
 * redimensionne, nettoie les pixels transparents (dont le RGB caché sous alpha 0)
 * et détoure les marges inutiles.
 *
 * Usage :
 *   php cli/optimize-images.php --src=storage/asset-sources/lot2 --out=public/assets/img/illustrations
 *   php cli/optimize-images.php --src=storage/asset-sources/lot2/colis-loupe.png \
 *       --out=public/assets/img/illustrations --name=etat-vide-recherche --profile=empty --trim --white
 *
 * Options :
 *   --src=chemin         Fichier ou dossier source (défaut : storage/asset-sources)
 *   --out=dossier        Dossier de sortie (défaut : public/assets/img/illustrations)
 *   --profile=nom        illustration (1200×900, q82) | empty (480×360, q84)
 *                        | brand (1024×1024, q90) | doc (1600×1200, q82)
 *   --max=largeur        Largeur maximale en pixels (remplace le profil)
 *   --max-height=hauteur Hauteur maximale en pixels (remplace le profil)
 *   --quality=82         Qualité WebP de 1 à 100 (remplace le profil)
 *   --trim               Détoure les marges transparentes ou de couleur unie
 *   --trim-padding=24    Marge conservée autour du contenu après détourage (px source)
 *   --white              Aplatit sur fond blanc (supprime la transparence)
 *   --name=nom           Nom de sortie, sans extension (fichier source unique uniquement)
 *   --no-png             N'écrit pas le PNG de repli (WebP seulement)
 *   --help               Affiche cette aide
 *
 * Le PNG de repli est écrit par défaut. Les SVG ne sont pas convertis : ils
 * restent la source vectorielle de référence.
 */

function usage(): never
{
    $help = <<<'TXT'
StockMind AI — optimisation des images (WebP + PNG de repli)

Usage :
  php cli/optimize-images.php --src=chemin --out=dossier [options]

Options :
  --src=chemin          Fichier ou dossier source (défaut : storage/asset-sources)
  --out=dossier         Dossier de sortie (défaut : public/assets/img/illustrations)
  --profile=nom         illustration | empty | brand | doc
  --max=largeur         Largeur maximale en pixels
  --max-height=hauteur  Hauteur maximale en pixels
  --quality=82          Qualité WebP (1 à 100)
  --trim                Détoure les marges transparentes ou unies
  --trim-padding=24     Marge conservée après détourage (px source)
  --white               Aplatit sur fond blanc (sans transparence)
  --name=nom            Nom de sortie (fichier source unique uniquement)
  --no-png              Pas de PNG de repli
  --help                Affiche cette aide

Exemples :
  php cli/optimize-images.php --src=storage/asset-sources/lot2 --out=public/assets/img/illustrations --trim
  php cli/optimize-images.php --src=storage/asset-sources/lot2/erreur-reseau.png --name=erreur-reseau --profile=empty --trim
TXT;
    fwrite(STDOUT, $help . "\n");
    exit(0);
}

/**
 * Chemin absolu Windows/POSIX à partir d'un chemin relatif au projet.
 */
function resolvePath(string $path, string $projectRoot): string
{
    $path = str_replace('\\', '/', $path);
    if (str_starts_with($path, '/') || preg_match('#^[A-Za-z]:/#', $path) === 1) {
        return rtrim($path, '/');
    }
    return rtrim(str_replace('\\', '/', $projectRoot), '/') . '/' . ltrim($path, '/');
}

/**
 * Charge une image raster en truecolor avec alpha préservé.
 */
function loadRaster(string $file): GdImage
{
    $info = @getimagesize($file);
    if ($info === false) {
        throw new RuntimeException('Image illisible ou format non reconnu.');
    }

    $image = match ($info[2]) {
        IMAGETYPE_PNG => @imagecreatefrompng($file),
        IMAGETYPE_JPEG => @imagecreatefromjpeg($file),
        IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($file) : false,
        default => false,
    };

    if (!$image instanceof GdImage) {
        throw new RuntimeException('Format non pris en charge (PNG, JPEG ou WebP attendu).');
    }

    if (!imageistruecolor($image)) {
        imagepalettetotruecolor($image);
    }
    imagealphablending($image, false);
    imagesavealpha($image, true);

    return $image;
}

/**
 * Empaquette une couleur ARGB au format GD (alpha 0 = opaque, 127 = transparent).
 */
function packArgb(int $alpha, int $red, int $green, int $blue): int
{
    $alpha = max(0, min(127, $alpha));
    $red   = max(0, min(255, $red));
    $green = max(0, min(255, $green));
    $blue  = max(0, min(255, $blue));

    return ($alpha << 24) | ($red << 16) | ($green << 8) | $blue;
}

/**
 * Détecte la présence de transparence par les quatre coins.
 */
function hasTransparentPixels(GdImage $image): bool
{
    $width  = imagesx($image);
    $height = imagesy($image);
    foreach ([[0, 0], [$width - 1, 0], [0, $height - 1], [$width - 1, $height - 1]] as [$x, $y]) {
        $color = imagecolorat($image, $x, $y);
        if ((($color >> 24) & 0x7F) >= IMAGE_ALPHA_CUTOFF) {
            return true;
        }
    }

    return false;
}

/**
 * Remplace le RGB caché des pixels transparents (bruit gris) par la couleur
 * des voisins opaques, ou par du blanc loin des contours. L'alpha reste 127.
 */
function cleanTransparentPixels(GdImage $image): void
{
    $width  = imagesx($image);
    $height = imagesy($image);
    $white  = packArgb(127, 255, 255, 255);

    $readRow = static function (int $y) use ($image, $width): array {
        $row = [];
        for ($x = 0; $x < $width; $x++) {
            $row[$x] = imagecolorat($image, $x, $y);
        }
        return $row;
    };

    $previous = null;
    $current  = $height > 0 ? $readRow(0) : [];
    $next     = $height > 1 ? $readRow(1) : null;

    for ($y = 0; $y < $height; $y++) {
        for ($x = 0; $x < $width; $x++) {
            $color = $current[$x];
            if ((($color >> 24) & 0x7F) < IMAGE_ALPHA_CUTOFF) {
                continue;
            }

            $sumR = 0;
            $sumG = 0;
            $sumB = 0;
            $count = 0;

            $x0 = max(0, $x - 1);
            $x1 = min($width - 1, $x + 1);
            foreach ([[$previous, $y - 1], [$current, $y], [$next, $y + 1]] as [$row, $rowY]) {
                if ($row === null) {
                    continue;
                }
                for ($nx = $x0; $nx <= $x1; $nx++) {
                    if ($rowY === $y && $nx === $x) {
                        continue;
                    }
                    $neighbor = $row[$nx];
                    if ((($neighbor >> 24) & 0x7F) >= IMAGE_ALPHA_CUTOFF) {
                        continue;
                    }
                    $sumR += ($neighbor >> 16) & 0xFF;
                    $sumG += ($neighbor >> 8) & 0xFF;
                    $sumB += $neighbor & 0xFF;
                    $count++;
                }
            }

            $replacement = $count > 0
                ? packArgb(127, (int) round($sumR / $count), (int) round($sumG / $count), (int) round($sumB / $count))
                : $white;
            imagesetpixel($image, $x, $y, $replacement);
        }

        $previous = $current;
        $current  = $next ?? $current;
        $next     = $y + 2 < $height ? $readRow($y + 2) : null;
    }
}

/**
 * Boîte englobante du contenu utile : alpha < 127, ou écart à la couleur de fond.
 *
 * @return array{0:int,1:int,2:int,3:int}|null [minX, minY, maxX, maxY]
 */
function contentBox(GdImage $image, bool $transparent): ?array
{
    $width  = imagesx($image);
    $height = imagesy($image);

    $bgR = 255;
    $bgG = 255;
    $bgB = 255;

    if ($transparent) {
        $isContent = static fn (int $color): bool => (($color >> 24) & 0x7F) < IMAGE_ALPHA_CUTOFF;
    } else {
        $corners = [
            imagecolorat($image, 0, 0),
            imagecolorat($image, $width - 1, 0),
            imagecolorat($image, 0, $height - 1),
            imagecolorat($image, $width - 1, $height - 1),
        ];
        foreach ($corners as $corner) {
            $bgR += ($corner >> 16) & 0xFF;
            $bgG += ($corner >> 8) & 0xFF;
            $bgB += $corner & 0xFF;
        }
        $bgR = (int) round($bgR / 5);
        $bgG = (int) round($bgG / 5);
        $bgB = (int) round($bgB / 5);

        $isContent = static function (int $color) use ($bgR, $bgG, $bgB): bool {
            $dr = abs((($color >> 16) & 0xFF) - $bgR);
            $dg = abs((($color >> 8) & 0xFF) - $bgG);
            $db = abs(($color & 0xFF) - $bgB);
            return max($dr, $dg, $db) > 18;
        };
    }

    $minX = $width;
    $minY = $height;
    $maxX = -1;
    $maxY = -1;

    for ($y = 0; $y < $height; $y++) {
        for ($x = 0; $x < $width; $x++) {
            if (!$isContent(imagecolorat($image, $x, $y))) {
                continue;
            }
            if ($x < $minX) {
                $minX = $x;
            }
            if ($y < $minY) {
                $minY = $y;
            }
            if ($x > $maxX) {
                $maxX = $x;
            }
            if ($y > $maxY) {
                $maxY = $y;
            }
        }
    }

    return $maxX < 0 ? null : [$minX, $minY, $maxX, $maxY];
}

/**
 * Recadre une région sans changer l'échelle.
 */
function cropRegion(GdImage $image, int $x, int $y, int $width, int $height): GdImage
{
    $crop = imagecreatetruecolor($width, $height);
    imagealphablending($crop, false);
    imagesavealpha($crop, true);
    imagefill($crop, 0, 0, packArgb(127, 255, 255, 255));
    imagecopyresampled($crop, $image, 0, 0, $x, $y, $width, $height, $width, $height);

    return $crop;
}

/**
 * Redimensionne avec transparence conservée.
 */
function resizeImage(GdImage $image, int $width, int $height): GdImage
{
    $resized = imagecreatetruecolor($width, $height);
    imagealphablending($resized, false);
    imagesavealpha($resized, true);
    imagefill($resized, 0, 0, packArgb(127, 255, 255, 255));
    imagecopyresampled($resized, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));

    return $resized;
}

/**
 * Aplatit l'image sur fond blanc opaque (sans transparence).
 */
function flattenOnWhite(GdImage $image): GdImage
{
    $width  = imagesx($image);
    $height = imagesy($image);
    $flat   = imagecreatetruecolor($width, $height);
    imagealphablending($flat, false);
    imagesavealpha($flat, false);

    for ($y = 0; $y < $height; $y++) {
        for ($x = 0; $x < $width; $x++) {
            $color = imagecolorat($image, $x, $y);
            $alpha = ($color >> 24) & 0x7F;
            $factor = 1 - ($alpha / 127);

            $red   = (int) round((($color >> 16) & 0xFF) * $factor + 255 * (1 - $factor));
            $green = (int) round((($color >> 8) & 0xFF) * $factor + 255 * (1 - $factor));
            $blue  = (int) round(($color & 0xFF) * $factor + 255 * (1 - $factor));

            imagesetpixel($flat, $x, $y, packArgb(0, $red, $green, $blue));
        }
    }

    return $flat;
}

/**
 * Nom de fichier web propre (minuscules, tirets, sans suffixe « source »).
 */
function slugify(string $name): string
{
    $name = (string) preg_replace('/[-_ ]?source$/i', '', $name);
    if (function_exists('iconv')) {
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT', $name);
        if ($converted !== false) {
            $name = $converted;
        }
    }
    $name = strtolower($name);
    $name = (string) preg_replace('/[^a-z0-9]+/', '-', $name);
    $name = trim($name, '-');

    return $name !== '' ? $name : 'image';
}

// ---------------------------------------------------------------------------
//  Options
// ---------------------------------------------------------------------------

$projectRoot = dirname(__DIR__);

if (!extension_loaded('gd') || !function_exists('imagewebp')) {
    fwrite(STDERR, "Extension PHP GD avec support WebP requise.\n");
    exit(1);
}

$profiles = [
    'illustration' => ['maxWidth' => 1200, 'maxHeight' => 900,  'quality' => 82],
    'empty'        => ['maxWidth' => 480,  'maxHeight' => 360,  'quality' => 84],
    'brand'        => ['maxWidth' => 1024, 'maxHeight' => 1024, 'quality' => 90],
    'doc'          => ['maxWidth' => 1600, 'maxHeight' => 1200, 'quality' => 82],
];

$options = [
    'src'          => 'storage/asset-sources',
    'out'          => 'public/assets/img/illustrations',
    'profile'      => 'illustration',
    'max'          => null,
    'max-height'   => null,
    'quality'      => null,
    'trim'         => false,
    'trim-padding' => '24',
    'white'        => false,
    'name'         => null,
    'no-png'       => false,
];

foreach (array_slice($argv ?? [], 1) as $argument) {
    if ($argument === '--help' || $argument === '-h') {
        usage();
    }
    if ($argument === '--trim') {
        $options['trim'] = true;
        continue;
    }
    if ($argument === '--white') {
        $options['white'] = true;
        continue;
    }
    if ($argument === '--no-png') {
        $options['no-png'] = true;
        continue;
    }
    if (!str_starts_with($argument, '--') || !str_contains($argument, '=')) {
        fwrite(STDERR, "Option inconnue : {$argument}\n");
        exit(1);
    }

    [$key, $value] = explode('=', substr($argument, 2), 2);
    if (!array_key_exists($key, $options)) {
        fwrite(STDERR, "Option inconnue : --{$key}\n");
        exit(1);
    }
    $options[$key] = $value;
}

$profileName = (string) $options['profile'];
if (!isset($profiles[$profileName])) {
    fwrite(STDERR, "Profil inconnu : {$profileName} (illustration, empty, brand, doc)\n");
    exit(1);
}
$profile     = $profiles[$profileName];
$maxWidth    = (int) ($options['max'] !== null ? $options['max'] : $profile['maxWidth']);
$maxHeight   = (int) ($options['max-height'] !== null ? $options['max-height'] : $profile['maxHeight']);
$quality     = (int) ($options['quality'] !== null ? $options['quality'] : $profile['quality']);
$quality     = max(1, min(100, $quality));
$trim        = (bool) $options['trim'];
$trimPadding = max(0, (int) $options['trim-padding']);
$flatten     = (bool) $options['white'];
$noPng       = (bool) $options['no-png'];
$forcedName  = $options['name'] !== null ? slugify((string) $options['name']) : null;

if ($maxWidth < 1 || $maxHeight < 1) {
    fwrite(STDERR, "Dimensions maximales invalides.\n");
    exit(1);
}

// ---------------------------------------------------------------------------
//  Sources
// ---------------------------------------------------------------------------

$srcPath = resolvePath((string) $options['src'], $projectRoot);
$outPath = resolvePath((string) $options['out'], $projectRoot);

if (is_file($srcPath)) {
    $sources = [$srcPath];
} elseif (is_dir($srcPath)) {
    if ($forcedName !== null) {
        fwrite(STDERR, "--name ne s'utilise qu'avec un fichier source unique.\n");
        exit(1);
    }
    $sources = [];
    foreach (scandir($srcPath) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..' || str_starts_with($entry, '.')) {
            continue;
        }
        $full = $srcPath . '/' . $entry;
        if (is_file($full)) {
            $sources[] = $full;
        }
    }
    sort($sources);
} else {
    fwrite(STDERR, "Source introuvable : {$srcPath}\n");
    exit(1);
}

if ($sources === []) {
    fwrite(STDERR, "Aucune source dans {$srcPath}\n");
    exit(1);
}

if (!is_dir($outPath) && !mkdir($outPath, 0775, true) && !is_dir($outPath)) {
    fwrite(STDERR, "Impossible de créer le dossier de sortie : {$outPath}\n");
    exit(1);
}

// ---------------------------------------------------------------------------
//  Traitement
// ---------------------------------------------------------------------------

$processed = 0;
$skipped   = 0;
$failures  = 0;

foreach ($sources as $source) {
    $extension = strtolower((string) pathinfo($source, PATHINFO_EXTENSION));

    if ($extension === 'svg') {
        echo sprintf("  [SVG] %s — non converti (source vectorielle)\n", basename($source));
        $skipped++;
        continue;
    }
    if (!in_array($extension, ['png', 'jpg', 'jpeg', 'webp'], true)) {
        echo sprintf("  [IGNORÉ] %s — format non pris en charge\n", basename($source));
        $skipped++;
        continue;
    }

    try {
        $image       = loadRaster($source);
        $transparent = hasTransparentPixels($image);
        if ($transparent) {
            cleanTransparentPixels($image);
        }

        if ($trim) {
            $box = contentBox($image, $transparent);
            if ($box !== null) {
                [$minX, $minY, $maxX, $maxY] = $box;
                $x1 = max(0, $minX - $trimPadding);
                $y1 = max(0, $minY - $trimPadding);
                $x2 = min(imagesx($image) - 1, $maxX + $trimPadding);
                $y2 = min(imagesy($image) - 1, $maxY + $trimPadding);
                $image = cropRegion($image, $x1, $y1, $x2 - $x1 + 1, $y2 - $y1 + 1);
            }
        }

        $srcWidth  = imagesx($image);
        $srcHeight = imagesy($image);
        $ratio     = min(1.0, $maxWidth / $srcWidth, $maxHeight / $srcHeight);
        $targetW   = max(1, (int) round($srcWidth * $ratio));
        $targetH   = max(1, (int) round($srcHeight * $ratio));

        $output = resizeImage($image, $targetW, $targetH);
        if ($flatten) {
            $output = flattenOnWhite($output);
        } else {
            imagesavealpha($output, true);
        }

        $baseName = $forcedName ?? slugify((string) pathinfo($source, PATHINFO_FILENAME));
        $webpPath = $outPath . '/' . $baseName . '.webp';
        $pngPath  = $outPath . '/' . $baseName . '.png';

        if (!imagewebp($output, $webpPath, $quality)) {
            throw new RuntimeException("Écriture WebP impossible : {$webpPath}");
        }

        $pngSize = 0;
        if (!$noPng) {
            if (!imagepng($output, $pngPath, 9)) {
                throw new RuntimeException("Écriture PNG impossible : {$pngPath}");
            }
            $pngSize = (int) filesize($pngPath);
        }

        $webpSize = (int) filesize($webpPath);
        $originalSize = (int) filesize($source);
        $gain = $originalSize > 0 ? round((1 - $webpSize / $originalSize) * 100) : 0;

        printf(
            "  [OK] %s → %s  %d×%d  WebP %s Ko (%d %%)%s\n",
            basename($source),
            $baseName,
            $targetW,
            $targetH,
            number_format($webpSize / 1024, 1, ',', ' '),
            (int) $gain,
            $noPng ? '' : '  PNG ' . number_format($pngSize / 1024, 1, ',', ' ') . ' Ko'
        );
        $processed++;
    } catch (Throwable $exception) {
        fwrite(STDERR, sprintf("  [ÉCHEC] %s — %s\n", basename($source), $exception->getMessage()));
        $failures++;
    }
}

echo "\n";
printf("Traités : %d · ignorés : %d · échecs : %d\n", $processed, $skipped, $failures);
exit($failures > 0 ? 1 : 0);
