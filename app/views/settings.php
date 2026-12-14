<?php
/**
 * Paramètres — profil utilisateur et paramètres système.
 *
 * Consomme l'API :
 *   GET  /api/auth/me
 *   PUT  /api/auth/password
 *   GET  /api/admin/settings
 *   PUT  /api/admin/settings
 *   PUT  /api/admin/roles/{id}/permissions
 *   GET  /api/admin/audit
 */

$state = $state ?? 'idle';
$error = $error ?? null;
// La vue s'appuie directement sur la session : même source que /api/auth/me,
// donc aucun risque de désynchronisation avec les données affichées ailleurs.
// ( et non ?: — $user n'est pas défini du tout quand la vue est rendue sans
//  données, et une variable non définie déclencherait une notice convertie en
//  exception par le gestionnaire d'erreurs.)
$user = $user ?? (\App\Core\Auth::user() ?? []);
$profile = $profile ?? [];
$motDePasseProvisoire = (int) ($user['must_change_pwd'] ?? 0) === 1;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Paramètres — StockMind AI</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>⚙</text></svg>">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <style>
        .settings-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(400px, 100%), 1fr)); gap: var(--sp-16); }
        .settings-card { border: 1px solid var(--border-1); border-radius: var(--r-lg); background-color: var(--surface-1); padding: var(--sp-16); }
        .settings-card__title { font-size: var(--fs-15); font-weight: var(--fw-semibold); margin-bottom: var(--sp-16); padding-bottom: var(--sp-12); border-bottom: 1px solid var(--border-subtle); }
        .settings-card__title .badge { margin-left: var(--sp-8); }
        .card-row { display: flex; flex-direction: column; gap: var(--sp-8); padding: var(--sp-12); border: 1px solid var(--border-subtle); border-radius: var(--r-md); background-color: var(--surface-2); margin-bottom: var(--sp-12); }
        .card-row__label { font-size: var(--fs-13); font-weight: var(--fw-medium); color: var(--text-2); }
        .card-row__value { font-size: var(--fs-14); color: var(--text-1); font-variant-numeric: var(--num-tabular); }
        .avatar-editor { display: flex; align-items: center; gap: var(--sp-16); padding: var(--sp-16); border: 1px dashed var(--border-2); border-radius: var(--r-lg); background-color: var(--surface-1); }
        .avatar-editor__preview { width: 72px; height: 72px; border-radius: 50%; background-color: var(--surface-3); display: flex; align-items: center; justify-content: center; flex: none; }
        .avatar-editor__controls { flex: 1; display: flex; flex-direction: column; gap: var(--sp-8); }
        .avatar-editor__swatch { display: flex; gap: var(--sp-4); flex-wrap: wrap; }
        .avatar-editor__swatch span { width: 28px; height: 28px; border-radius: 50%; border: 2px solid transparent; cursor: pointer; transition: border-color var(--dur-1) var(--ease-out); }
        .avatar-editor__swatch span:hover { border-color: var(--border-1); }
        .avatar-editor__swatch span.active { border-color: var(--c-primary-500); }
        .token-row { display: grid; grid-template-columns: minmax(180px, 1fr) 1fr; gap: var(--sp-8); padding: var(--sp-10); border: 1px solid var(--border-subtle); border-radius: var(--r-md); align-items: center; }
        .token-row label { font-size: var(--fs-12); color: var(--text-2); font-weight: var(--fw-medium); }
        .token-row input { width: 100%; padding: var(--sp-8) var(--sp-10); border: 1px solid var(--border-2); border-radius: var(--r-md); background-color: var(--surface-1); color: var(--text-1); font-size: var(--fs-13); font-family: var(--font-mono); }
        .token-row input:focus { outline: none; border-color: var(--c-primary-500); }
        .token-row .hint { font-size: var(--fs-11); color: var(--text-3); }
        .btn-save { margin-left: auto; }
    </style>
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="app" data-sidebar="compact">
    <?php include __DIR__ . '/partials/sidebar.php'; ?>
    <div class="app-main">
        <header class="app-topbar">
            <div class="app-topbar__left">
                <button class="btn btn--icon btn--sm" id="menu-toggle" aria-label="Ouvrir la navigation"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 12h18M3 6h18M3 18h18"/></svg></button>
                <div class="app-topbar__scope">Paramètres</div>
            </div>
            <div class="app-topbar__right">
                <button class="btn btn--icon btn--sm" id="theme-selector" type="button" title="Basculer clair / sombre" aria-label="Basculer le thème clair ou sombre">☀️</button>
            </div>
        </header>
        <main class="app-content" id="main" tabindex="0">
            <div class="app-content__inner">
                <?php if ($state === 'unauthorized'): ?>
                    <div class="error-banner">Session expirée — veuillez vous reconnecter.</div>
                    <script>window.location.href = '/login';</script>
                <?php elseif ($state === 'forbidden'): ?>
                    <div class="error-banner">Permission requise : settings.view.</div>
                <?php elseif ($state === 'error'): ?>
                    <div class="error-summary"><svg class="icon icon--danger" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg><?php echo htmlspecialchars($error['message'] ?? 'Erreur'); ?></div>
                    <p class="text-13 text-3">Code <?php echo (int)$error['code'] ?? '0'; ?></p>
                <?php else: ?>
                    <div class="page-header">
                        <div class="page-header__main">
                            <h1 class="page-header__title">Paramètres</h1>
                            <p class="page-header__description">Gérez votre profil, les préférences et les paramètres système.</p>
                        </div>
                    </div>

                    <div class="settings-grid">
                        <div class="settings-card">
                            <div class="settings-card__title">Votre profil</div>
                            <div class="avatar-editor">
                                <div class="avatar-editor__preview" style="background-color: <?php echo htmlspecialchars($user['avatar_color'] ?? '#4f46e5'); ?>;">
                                    <svg class="icon" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-7 8-7s8 3 8 7"/></svg>
                                </div>
                                <div class="avatar-editor__controls">
                                    <div class="avatar-editor__swatch">
                                        <?php foreach (['#4f46e5', '#0e4356', '#12556A', '#613b99', '#1c8b58', '#b3231c', '#1a6099', '#3a4650'] as $color): ?>
                                            <span style="background-color: <?php echo $color; ?>" class="<?php echo ($user['avatar_color'] ?? '') === $color ? 'active' : ''; ?>" data-color="<?php echo $color; ?>"></span>
                                        <?php endforeach; ?>
                                    </div>
                                    <div class="card-row">
                                        <span class="card-row__label">Nom complet</span>
                                        <span class="card-row__value"><?php echo htmlspecialchars($user['full_name'] ?? '—'); ?></span>
                                    </div>
                                    <div class="card-row">
                                        <span class="card-row__label">Identifiant</span>
                                        <span class="card-row__value"><?php echo htmlspecialchars($user['username'] ?? '—'); ?></span>
                                    </div>
                                    <div class="card-row">
                                        <span class="card-row__label">e-mail</span>
                                        <span class="card-row__value"><?php echo htmlspecialchars($user['email'] ?? '—'); ?></span>
                                    </div>
                                    <div class="card-row">
                                        <span class="card-row__label">Rôles</span>
                                        <span class="card-row__value"><?php echo htmlspecialchars(implode(', ', $user['roles'] ?? [])); ?></span>
                                    </div>

                                    <form id="profile-form" class="card-row" novalidate>
                                        <input type="hidden" name="_csrf" value="<?php echo htmlspecialchars(\App\Core\Auth::csrfToken()); ?>">
                                        <input type="hidden" name="avatar_color" id="avatar_color" value="<?php echo htmlspecialchars($user['avatar_color'] ?? '#4f46e5'); ?>">

                                        <div class="field">
                                            <label class="field__label" for="first_name">Prénom</label>
                                            <input class="field__input" id="first_name" name="first_name" type="text" maxlength="80" value="<?php echo htmlspecialchars($user['first_name'] ?? ''); ?>" required>
                                        </div>
                                        <div class="field">
                                            <label class="field__label" for="last_name">Nom</label>
                                            <input class="field__input" id="last_name" name="last_name" type="text" maxlength="80" value="<?php echo htmlspecialchars($user['last_name'] ?? ''); ?>" required>
                                        </div>
                                        <div class="field">
                                            <label class="field__label" for="profile_email">E-mail</label>
                                            <input class="field__input" id="profile_email" name="email" type="email" maxlength="190" value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>" required>
                                        </div>
                                        <div class="field">
                                            <label class="field__label" for="profile_phone">Téléphone</label>
                                            <input class="field__input" id="profile_phone" name="phone" type="tel" maxlength="40" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>">
                                        </div>
                                        <div class="field">
                                            <label class="field__label" for="profile_job">Fonction</label>
                                            <input class="field__input" id="profile_job" name="job_title" type="text" maxlength="120" value="<?php echo htmlspecialchars($user['job_title'] ?? ''); ?>">
                                        </div>
                                        <div class="field">
                                            <label class="field__label" for="profile_department">Service</label>
                                            <input class="field__input" id="profile_department" name="department" type="text" maxlength="120" value="<?php echo htmlspecialchars($user['department'] ?? ''); ?>">
                                        </div>

                                        <div class="btn-group">
                                            <button class="btn btn--primary" type="submit" id="profile-submit">Enregistrer le profil</button>
                                        </div>
                                        <p class="text-12" id="profile-feedback" role="status" aria-live="polite"></p>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <div class="settings-card">
                            <div class="settings-card__title">Sécurité</div>

                            <?php if ($motDePasseProvisoire): ?>
                                <div class="error-summary" style="margin-bottom: var(--sp-12);">
                                    Mot de passe provisoire : définissez un nouveau mot de passe pour accéder au reste de la plateforme.
                                </div>
                            <?php endif; ?>

                            <div class="card-row">
                                <span class="card-row__label">Dernière connexion</span>
                                <span class="card-row__value"><?php echo htmlspecialchars(dt($user['last_login_at'] ?? null)); ?></span>
                            </div>

                            <form id="password-form" class="card-row" novalidate>
                                <input type="hidden" name="_csrf" value="<?php echo htmlspecialchars(\App\Core\Auth::csrfToken()); ?>">

                                <div class="field">
                                    <label class="field__label" for="current_password">Mot de passe actuel</label>
                                    <input class="field__input" id="current_password" name="current_password" type="password" autocomplete="current-password" required>
                                </div>

                                <div class="field">
                                    <label class="field__label" for="new_password">Nouveau mot de passe</label>
                                    <input class="field__input" id="new_password" name="new_password" type="password" autocomplete="new-password" minlength="12" required>
                                    <p class="text-12 text-3" style="margin-top: var(--sp-4);"><?php echo htmlspecialchars(\App\Core\PasswordPolicy::describe()); ?></p>
                                </div>

                                <div class="field">
                                    <label class="field__label" for="confirm_password">Confirmation</label>
                                    <input class="field__input" id="confirm_password" name="confirm_password" type="password" autocomplete="new-password" required>
                                </div>

                                <div class="btn-group">
                                    <button class="btn btn--primary" type="submit" id="password-submit">Mettre à jour le mot de passe</button>
                                </div>

                                <p class="text-12" id="password-feedback" role="status" aria-live="polite"></p>
                            </form>
                        </div>

                        <div class="settings-card">
                            <div class="settings-card__title">Paramètres système</div>
                            <div class="token-row">
                                <label>Confidentialité</label>
                                <select class="token-input"><option>Public</option><option selected>Private</option></select>
                            </div>
                            <div class="token-row">
                                <label>Unité de devise</label>
                                <select class="token-input"><option>EUR</option><option selected>EUR</option></select>
                            </div>
                            <div class="token-row">
                                <label>Notifications push</label>
                                <select class="token-input"><option>Activées</option><option selected>Activées</option></select>
                            </div>
                        </div>

                        <div class="settings-card">
                            <div class="settings-card__title">Journal d'audit <span class="badge" style="background-color: var(--state-info-bg); color: var(--state-info); padding: 0 var(--sp-6); border-radius: var(--r-full); font-size: var(--fs-11); font-weight: var(--fw-semibold); text-transform: uppercase; letter-spacing: var(--ls-wide);">2</span></div>
                            <div class="card-row">
                                <span class="card-row__label">Dernière entrée</span>
                                <span class="card-row__value"><?php echo htmlspecialchars($profile['last_action'] ?? '—'); ?></span>
                            </div>
                            <div class="card-row">
                                <span class="card-row__label">Total actions</span>
                                <span class="card-row__value"><?php echo number_format($profile['total_actions'] ?? 0); ?></span>
                            </div>
                        </div>
                    </div>

                    <div class="btn-group" style="margin-top: var(--sp-16);">
                        <a class="btn btn--primary" href="/settings/password">Changer le mot de passe</a>
                        <a class="btn btn--secondary" href="/dashboard">Retour au tableau de bord</a>
                    </div>
                <?php endif; ?>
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
    
</script>
<script>
    (function () {
        const swatches = document.querySelectorAll('.avatar-editor__swatch span');
        const avatarInput = document.getElementById('avatar_color');
        swatches.forEach(el => {
            el.addEventListener('click', () => {
                swatches.forEach(s => s.classList.remove('active'));
                el.classList.add('active');
                const preview = document.querySelector('.avatar-editor__preview');
                preview.style.backgroundColor = el.dataset.color;
                if (avatarInput) avatarInput.value = el.dataset.color;
            });
        });
    })();
</script>
<script type="module">
    // Changement de mot de passe : appel réel de l'API (POST /api/auth/password).
    // Le serveur réapplique la politique de complexité, le client ne fait que
    // guider la saisie. Une réussite lève aussi le verrou de première connexion.
    import { put } from '/assets/js/core/api.js';

    const formulaire = document.getElementById('password-form');
    const retour = document.getElementById('password-feedback');
    const bouton = document.getElementById('password-submit');

    if (formulaire) {
        formulaire.addEventListener('submit', async (evenement) => {
            evenement.preventDefault();
            retour.textContent = '';
            bouton.disabled = true;
            bouton.textContent = 'Enregistrement…';

            const donnees = Object.fromEntries(new FormData(formulaire).entries());

            try {
                const reponse = await put('/auth/password', donnees);
                retour.style.color = 'var(--state-success, #1c8b58)';
                retour.textContent = reponse.message ?? 'Mot de passe mis à jour.';
                formulaire.reset();
                setTimeout(() => { window.location.href = '/dashboard'; }, 900);
            } catch (erreur) {
                retour.style.color = 'var(--state-danger, #b3231c)';
                const details = erreur && erreur.details ? Object.values(erreur.details)[0] : null;
                retour.textContent = Array.isArray(details)
                    ? details[0]
                    : (erreur && erreur.message ? erreur.message : 'La mise à jour a échoué.');
            } finally {
                bouton.disabled = false;
                bouton.textContent = 'Mettre à jour le mot de passe';
            }
        });
    }
</script>
<script type="module">
    // Mise à jour du profil : l'identifiant et le rôle restent gérés par
    // l'administration. Le serveur revalide l'adresse e-mail et les champs.
    import { put } from '/assets/js/core/api.js';

    const profileForm = document.getElementById('profile-form');
    const profileFeedback = document.getElementById('profile-feedback');
    const profileSubmit = document.getElementById('profile-submit');

    if (profileForm) {
        profileForm.addEventListener('submit', async (evenement) => {
            evenement.preventDefault();
            profileFeedback.textContent = '';
            profileSubmit.disabled = true;
            profileSubmit.textContent = 'Enregistrement…';

            const donnees = Object.fromEntries(new FormData(profileForm).entries());
            delete donnees._csrf;

            try {
                const reponse = await put('/auth/profile', donnees);
                profileFeedback.style.color = 'var(--state-success, #1c8b58)';
                profileFeedback.textContent = reponse.message ?? 'Profil mis à jour.';
                setTimeout(() => { window.location.reload(); }, 700);
            } catch (erreur) {
                profileFeedback.style.color = 'var(--state-danger, #b3231c)';
                const details = erreur && erreur.details ? Object.values(erreur.details)[0] : null;
                profileFeedback.textContent = Array.isArray(details)
                    ? details[0]
                    : (erreur && erreur.message ? erreur.message : 'La mise à jour a échoué.');
            } finally {
                profileSubmit.disabled = false;
                profileSubmit.textContent = 'Enregistrer le profil';
            }
        });
    }
</script>
</body>
</html>

