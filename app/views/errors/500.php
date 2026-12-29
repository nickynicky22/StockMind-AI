<?php
/**
 * Erreur technique (500) — hors API.
 * Aucun détail technique n'est affiché hors mode debug.
 */
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Erreur technique — StockMind AI</title>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <link rel="icon" type="image/svg+xml" href="/assets/img/favicon.svg">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <link rel="stylesheet" href="/assets/css/redesign.css">
    <link rel="stylesheet" href="/assets/css/design-system.css">
</head>
<body>
<main class="error-page" id="main">
    <div class="error-page__card">
        <a class="error-page__brand" href="/dashboard">
            <img src="/assets/img/logo.svg" alt="" width="36" height="36">
            StockMind AI
        </a>
        <?php
        $illu = 'erreur-500';
        $illuAlt = 'Colis et engrenage : erreur technique';
        $illuClass = 'error-page__art';
        $illuLoading = 'eager';
        $illuFetchpriority = 'high';
        $illuHidden = false;
        include __DIR__ . '/../partials/illustration.php';
        unset($illu, $illuAlt, $illuClass, $illuLoading, $illuFetchpriority, $illuHidden);
        ?>
        <h1 class="error-page__title">Erreur technique</h1>
        <p class="error-page__text">Une erreur interne est survenue. L’incident a été journalisé. Réessayez dans un instant ; si le problème persiste, contactez un administrateur.</p>
        <a class="btn btn--primary" href="/dashboard">Retour au tableau de bord</a>
    </div>
</main>
</body>
</html>
