<?php
/**
 * Réinitialisation de mot de passe.
 *
 * Sans jeton : formulaire de demande d'envoi du lien.
 * Avec jeton : formulaire de choix du nouveau mot de passe.
 *
 * L'API répond toujours de façon générique sur la demande, afin de ne pas
 * révéler l'existence d'un compte.
 */

$token = isset($_GET['token']) && is_string($_GET['token']) ? trim($_GET['token']) : '';
$mode  = $token !== '' ? 'reset' : 'forgot';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo $mode === 'reset' ? 'Nouveau mot de passe' : 'Mot de passe oublié'; ?> — StockMind AI</title>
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
        .login-card { width: 100%; max-width: 480px; padding: var(--sp-24); border: 1px solid var(--border-1); border-radius: var(--r-xl); background-color: var(--surface-1); box-shadow: var(--sh-lg); display: flex; flex-direction: column; gap: var(--sp-14); }
        .login-card__title { font-size: var(--fs-18); font-weight: var(--fw-semibold); }
        .field { display: flex; flex-direction: column; gap: var(--sp-4); }
        .field__label { color: var(--text-2); font-size: var(--fs-12); font-weight: var(--fw-medium); }
        .field__hint { color: var(--text-3); font-size: var(--fs-12); }
        .field__input { padding: var(--sp-10) var(--sp-12); border: 1px solid var(--border-2); border-radius: var(--r-md); background-color: var(--surface-2); color: var(--text-1); font-size: var(--fs-14); }
        .field__input:focus { outline: none; border-color: var(--c-primary-500); box-shadow: var(--ring-focus); }
        .btn--block { width: 100%; justify-content: center; }
        .links { text-align: center; font-size: var(--fs-13); color: var(--text-3); }
        .links a { color: var(--text-link); text-decoration: none; font-weight: var(--fw-medium); }
        .links a:hover { text-decoration: underline; }
        .feedback { padding: var(--sp-12) var(--sp-16); border-radius: var(--r-md); font-size: var(--fs-13); }
        .feedback--error { border: 1px solid var(--state-danger-bd); background-color: var(--state-danger-bg); color: var(--state-danger); }
        .feedback--success { border: 1px solid var(--state-success); background-color: var(--surface-2); color: var(--state-success); }
    </style>
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="login-wrap">
    <main class="login-card" id="main">
        <div class="auth-card__art">
            <img src="/assets/img/illustrations/reinitialisation-mot-de-passe.svg" alt="" width="280" height="200" aria-hidden="true">
        </div>
        <h1 class="login-card__title"><?php echo $mode === 'reset' ? 'Choisir un nouveau mot de passe' : 'Mot de passe oublié'; ?></h1>

        <div class="feedback feedback--error" id="reset-error" role="alert" hidden></div>
        <div class="feedback feedback--success" id="reset-success" role="status" hidden></div>

        <?php if ($mode === 'forgot'): ?>
            <p class="text-13 text-2" style="margin: 0;">
                Indiquez l'adresse e-mail de votre compte. Un lien valable 60 minutes
                sera envoyé si le compte existe.
            </p>

            <form id="forgot-form" novalidate>
                <div class="field">
                    <label class="field__label" for="forgot-email">Adresse e-mail</label>
                    <input class="field__input" id="forgot-email" name="email" type="email" autocomplete="email" required placeholder="prenom.nom@entreprise.fr">
                </div>
                <button class="btn btn--primary btn--block" type="submit" id="forgot-submit" style="margin-top: var(--sp-12);">Envoyer le lien</button>
            </form>

            <p class="text-12 text-3" style="margin: 0;">
                Sans accès à la boîte e-mail, contactez un administrateur : il peut
                définir un mot de passe temporaire depuis la page Utilisateurs.
            </p>
        <?php else: ?>
            <p class="text-13 text-2" style="margin: 0;">
                Choisissez un mot de passe d'au moins 12 caractères. Toutes les
                sessions ouvertes seront fermées après le changement.
            </p>

            <form id="reset-form" novalidate>
                <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">
                <div class="field">
                    <label class="field__label" for="reset-password">Nouveau mot de passe</label>
                    <input class="field__input" id="reset-password" name="password" type="password" autocomplete="new-password" minlength="12" required>
                    <span class="field__hint">12 caractères minimum.</span>
                </div>
                <div class="field" style="margin-top: var(--sp-12);">
                    <label class="field__label" for="reset-confirm">Confirmation</label>
                    <input class="field__input" id="reset-confirm" name="confirm_password" type="password" autocomplete="new-password" minlength="12" required>
                </div>
                <button class="btn btn--primary btn--block" type="submit" id="reset-submit" style="margin-top: var(--sp-16);">Définir le mot de passe</button>
            </form>
        <?php endif; ?>

        <div class="links">
            <a href="/login">Retour à la connexion</a>
        </div>
    </main>
</div>

<script type="module">
    import { post } from '/assets/js/core/api.js';

    const erreur = document.getElementById('reset-error');
    const succes = document.getElementById('reset-success');

    function afficherErreur(message) {
        erreur.textContent = message;
        erreur.hidden = false;
        succes.hidden = true;
    }

    function afficherSucces(message) {
        succes.textContent = message;
        succes.hidden = false;
        erreur.hidden = true;
    }

    const formulaireDemande = document.getElementById('forgot-form');
    if (formulaireDemande) {
        formulaireDemande.addEventListener('submit', async (evenement) => {
            evenement.preventDefault();
            erreur.hidden = true;
            const bouton = document.getElementById('forgot-submit');
            bouton.disabled = true;
            bouton.textContent = 'Envoi…';

            try {
                await post('auth/forgot-password', {
                    email: formulaireDemande.email.value.trim(),
                });
                formulaireDemande.hidden = true;
                afficherSucces('Si un compte correspond à cette adresse, un lien de réinitialisation a été envoyé.');
            } catch (e) {
                afficherErreur(e?.details?.email?.[0] ?? e?.message ?? 'La demande n’a pas pu être envoyée.');
            } finally {
                bouton.disabled = false;
                bouton.textContent = 'Envoyer le lien';
            }
        });
    }

    const formulaireReset = document.getElementById('reset-form');
    if (formulaireReset) {
        formulaireReset.addEventListener('submit', async (evenement) => {
            evenement.preventDefault();
            erreur.hidden = true;

            const motDePasse = formulaireReset.password.value;
            const confirmation = formulaireReset.confirm_password.value;
            if (motDePasse.length < 12) {
                afficherErreur('Le mot de passe doit contenir au moins 12 caractères.');
                formulaireReset.password.focus();
                return;
            }
            if (motDePasse !== confirmation) {
                afficherErreur('Les deux mots de passe ne correspondent pas.');
                formulaireReset.confirm_password.focus();
                return;
            }

            const bouton = document.getElementById('reset-submit');
            bouton.disabled = true;
            bouton.textContent = 'Enregistrement…';

            try {
                await post('auth/reset-password', {
                    token: formulaireReset.token.value,
                    password: motDePasse,
                    confirm_password: confirmation,
                });
                formulaireReset.hidden = true;
                afficherSucces('Mot de passe réinitialisé. Vous pouvez vous connecter.');
            } catch (e) {
                const details = e?.details;
                const message = details ? Object.values(details).flat()[0] : e?.message;
                afficherErreur(String(message ?? 'Le lien est invalide ou expiré.'));
            } finally {
                bouton.disabled = false;
                bouton.textContent = 'Définir le mot de passe';
            }
        });
    }
</script>
</body>
</html>
