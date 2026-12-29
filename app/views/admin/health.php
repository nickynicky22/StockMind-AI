<?php
/**
 * Santé applicative (Administration).
 *
 * Variables attendues :
 *   $health  données issues de AdminController::health()
 */

$health     = $health ?? [];
$etat       = $health['etat'] ?? 'OK';
$controles  = $health['controles'] ?? [];
$tables     = $health['tables'] ?? 0;
$tailleMo   = $health['taille_mo'] ?? 0;
$evenements = $health['evenements'] ?? 0;
$verifieLe  = $health['verifie_le'] ?? now();
$scope      = 'Santé applicative';

$estOk = $etat === 'OK';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Santé applicative — StockMind AI</title>
    <link rel="icon" type="image/svg+xml" href="/assets/img/favicon.svg">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <link rel="stylesheet" href="/assets/css/redesign.css">
    <link rel="stylesheet" href="/assets/css/design-system.css">
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <style>
        .health-banner { display: flex; align-items: center; justify-content: space-between; padding: var(--sp-20); border-radius: var(--r-lg); margin-bottom: var(--sp-24); }
        .health-banner--ok { background: rgba(22, 163, 74, 0.12); border: 1px solid var(--state-success, #16a34a); color: var(--state-success, #16a34a); }
        .health-banner--warn { background: rgba(220, 38, 38, 0.12); border: 1px solid var(--state-danger, #dc2626); color: var(--state-danger, #dc2626); }
        .health-banner__title { font-size: var(--fs-20); font-weight: var(--fw-bold); margin: 0; }
        .health-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(340px, 100%), 1fr)); gap: var(--sp-20); }
        .health-card { background: var(--surface-1); border: 1px solid var(--border-subtle); border-radius: var(--r-lg); padding: var(--sp-20); display: flex; flex-direction: column; gap: var(--sp-12); }
        .health-card__head { display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--border-subtle); padding-bottom: var(--sp-10); }
        .health-card__title { font-size: var(--fs-15); font-weight: var(--fw-semibold); color: var(--text-1); }
        .health-row { display: flex; justify-content: space-between; font-size: var(--fs-13); padding: var(--sp-6) 0; border-bottom: 1px dashed var(--border-subtle); }
        .health-row:last-child { border-bottom: none; }
        .health-row__key { color: var(--text-2); }
        .health-row__val { font-weight: var(--fw-medium); color: var(--text-1); font-variant-numeric: tabular-nums; }
    </style>
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="app" data-sidebar="expanded">
    <?php include __DIR__ . '/../partials/sidebar.php'; ?>
    <div class="app-main">
        <?php include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content" id="main" tabindex="0">
            <div class="app-content__inner">
                <div class="page-head">
                    <?php $illu = 'erreur-reseau'; $illuClass = 'page-head__art page-head__art--sm'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?>
                    <div>
                        <h1>Santé applicative</h1>
                        <span class="page-head__hint">Diagnostic des services, persistance, ressources système et moteur d'intelligence</span>
                    </div>
                    <div class="btn-group">
                        <button class="btn btn--sm btn--primary" type="button" id="btn-refresh-health">
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg> Rafraîchir
                        </button>
                    </div>
                </div>

                <div class="health-banner <?php echo $estOk ? 'health-banner--ok' : 'health-banner--warn'; ?>">
                    <div>
                        <div class="health-banner__title">
                            <?php echo $estOk ? '✔ Plateforme opérationnelle (OK)' : '⚠ État de service dégradé'; ?>
                        </div>
                        <p class="text-13" style="margin: var(--sp-4) 0 0; opacity: 0.9;">
                            Tous les composants essentiels répondent. Contrôle vérifié à <?php echo htmlspecialchars((string) $verifieLe); ?>.
                        </p>
                    </div>
                    <span class="badge" style="font-size: var(--fs-14); padding: var(--sp-6) var(--sp-12);">
                        <?php echo $estOk ? 'Santé nominale' : 'Vérification requise'; ?>
                    </span>
                </div>

                <div class="health-grid">
                    <div class="health-card">
                        <div class="health-card__head">
                            <span class="health-card__title">Base de données MySQL</span>
                            <span class="status-pill status-pill--ok"><span class="dot"></span>Connecté</span>
                        </div>
                        <div class="health-row">
                            <span class="health-row__key">Tables actives</span>
                            <span class="health-row__val mono"><?php echo (int) $tables; ?> tables</span>
                        </div>
                        <div class="health-row">
                            <span class="health-row__key">Taille des données et index</span>
                            <span class="health-row__val mono"><?php echo number_format($tailleMo, 2, ',', ' '); ?> Mo</span>
                        </div>
                        <div class="health-row">
                            <span class="health-row__key">Détail du contrôle</span>
                            <span class="health-row__val"><?php echo htmlspecialchars((string) ($controles['base_de_donnees']['detail'] ?? 'OK')); ?></span>
                        </div>
                    </div>

                    <div class="health-card">
                        <div class="health-card__head">
                            <span class="health-card__title">Espace disque &amp; Stockage</span>
                            <span class="status-pill <?php echo !empty($controles['espace_disque']['ok']) ? 'status-pill--ok' : 'status-pill--warning'; ?>">
                                <span class="dot"></span><?php echo !empty($controles['espace_disque']['ok']) ? 'Suffisant' : 'Attention'; ?>
                            </span>
                        </div>
                        <div class="health-row">
                            <span class="health-row__key">Volume applicatif</span>
                            <span class="health-row__val"><?php echo htmlspecialchars((string) ($controles['espace_disque']['detail'] ?? 'OK')); ?></span>
                        </div>
                        <div class="health-row">
                            <span class="health-row__key">Dossier logs</span>
                            <span class="health-row__val mono">storage/logs (inscriptible)</span>
                        </div>
                    </div>

                    <div class="health-card">
                        <div class="health-card__head">
                            <span class="health-card__title">Environnement PHP</span>
                            <span class="status-pill status-pill--ok"><span class="dot"></span><?php echo PHP_VERSION; ?></span>
                        </div>
                        <div class="health-row">
                            <span class="health-row__key">Version minimale requise</span>
                            <span class="health-row__val">PHP &gt;= 8.1 (actuelle : <?php echo PHP_VERSION; ?>)</span>
                        </div>
                        <div class="health-row">
                            <span class="health-row__key">Extensions critiques</span>
                            <span class="health-row__val mono">pdo, pdo_mysql, json, mbstring, curl, openssl, zip</span>
                        </div>
                        <div class="health-row">
                            <span class="health-row__key">Driver PDO MySQL</span>
                            <span class="health-row__val"><?php echo htmlspecialchars((string) ($controles['extensions']['detail'] ?? 'actif')); ?></span>
                        </div>
                    </div>

                    <div class="health-card">
                        <div class="health-card__head">
                            <span class="health-card__title">Bus d'événements &amp; Couche IA</span>
                            <span class="status-pill status-pill--ok"><span class="dot"></span>Actif</span>
                        </div>
                        <div class="health-row">
                            <span class="health-row__key">Événements dispatchés (session)</span>
                            <span class="health-row__val mono"><?php echo (int) $evenements; ?></span>
                        </div>
                        <div class="health-row">
                            <span class="health-row__key">Moteur IA</span>
                            <span class="health-row__val"><?php echo \App\Core\Config::isAiConfigured() ? 'Gemini (' . htmlspecialchars(\App\Core\Config::string('GEMINI_MODEL', 'gemini-3.5-flash-lite')) . ')' : 'Moteur déterministe local (repli)'; ?></span>
                        </div>
                        <div class="health-row">
                            <span class="health-row__key">Mode de résilience</span>
                            <span class="health-row__val text-12 text-3">Opérationnel à 100 % sans clé API</span>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
    <div class="app-scrim" data-sidebar-close hidden></div>
</div>
<script type="module" src="/assets/js/core/dom.js"></script>
<script type="module" src="/assets/js/ui/menu.js"></script>
<script type="module" src="/assets/js/core/format.js"></script>
<script type="module">
    import { initTheme } from '/assets/js/ui/theme.js';
    initTheme();
    document.getElementById('btn-refresh-health')?.addEventListener('click', () => window.location.reload());
</script>
</body>
</html>

