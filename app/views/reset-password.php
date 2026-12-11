<?php
/**
 * Mot de passe oublié — page d'information.
 *
 * StockMind AI ne dispose pas de serveur de messagerie : la réinitialisation
 * est déléguée à un administrateur (page Utilisateurs → « Réinitialiser le
 * mot de passe »), qui définit un nouveau mot de passe que l'utilisateur
 * devra changer à sa prochaine connexion.
 */
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mot de passe oublié — StockMind AI</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🔐</text></svg>">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <style>
        .login-wrap { min-height: 100dvh; display: grid; place-items: center; padding: var(--sp-20); background-color: var(--bg-app); }
        .login-card { width: 100%; max-width: 480px; padding: var(--sp-24); border: 1px solid var(--border-1); border-radius: var(--r-xl); background-color: var(--surface-1); box-shadow: var(--sh-lg); display: flex; flex-direction: column; gap: var(--sp-14); }
        .login-card__title { font-size: var(--fs-18); font-weight: var(--fw-semibold); }
        .steps { margin: 0; padding-left: var(--sp-20); font-size: var(--fs-13); color: var(--text-2); line-height: var(--lh-relaxed); }
        .links { text-align: center; font-size: var(--fs-13); color: var(--text-3); }
        .links a { color: var(--text-link); text-decoration: none; font-weight: var(--fw-medium); }
        .links a:hover { text-decoration: underline; }
    </style>
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="login-wrap">
    <div class="login-card" id="main">
        <h1 class="login-card__title">Mot de passe oublié</h1>
        <p class="text-13 text-2">
            Pour des raisons de sécurité, la réinitialisation des mots de passe est
            déléguée à un administrateur de la plateforme. Aucun mot de passe n'est
            envoyé par e-mail.
        </p>
        <ol class="steps">
            <li>Contactez votre administrateur (page <strong>Utilisateurs</strong> de l'application).</li>
            <li>L'administrateur définit un nouveau mot de passe temporaire (10 caractères minimum).</li>
            <li>Connectez-vous avec ce mot de passe : le système vous demandera de le changer immédiatement.</li>
        </ol>
        <div class="links">
            <a href="/login">Retour à la connexion</a>
        </div>
    </div>
</div>
<script type="module">
    import { initTheme } from '/assets/js/ui/theme.js';
    initTheme();
</script>
</body>
</html>
