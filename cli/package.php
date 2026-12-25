<?php
declare(strict_types=1);

/**
 * Crée l'archive livrable dist/stockmind-ai.zip et valide sa conformité.
 *
 * Usage :
 *   php cli/package.php                           Crée (ou remplace) dist/stockmind-ai.zip
 *   php cli/package.php --out=chemin/archive.zip  Écrit l'archive ailleurs
 *   php cli/package.php --check                   Vérifie l'archive existante
 *
 * Liste blanche stricte :
 *   - cli/ : uniquement les scripts d'administration et de test validés.
 *   - docs/ : uniquement la documentation officielle et l'archive de vérification.
 *
 * Contenu strictement exclu : .env, vendor/, dist/, .git/, .phpunit.cache/,
 * node_modules/, storage/logs|tmp|cache, scratch/, cookies (*cookie*, ck-*),
 * fichiers temporaires (tmp_*, *.tmp, *.log, *.swp, *.bak).
 */

$projectRoot = realpath(__DIR__ . '/..');
if ($projectRoot === false) {
    fwrite(STDERR, "Racine du projet introuvable.\n");
    exit(1);
}

$distDir = $projectRoot . DIRECTORY_SEPARATOR . 'dist';
$zipPath = $distDir . DIRECTORY_SEPARATOR . 'stockmind-ai.zip';
$check   = in_array('--check', $argv ?? [], true);

foreach ($argv ?? [] as $argument) {
    if (str_starts_with($argument, '--out=')) {
        $cible = substr($argument, 6);
        if ($cible !== '') {
            $zipPath = str_starts_with($cible, '/') || preg_match('#^[A-Za-z]:[\\\\/]#', $cible) === 1
                ? $cible
                : $projectRoot . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $cible);
            $distDir = dirname($zipPath);
        }
    }
}

/** Liste blanche stricte des fichiers autorisés dans cli/ */
$cliAutorise = [
    'cli/backup.php',
    'cli/build-icons.php',
    'cli/dev-server.php',
    'cli/optimize-images.php',
    'cli/e2e.php',
    'cli/export-sql.php',
    'cli/install.php',
    'cli/migrate.php',
    'cli/openapi.php',
    'cli/package.php',
    'cli/prepare_production.php',
    'cli/screens.php',
    'cli/smoke-test.php',
    'cli/test-perf.php',
    'cli/test-security.php',
    'cli/test-services.php',
];

/** Liste blanche stricte des fichiers autorisés dans docs/ */
$docsAutorise = [
    'docs/DEPLOYMENT.md',
    'docs/GUIDE.md',
    'docs/IA.md',
    'docs/INSTALLATION-CLIENT.md',
    'docs/INTERFACE.md',
    'docs/NEXT_STEPS.md',
    'docs/STATE.md',
    'docs/TEST-RESULTS.md',
    'docs/archive/FINAL_VERIFICATION.md',
    'docs/phase-1-validation/00-index.md',
    'docs/phase-1-validation/01-idee-et-probleme.md',
    'docs/phase-1-validation/02-analyse-utilisateurs.md',
    'docs/phase-1-validation/03-etude-de-marche.md',
    'docs/phase-1-validation/04-proposition-de-valeur.md',
    'docs/phase-1-validation/05-fonctionnalites-et-mvp.md',
    'docs/phase-1-validation/06-faisabilite.md',
    'docs/phase-1-validation/07-modele-economique.md',
    'docs/phase-1-validation/08-couts-et-delais.md',
    'docs/phase-1-validation/09-plan-de-validation.md',
];

/** Dossiers de documentation livrés en bloc (livrables de phase) */
$docsDossiersAutorises = [
    'docs/screenshots',
    'docs/phase-1-validation',
    'docs/phase-2-conception',
    'docs/phase-3-developpement',
    'docs/phase-4-securite-tests',
];

/** Fichiers obligatoires dans le livrable */
$fichiersObligatoires = [
    'public/index.php',
    'app/routes.php',
    'database/schema.sql',
    'database/stockmind_ai_production.sql',
    'database/stockmind_ai_demo.sql',
    'docs/INSTALLATION-CLIENT.md',
    'docs/GUIDE.md',
    'docs/DEPLOYMENT.md',
    'docs/TEST-RESULTS.md',
    '.env.example',
    '.env.production.example',
    'README.md',
];

/** Fichiers autorisés à la racine du livrable */
$racineAutorisee = [
    'README.md',
    'LICENSE',
    'composer.json',
    'composer.lock',
    'phpunit.xml',
    '.gitignore',
    '.env.example',
    '.env.production.example',
    '.env.testing.example',
    '.env.staging.example',
    '.editorconfig',
    '.gitattributes',
    '.prettierrc.json',
    '.prettierignore',
    'eslint.config.js',
    'package.json',
    'package-lock.json',
    'phpstan.neon',
    'phpstan-baseline.neon',
];

/** Motifs d'exclusion, appliqués au chemin relatif normalisé */
$exclusionsMotifs = [
    '#^\.env$#',                                      // secrets locaux
    '#^\.env\.(?!example$|production\.example$).+#', // autres variantes .env
    '#^vendor(/|$)#',
    '#^dist(/|$)#',
    '#^\.git(/|$)#',
    '#^stitch_stockmind_ai_design_system(/|$)#', // maquettes, non exécutées par l'application
    '#^\.freebuff(/|$)#',
    '#(^|/)\.phpunit\.cache(/|$)#',
    '#\.phpunit\.result\.cache$#',
    '#^node_modules(/|$)#',
    '#^storage/logs/.+#',
    '#^storage/backups/.+#',
    '#^storage/tmp(/|$)#',
    '#^storage/asset-sources(/|$)#',
    '#^storage/cache/.+#',
    '#(^|/)tmp[-_]#',
    '#\.tmp$#',
    '#\.log$#',
    '#\.DS_Store$#',
    '#Thumbs\.db$#',
    '#(^|/)\.swp$#',
    '#\.bak$#',
    '#(^|/)(scratch|tmp)(/|$)#',
    '#(^|/)(cookies?|ck-.*|\.cookie.*)#i',
];

$estExclu = static function (string $relatif) use ($exclusionsMotifs, $cliAutorise, $docsAutorise, $docsDossiersAutorises): bool {
    // 1. Motifs interdits généraux
    foreach ($exclusionsMotifs as $motif) {
        if (preg_match($motif, $relatif) === 1) {
            return true;
        }
    }

    // 2. Tout cookie résiduel quel que soit le dossier ou l'extension
    if (preg_match('#(^|/)(.*cookie.*|ck-.*)\.txt$#i', $relatif) === 1) {
        return true;
    }

    // 3. Liste blanche stricte sur cli/
    if (str_starts_with($relatif, 'cli/')) {
        return !in_array($relatif, $cliAutorise, true);
    }

    // 4. Liste blanche stricte sur docs/, plus les dossiers de livrables
    if (str_starts_with($relatif, 'docs/')) {
        if (in_array($relatif, $docsAutorise, true)) {
            return false;
        }

        foreach ($docsDossiersAutorises as $dossier) {
            if (str_starts_with($relatif, $dossier . '/')) {
                return false;
            }
        }

        return true;
    }

    return false;
};

$racineAutoriseeFn = static function (string $nom) use ($racineAutorisee): bool {
    return in_array($nom, $racineAutorisee, true)
        || preg_match('#^\.env($|\.)#', $nom) === 1
        || $nom === '.phpunit.result.cache';
};

/** Liste les fichiers livrables (chemins relatifs normalisés) */
$collecter = static function () use ($projectRoot, $estExclu): array {
    $fichiers = [];
    $racine   = $projectRoot . DIRECTORY_SEPARATOR;

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($projectRoot, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );

    foreach ($iterator as $fichier) {
        /** @var SplFileInfo $fichier */
        if ($fichier->isLink() || !$fichier->isFile()) {
            continue;
        }

        $chemin = str_replace('\\', '/', $fichier->getPathname());
        $prefixe = str_replace('\\', '/', $racine);
        if (!str_starts_with($chemin, $prefixe)) {
            continue;
        }

        $relatif = substr($chemin, strlen($prefixe));
        if ($estExclu($relatif)) {
            continue;
        }

        $fichiers[] = $relatif;
    }

    sort($fichiers);
    return $fichiers;
};

// =====================================================================
//  MODE VÉRIFICATION (--check)
// =====================================================================

if ($check) {
    if (!is_file($zipPath)) {
        fwrite(STDERR, "Archive absente : {$zipPath}\n");
        exit(1);
    }

    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) {
        fwrite(STDERR, "Archive illisible : {$zipPath}\n");
        exit(1);
    }

    $entrees = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $nom = (string) $zip->getNameIndex($i);
        $entrees[] = str_replace('\\', '/', $nom);
    }
    $zip->close();

    // 1. Éléments interdits dans l'archive
    $interdits = array_values(array_filter($entrees, static fn (string $nom): bool => $estExclu($nom)));

    // 2. Fichiers cli/ hors liste blanche stricte
    $cliHorsListe = array_values(array_filter(
        $entrees,
        static fn (string $nom): bool => str_starts_with($nom, 'cli/') && !in_array($nom, $cliAutorise, true)
    ));

    // 3. Fichiers docs/ hors liste blanche stricte
    $docsHorsListe = array_values(array_filter(
        $entrees,
        static function (string $nom) use ($docsAutorise, $docsDossiersAutorises): bool {
            if (!str_starts_with($nom, 'docs/') || in_array($nom, $docsAutorise, true)) {
                return false;
            }

            foreach ($docsDossiersAutorises as $dossier) {
                if (str_starts_with($nom, $dossier . '/')) {
                    return false;
                }
            }

            return true;
        }
    ));

    // 4. Cookies résiduels dans l'archive
    $cookiesArchive = array_values(array_filter(
        $entrees,
        static fn (string $nom): bool => preg_match('#(^|/)(.*cookie.*|ck-.*)\.txt$#i', $nom) === 1
    ));

    // 5. Fichiers racine hors liste autorisée dans l'archive
    $parasitesArchive = array_values(array_filter(
        $entrees,
        static fn (string $nom): bool => !str_contains($nom, '/') && !$racineAutoriseeFn($nom)
    ));

    // 6. Dossiers de travail (scratch/, tmp/) présents dans l'archive
    $dossiersArchive = array_values(array_filter(
        $entrees,
        static fn (string $nom): bool => preg_match('#(^|/)(scratch|tmp)(/|$)#', $nom) === 1
    ));

    // 7. Contrôle de l'espace de travail local (projet)
    $racine = array_values(array_diff(scandir($projectRoot) ?: [], ['.', '..']));
    $parasitesRacine = array_values(array_filter(
        $racine,
        static fn (string $nom): bool => is_file($projectRoot . DIRECTORY_SEPARATOR . $nom)
            && !$racineAutoriseeFn($nom)
    ));
    $dossiersRacine = array_values(array_filter(
        $racine,
        static fn (string $nom): bool => is_dir($projectRoot . DIRECTORY_SEPARATOR . $nom)
            && in_array($nom, ['scratch', 'tmp'], true)
    ));

    // Contrôle local sur cli/
    $cliProjet = array_values(array_diff(scandir($projectRoot . DIRECTORY_SEPARATOR . 'cli') ?: [], ['.', '..']));
    $cliProjetHorsListe = array_values(array_filter(
        $cliProjet,
        static fn (string $f): bool => !in_array('cli/' . $f, $cliAutorise, true)
    ));

    // Contrôle local sur docs/ (hors sous-dossier archive/)
    $docsProjet = array_values(array_diff(scandir($projectRoot . DIRECTORY_SEPARATOR . 'docs') ?: [], ['.', '..', 'archive']));
    $docsProjetHorsListe = array_values(array_filter(
        $docsProjet,
        static function (string $f) use ($docsAutorise, $docsDossiersAutorises, $projectRoot): bool {
            $relatif = 'docs/' . $f;
            if (in_array($relatif, $docsAutorise, true)) {
                return false;
            }
            if (in_array($relatif, $docsDossiersAutorises, true)) {
                return false;
            }
            // Un sous-dossier est autorisé si tous ses fichiers livrés le sont.
            if (is_dir($projectRoot . DIRECTORY_SEPARATOR . 'docs' . DIRECTORY_SEPARATOR . $f)) {
                foreach ($docsAutorise as $autorise) {
                    if (str_starts_with($autorise, $relatif . '/')) {
                        return false;
                    }
                }
            }

            return true;
        }
    ));

    // Contrôle local sur storage/tmp (doit être vide)
    $tmpDir = $projectRoot . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'tmp';
    $tmpContenuProjet = is_dir($tmpDir)
        ? array_values(array_diff(scandir($tmpDir) ?: [], ['.', '..', '.gitignore']))
        : [];

    // 8. Fichiers obligatoires absents
    $manquants = array_values(array_filter(
        $fichiersObligatoires,
        static fn (string $nom): bool => !in_array($nom, $entrees, true)
    ));

    printf("Archive : %s\n", $zipPath);
    printf("  %d entrée(s), %.1f Mo\n", count($entrees), filesize($zipPath) / 1048576);
    printf("  Entrées interdites (archive) : %d%s\n", count($interdits), $interdits === [] ? '' : ' → ' . implode(', ', array_slice($interdits, 0, 5)));
    printf("  Fichiers cli/ hors liste blanche (archive) : %d%s\n", count($cliHorsListe), $cliHorsListe === [] ? '' : ' → ' . implode(', ', $cliHorsListe));
    printf("  Fichiers docs/ hors liste blanche (archive) : %d%s\n", count($docsHorsListe), $docsHorsListe === [] ? '' : ' → ' . implode(', ', $docsHorsListe));
    printf("  Cookies résiduels (archive) : %d%s\n", count($cookiesArchive), $cookiesArchive === [] ? '' : ' → ' . implode(', ', $cookiesArchive));
    printf("  Fichiers racine hors liste autorisée (archive) : %d%s\n", count($parasitesArchive), $parasitesArchive === [] ? '' : ' → ' . implode(', ', array_slice($parasitesArchive, 0, 5)));
    printf("  Dossiers scratch/ ou tmp/ (archive) : %d%s\n", count($dossiersArchive), $dossiersArchive === [] ? '' : ' → ' . implode(', ', array_slice($dossiersArchive, 0, 5)));
    printf("  Fichiers racine hors liste autorisée (projet) : %d%s\n", count($parasitesRacine), $parasitesRacine === [] ? '' : ' → ' . implode(', ', array_slice($parasitesRacine, 0, 5)));
    printf("  Dossiers scratch/ ou tmp/ (projet) : %d%s\n", count($dossiersRacine), $dossiersRacine === [] ? '' : ' → ' . implode(', ', $dossiersRacine));
    printf("  Fichiers cli/ hors liste blanche (projet) : %d%s\n", count($cliProjetHorsListe), $cliProjetHorsListe === [] ? '' : ' → ' . implode(', ', $cliProjetHorsListe));
    printf("  Fichiers docs/ hors liste blanche (projet) : %d%s\n", count($docsProjetHorsListe), $docsProjetHorsListe === [] ? '' : ' → ' . implode(', ', $docsProjetHorsListe));
    printf("  Fichiers dans storage/tmp (projet) : %d%s\n", count($tmpContenuProjet), $tmpContenuProjet === [] ? '' : ' → ' . implode(', ', array_slice($tmpContenuProjet, 0, 5)));
    printf("  Fichiers obligatoires absents : %d%s\n", count($manquants), $manquants === [] ? '' : ' → ' . implode(', ', $manquants));

    $echecs = count($interdits) + count($cliHorsListe) + count($docsHorsListe)
        + count($cookiesArchive) + count($parasitesArchive) + count($dossiersArchive)
        + count($parasitesRacine) + count($dossiersRacine) + count($cliProjetHorsListe)
        + count($docsProjetHorsListe) + count($tmpContenuProjet) + count($manquants);

    if ($echecs === 0) {
        echo "  ✔ Archive et espace de travail strictement conformes.\n";
        exit(0);
    }

    fwrite(STDERR, "  ✘ Anomalies détectées lors de la vérification de l'archive ({$echecs}).\n");
    exit(1);
}

// =====================================================================
//  MODE CRÉATION D'ARCHIVE
// =====================================================================

if (!class_exists(ZipArchive::class)) {
    fwrite(STDERR, "L'extension PHP zip est requise.\n");
    exit(1);
}

if (!is_dir($distDir) && !mkdir($distDir, 0755, true) && !is_dir($distDir)) {
    fwrite(STDERR, "Impossible de créer {$distDir}\n");
    exit(1);
}

$fichiers = $collecter();

$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "Impossible d'ouvrir {$zipPath}\n");
    exit(1);
}

foreach ($fichiers as $relatif) {
    $zip->addFile($projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relatif), $relatif);
}

// Les répertoires vides nécessaires à l'exécution de l'application
foreach (['storage/logs', 'storage/backups'] as $dossier) {
    $zip->addEmptyDir($dossier);
}

if ($zip->close() !== true) {
    fwrite(STDERR, "Échec de l'écriture de l'archive.\n");
    exit(1);
}

printf("Archive créée : %s\n", $zipPath);
printf("  %d fichier(s), %.1f Mo\n", count($fichiers), filesize($zipPath) / 1048576);
echo "  Vérification : php cli/package.php --check\n";
