<?php
/**
 * Connexion — formulaire d'authentification.
 *
 * L'authentification se fait côté serveur (session PHP + cookie HttpOnly).
 * Le frontend ne traite que la soumission, la réponse et les 5 cas d'erreur.
 *
 * Cas d'erreur affichés :
 *   401  → identifiants incorrects (VALIDATION_ERROR / UNAUTHENTICATED)
 *   403  → compte désactivé (même message serveur)
 *   422  → champs manquants
 *   500  → erreur serveur
 *   401  → session expirée → redirection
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
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🔒</text></svg>">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <style>
        .login-wrap { min-height: 100dvh; display: grid; place-items: center; padding: var(--sp-20); background-color: var(--bg-app); }
        .login-card { width: 100%; max-width: 420px; padding: var(--sp-24); border: 1px solid var(--border-1); border-radius: var(--r-xl); background-color: var(--surface-1); box-shadow: var(--sh-lg); }
        .login-card__header { text-align: center; margin-bottom: var(--sp-20); }
        .login-card__logo { width: 56px; height: 56px; border-radius: var(--r-lg); background-color: var(--c-primary-700); color: var(--text-inv); display: flex; align-items: center; justify-content: center; margin: 0 auto var(--sp-12); }
        .login-card__title { font-size: var(--fs-20); font-weight: var(--fw-semibold); }
        .login-card__subtitle { font-size: var(--fs-13); color: var(--text-3); }
        .field { display: flex; flex-direction: column; gap: var(--sp-4); }
        .field__label { display: flex; align-items: center; gap: var(--sp-4); color: var(--text-2); font-size: var(--fs-12); font-weight: var(--fw-medium); }
        .field__input { padding: var(--sp-12) var(--sp-14); border: 1px solid var(--border-2); border-radius: var(--r-md); background-color: var(--surface-1); color: var(--text-1); font-size: var(--fs-14); box-shadow: var(--sh-xs); transition: border-color var(--dur-1) var(--ease-out), box-shadow var(--dur-1) var(--ease-out); }
        .field__input:focus { outline: none; border-color: var(--c-primary-500); box-shadow: var(--ring-focus); }
        .field__input.invalid { border-color: var(--state-danger); box-shadow: var(--ring-danger); }
        .btn-primary { width: 100%; padding: var(--sp-12); border: none; border-radius: var(--r-md); background-color: var(--action-primary); color: var(--text-on-primary); font-size: var(--fs-14); font-weight: var(--fw-semibold); cursor: pointer; transition: background-color var(--dur-1) var(--ease-out); box-shadow: var(--sh-sm); }
        .btn-primary:hover { background-color: var(--action-primary-hover); }
        .btn-primary:disabled { background-color: var(--surface-3); cursor: not-allowed; }
        .error-summary { display: flex; align-items: center; gap: var(--sp-8); padding: var(--sp-12) var(--sp-14); border: 1px solid var(--state-danger-bd); border-radius: var(--r-md); background-color: var(--state-danger-bg); color: var(--state-danger); font-size: var(--fs-13); margin-bottom: var(--sp-12); }
        .links { text-align: center; margin-top: var(--sp-16); font-size: var(--fs-13); color: var(--text-3); }
        .links a { color: var(--text-link); text-decoration: none; font-weight: var(--fw-medium); }
        .links a:hover { text-decoration: underline; }
        .spinner-lg { width: 24px; height: 24px; border: 2.5px solid var(--border-1); border-top-color: var(--c-primary-500); border-radius: var(--r-full); animation: sm-spin 640ms linear infinite; }
        @keyframes sm-spin { to { transform: rotate(360deg); } }
    </style>
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="login-wrap">
    <div class="login-card">
        <div class="login-card__header">
            <div class="login-card__logo" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="28" height="28"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 9h18"/><path d="M12 5v14"/></svg>
            </div>
            <h1 class="login-card__title">StockMind AI</h1>
            <p class="login-card__subtitle">Tableau de bord de gestion des stocks</p>
        </div>

        <?php if ($state === 'authenticating'): ?>
            <div class="loading" style="display: flex; align-items: center; gap: var(--sp-8); padding: var(--sp-16); color: var(--text-3);">
                <span class="spinner-lg"></span>Vérification…
            </div>
        <?php endif; ?>

        <?php if (!empty($error)): ?>
            <div class="error-summary">
                <svg class="icon icon--danger" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>
                <span><?php echo htmlspecialchars($error['message'] ?? 'Erreur de connexion.'); ?></span>
            </div>
        <?php endif; ?>

        <form method="POST" action="/api/auth/login" id="login-form">
            <input type="hidden" name="_csrf" value="<?php echo htmlspecialchars(\App\Core\Auth::csrfToken() ?? ''); ?>">

            <div class="field">
                <label class="field__label" for="username">Identifiant</label>
                <input class="field__input" id="username" name="username" type="text" autocomplete="username" placeholder="admin">
            </div>

            <div class="field">
                <label class="field__label" for="password">Mot de passe</label>
                <input class="field__input" id="password" name="password" type="password" autocomplete="current-password" placeholder="Votre mot de passe">
            </div>

            <button class="btn-primary" type="submit" id="login-btn">
                Se connecter
            </button>
        </form>

        <div class="links">
            <a href="/reset-password">Mot de passe oublié ?</a>
            <?php if (\App\Core\Config::bool('ALLOW_SELF_REGISTRATION', false)): ?>
                · <a href="/register">Créer un compte</a>
            <?php endif; ?>
        </div>
    </div>
</div>
<script type="module" src="/assets/js/core/dom.js"></script>
<script type="module" src="/assets/js/core/format.js"></script>
<script>
    (function () {
        const form = document.getElementById('login-form');
        const btn = document.getElementById('login-btn');

        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            btn.disabled = true;
            btn.textContent = 'Connexion…';

            const payload = new FormData(form);
            try {
                const res = await fetch(form.action, {
                    method: 'POST',
                    body: payload,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                const data = await res.json();

                if (res.ok) {
                    // Mot de passe provisoire (compte créé ou réinitialisé par un
                    // administrateur) : le routeur exige son remplacement avant
                    // toute autre opération, on y conduit directement.
                    const doitChanger = data?.data?.user?.must_change_pwd;
                    window.location.href = (doitChanger === 1 || doitChanger === true || doitChanger === '1')
                        ? '/settings/password'
                        : '/dashboard';
                } else {
                    // 422 (champs manquants) → message détaillé
                    if (res.status === 422) {
                        const details = data.error?.details || {};
                        Object.entries(details).forEach(([field, messages]) => {
                            const input = form.querySelector('[name="' + field + '"]');
                            if (input) {
                                input.classList.add('invalid');
                                input.addEventListener('blur', () => {
                                    input.classList.remove('invalid');
                                }, { once: true });
                            }
                        });
                        btn.disabled = false;
                        btn.textContent = 'Se connecter';
                        return;
                    }

                    // 401 (mot de passe incorrect / session expirée)
                    if (res.status === 401) {
                        document.querySelector('.error-summary').innerHTML =
                            '<svg class="icon icon--danger" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>' +
                            (data.error?.message || 'Identifiants incorrects.');
                        btn.disabled = false;
                        btn.textContent = 'Se connecter';
                        return;
                    }

                    // 500 ou autre erreur serveur
                    document.querySelector('.error-summary').innerHTML =
                        '<svg class="icon icon--danger" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>' +
                        (data.error?.message || 'Une erreur est survenue. Veuillez réessayer.');
                    btn.disabled = false;
                    btn.textContent = 'Se connecter';
                }
            } catch (err) {
                document.querySelector('.error-summary').innerHTML =
                    '<svg class="icon icon--danger" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>Connexion au serveur impossible.';
                btn.disabled = false;
                btn.textContent = 'Se connecter';
            }
        });
    })();
</script>
</body>
</html>

