<?php
/**
 * Connexion — écran partagé (visuel + formulaire).
 * Le formulaire envoie vers POST /api/auth/login en JSON via fetch.
 */
$state = $state ?? 'idle';
$error = $error ?? null;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Connexion — StockMind AI</title>
    <?php include __DIR__ . '/partials/theme.php'; ?>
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
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="login-page">
    <section class="login-visual" aria-label="Présentation de StockMind AI">
        <div class="login-visual__brand">
            <?php
            $src = '/assets/img/brand/logo-horizontal-sombre.png';
            $alt = 'StockMind AI';
            $width = 1200;
            $height = 330;
            $class = 'login-brand-logo';
            $loading = 'eager';
            $decoding = 'async';
            $fetchpriority = 'high';
            $sizes = '';
            $ariaHidden = false;
            $webp = '/assets/img/brand/logo-horizontal-sombre.webp';
            include __DIR__ . '/partials/picture.php';
            unset($src, $alt, $width, $height, $class, $loading, $decoding, $fetchpriority, $sizes, $ariaHidden, $webp);
            ?>
            <small>Gestion de stock intelligente</small>
        </div>
        <div class="login-visual__copy">
            <h2>Votre stock, clair et sous contrôle.</h2>
            <p>Suivez les quantités en temps réel, anticipez les ruptures et pilotez achats, ventes et inventaires depuis un seul espace.</p>
            <ul class="login-visual__points">
                <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg> Stock et mouvements tracés</li>
                <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg> Alertes de rupture et prévisions</li>
                <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg> Commandes, livraisons et inventaires</li>
            </ul>
        </div>
        <figure class="login-visual__figure">
            <?php
            $illu = 'accueil';
            $illuAlt = 'Entrepôt, tableau de bord et assistant IA reliés';
            $illuClass = 'login-hero';
            $illuLoading = 'eager';
            $illuFetchpriority = 'high';
            $illuHidden = false;
            include __DIR__ . '/partials/illustration.php';
            unset($illu, $illuAlt, $illuClass, $illuLoading, $illuFetchpriority, $illuHidden);
            ?>
        </figure>
        <div class="login-visual__foot">© <?php echo date('Y'); ?> StockMind AI · <?php echo e(\App\Core\Config::string('APP_COMPANY', 'Gestion de stock')); ?></div>
    </section>

    <section class="login-panel">
        <div class="login-card">
            <div class="login-card__mobile-brand">
                <?php
                $src = '/assets/img/brand/logo-horizontal-clair.png';
                $alt = 'StockMind AI';
                $width = 1165;
                $height = 298;
                $class = 'login-mobile-logo';
                $loading = 'eager';
                $decoding = 'async';
                $fetchpriority = 'high';
                $sizes = '';
                $ariaHidden = false;
                $webp = '/assets/img/brand/logo-horizontal-clair.webp';
                include __DIR__ . '/partials/picture.php';
                unset($src, $alt, $width, $height, $class, $loading, $decoding, $fetchpriority, $sizes, $ariaHidden, $webp);
                ?>
            </div>
            <div class="login-card__eyebrow">Espace sécurisé</div>
            <h1 class="login-card__title">Connexion</h1>
            <p class="login-card__subtitle">Entrez vos identifiants pour accéder à votre espace de gestion.</p>

            <div class="error-summary" id="login-error" role="alert" hidden>
                <svg class="icon icon--danger" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18" aria-hidden="true"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>
                <span id="login-error-text"><?php echo e((string) ($error['message'] ?? 'Erreur de connexion.')); ?></span>
            </div>

            <form method="POST" action="/api/auth/login" id="login-form" class="login-form" novalidate>
                <input type="hidden" name="_csrf" value="<?php echo e(\App\Core\Auth::csrfToken() ?? ''); ?>">
                <div class="field">
                    <label class="field__label" for="username">Identifiant</label>
                    <input class="field__input" id="username" name="username" type="text" autocomplete="username" placeholder="Votre identifiant" required autofocus>
                </div>
                <div class="field">
                    <label class="field__label" for="password">Mot de passe</label>
                    <input class="field__input" id="password" name="password" type="password" autocomplete="current-password" placeholder="Votre mot de passe" required>
                </div>
                <button class="btn btn--primary btn-primary" type="submit" id="login-btn">Se connecter</button>
            </form>

            <div class="links">
                <a href="/reset-password">Mot de passe oublié ?</a>
                <?php if (\App\Core\Config::bool('ALLOW_SELF_REGISTRATION', false)): ?>
                    · <a href="/register">Créer un compte</a>
                <?php endif; ?>
            </div>
        </div>
    </section>
</div>

<script>
    (function () {
        const form = document.getElementById('login-form');
        const btn = document.getElementById('login-btn');
        const errorBox = document.getElementById('login-error');
        const errorText = document.getElementById('login-error-text');

        function showError(message) {
            if (!errorBox || !errorText) return;
            errorText.textContent = message || 'Une erreur est survenue.';
            errorBox.hidden = false;
        }

        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (errorBox) errorBox.hidden = true;
            form.querySelectorAll('.invalid').forEach((el) => el.classList.remove('invalid'));
            btn.disabled = true;
            btn.textContent = 'Connexion…';

            const payload = new FormData(form);
            try {
                const res = await fetch(form.action, {
                    method: 'POST',
                    body: payload,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                const data = await res.json().catch(() => ({}));

                if (res.ok) {
                    const user = data?.data?.user || data?.data || {};
                    const doitChanger = user.must_change_pwd;
                    window.location.href = (doitChanger === 1 || doitChanger === true || doitChanger === '1')
                        ? '/settings/password'
                        : '/dashboard';
                    return;
                }

                if (res.status === 422) {
                    const details = data.error?.details || {};
                    let first = data.error?.message || '';
                    Object.entries(details).forEach(([field, messages]) => {
                        const input = form.querySelector('[name="' + field + '"]');
                        if (input) input.classList.add('invalid');
                        const msg = Array.isArray(messages) ? messages[0] : String(messages);
                        if (!first && msg) first = msg;
                    });
                    showError(first || 'Vérifiez les champs saisis.');
                } else {
                    showError(data.error?.message || 'Identifiants incorrects ou service indisponible.');
                }
            } catch (err) {
                showError('Connexion au serveur impossible. Vérifiez votre réseau puis réessayez.');
            } finally {
                btn.disabled = false;
                btn.textContent = 'Se connecter';
            }
        });
    })();
</script>
</body>
</html>
