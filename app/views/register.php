<?php
$enabled = $enabled ?? false;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Inscription — StockMind AI</title>
    <?php include __DIR__ . '/partials/theme.php'; ?>
    <link rel="icon" type="image/svg+xml" href="/assets/img/favicon.svg">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <link rel="stylesheet" href="/assets/css/redesign.css">
    <link rel="stylesheet" href="/assets/css/design-system.css">
    <style>
        .login-wrap { min-height: 100dvh; display: grid; place-items: center; padding: var(--sp-20); background-color: var(--bg-app); }
        .login-card { width: 100%; max-width: 480px; padding: var(--sp-24); border: 1px solid var(--border-1); border-radius: var(--r-xl); background-color: var(--surface-1); box-shadow: var(--sh-lg); }
        .login-card__header { text-align: center; margin-bottom: var(--sp-20); }
        .login-card__title { font-size: var(--fs-20); font-weight: var(--fw-semibold); }
        .login-card__subtitle { font-size: var(--fs-13); color: var(--text-3); }
        .field { display: flex; flex-direction: column; gap: var(--sp-4); margin-bottom: var(--sp-10); }
        .field__label { color: var(--text-2); font-size: var(--fs-12); font-weight: var(--fw-medium); }
        .field__input { padding: var(--sp-12) var(--sp-14); border: 1px solid var(--border-2); border-radius: var(--r-md); background-color: var(--surface-1); color: var(--text-1); font-size: var(--fs-14); }
        .field__input:focus { outline: none; border-color: var(--c-primary-500); box-shadow: var(--ring-focus); }
        .field__input.invalid { border-color: var(--state-danger); }
        .btn-primary { width: 100%; padding: var(--sp-12); border: none; border-radius: var(--r-md); background-color: var(--action-primary); color: var(--text-on-primary); font-size: var(--fs-14); font-weight: var(--fw-semibold); cursor: pointer; }
        .btn-primary:disabled { background-color: var(--surface-3); cursor: not-allowed; }
        .error-summary { padding: var(--sp-12) var(--sp-14); border: 1px solid var(--state-danger-bd); border-radius: var(--r-md); background-color: var(--state-danger-bg); color: var(--state-danger); font-size: var(--fs-13); margin-bottom: var(--sp-12); }
        .links { text-align: center; margin-top: var(--sp-16); font-size: var(--fs-13); color: var(--text-3); }
        .links a { color: var(--text-link); text-decoration: none; font-weight: var(--fw-medium); }
    </style>
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="login-wrap">
    <div class="login-card">
        <div class="login-card__header">
            <div class="auth-card__art">
                <img src="/assets/img/illustrations/inscription.svg" alt="" width="280" height="200" aria-hidden="true">
            </div>
            <h1 class="login-card__title">Créer un compte</h1>
            <p class="login-card__subtitle">Le compte sera activé par un administrateur.</p>
        </div>

        <?php if (!$enabled): ?>
            <div class="error-summary">L’inscription libre est désactivée sur cette instance. Demandez la création de votre compte à un administrateur.</div>
            <div class="links"><a href="/login">Retour à la connexion</a></div>
        <?php else: ?>
            <div class="error-summary" id="register-error" hidden></div>
            <form id="register-form" method="POST" action="/api/auth/register" novalidate>
                <div class="field">
                    <label class="field__label" for="first_name">Prénom</label>
                    <input class="field__input" id="first_name" name="first_name" type="text" maxlength="80" required>
                </div>
                <div class="field">
                    <label class="field__label" for="last_name">Nom</label>
                    <input class="field__input" id="last_name" name="last_name" type="text" maxlength="80" required>
                </div>
                <div class="field">
                    <label class="field__label" for="username">Identifiant</label>
                    <input class="field__input" id="username" name="username" type="text" minlength="3" maxlength="60" autocomplete="username" required>
                </div>
                <div class="field">
                    <label class="field__label" for="email">E-mail</label>
                    <input class="field__input" id="email" name="email" type="email" maxlength="190" autocomplete="email" required>
                </div>
                <div class="field">
                    <label class="field__label" for="password">Mot de passe</label>
                    <input class="field__input" id="password" name="password" type="password" minlength="12" maxlength="200" autocomplete="new-password" required>
                    <small class="text-12 text-3"><?php echo htmlspecialchars(\App\Core\PasswordPolicy::describe()); ?></small>
                </div>
                <button class="btn-primary" type="submit" id="register-submit">Créer le compte</button>
            </form>
            <div class="links"><a href="/login">Déjà un compte ? Se connecter</a></div>
        <?php endif; ?>
    </div>
</div>
<script>
    (function () {
        const form = document.getElementById('register-form');
        if (!form) return;
        const error = document.getElementById('register-error');
        const button = document.getElementById('register-submit');

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            error.hidden = true;
            button.disabled = true;
            button.textContent = 'Création…';

            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify(Object.fromEntries(new FormData(form).entries())),
                });
                const payload = await response.json();
                if (!response.ok) {
                    throw new Error(payload?.error?.details
                        ? Object.values(payload.error.details)[0]?.[0]
                        : (payload?.error?.message || 'La création a échoué.'));
                }
                error.hidden = false;
                error.textContent = payload.message || 'Compte créé.';
                error.style.background = 'var(--state-success-bg)';
                error.style.color = 'var(--state-success)';
                form.reset();
            } catch (e) {
                error.hidden = false;
                error.textContent = e.message || 'La création a échoué.';
                error.style.background = '';
                error.style.color = '';
            } finally {
                button.disabled = false;
                button.textContent = 'Créer le compte';
            }
        });
    })();
</script>
</body>
</html>
