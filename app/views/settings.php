<?php
/**
 * Paramètres — profil, mot de passe, paramètres système réels.
 */
$user    = $user ?? (\App\Core\Auth::user() ?? []);
$parametres = $parametres ?? [];
$peutVoirSysteme = $peutVoirSysteme ?? false;
$peutModifierSysteme = $peutModifierSysteme ?? false;
$motDePasseProvisoire = (int) ($user['must_change_pwd'] ?? 0) === 1;

$categories = [];
foreach ($parametres as $p) {
    $categories[$p['category']][] = $p;
}
$categoryLabels = [
    'general' => 'Général', 'ai' => 'Intelligence artificielle', 'forecast' => 'Prévisions',
    'alert' => 'Alertes', 'abc' => 'Classification ABC', 'xyz' => 'Classification XYZ', 'audit' => 'Audit',
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Paramètres — StockMind AI</title>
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
<div class="app" data-sidebar="expanded">
    <?php include __DIR__ . '/partials/sidebar.php'; ?>
    <div class="app-main">
        <?php $scope = 'Paramètres'; include __DIR__ . '/partials/topbar.php'; ?>
        <main class="app-content page-enter" id="main" tabindex="0">
            <div class="app-content__inner">

                <div class="page-head">
                    <?php $illu = 'colis-atelier'; $illuClass = 'page-head__art page-head__art--sm'; include __DIR__ . '/partials/illustration.php'; unset($illu, $illuClass); ?>
                    <div class="page-head__main">
                        <span class="page-head__eyebrow">Mon compte</span>
                        <h1 class="page-head__title">Paramètres</h1>
                        <p class="page-head__desc">Gérez votre profil, votre mot de passe et, si votre rôle le permet, les réglages de la plateforme.</p>
                    </div>
                    <div class="page-head__actions">
                        <button class="btn btn--secondary btn--sm" type="button" data-logout>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                            Se déconnecter
                        </button>
                    </div>
                </div>

                <?php if ($motDePasseProvisoire): ?>
                    <div class="notice notice--warning">Votre mot de passe est provisoire. Définissez un nouveau mot de passe avant de continuer.</div>
                <?php endif; ?>

                <div class="grid grid--halves" style="align-items: start;">
                    <section class="panel" aria-labelledby="profil-title">
                        <div class="panel__header">
                            <h2 class="panel__title" id="profil-title">Mon profil</h2>
                            <span class="text-3" style="font-size: 12px;"><?php echo e((string) ($user['username'] ?? '')); ?></span>
                        </div>
                        <form id="profile-form" class="panel__body">
                            <div class="form-grid">
                                <div class="field">
                                    <label class="field__label" for="profile-firstname">Prénom</label>
                                    <input class="field__input" id="profile-firstname" name="first_name" type="text" maxlength="80" required value="<?php echo e((string) ($user['first_name'] ?? '')); ?>">
                                </div>
                                <div class="field">
                                    <label class="field__label" for="profile-lastname">Nom</label>
                                    <input class="field__input" id="profile-lastname" name="last_name" type="text" maxlength="80" required value="<?php echo e((string) ($user['last_name'] ?? '')); ?>">
                                </div>
                                <div class="field field--full">
                                    <label class="field__label" for="profile-email">Adresse e-mail</label>
                                    <input class="field__input" id="profile-email" name="email" type="email" required value="<?php echo e((string) ($user['email'] ?? '')); ?>">
                                </div>
                                <div class="field">
                                    <label class="field__label" for="profile-phone">Téléphone</label>
                                    <input class="field__input" id="profile-phone" name="phone" type="tel" value="<?php echo e((string) ($user['phone'] ?? '')); ?>">
                                </div>
                                <div class="field">
                                    <label class="field__label" for="profile-job">Fonction</label>
                                    <input class="field__input" id="profile-job" name="job_title" type="text" value="<?php echo e((string) ($user['job_title'] ?? '')); ?>">
                                </div>
                            </div>
                            <div class="form-actions">
                                <span class="field__hint" id="profile-feedback" role="status" aria-live="polite" style="margin-right: auto;"></span>
                                <button class="btn btn--primary" type="submit" id="profile-submit">Enregistrer le profil</button>
                            </div>
                        </form>
                    </section>

                    <section class="panel" aria-labelledby="password-title">
                        <div class="panel__header">
                            <h2 class="panel__title" id="password-title">Mot de passe</h2>
                        </div>
                        <form id="password-form" class="panel__body">
                            <div class="form-grid">
                                <div class="field field--full">
                                    <label class="field__label" for="current_password">Mot de passe actuel</label>
                                    <input class="field__input" id="current_password" name="current_password" type="password" autocomplete="current-password" required>
                                </div>
                                <div class="field">
                                    <label class="field__label" for="new_password">Nouveau mot de passe</label>
                                    <input class="field__input" id="new_password" name="new_password" type="password" autocomplete="new-password" minlength="12" required>
                                </div>
                                <div class="field">
                                    <label class="field__label" for="confirm_password">Confirmation</label>
                                    <input class="field__input" id="confirm_password" name="confirm_password" type="password" autocomplete="new-password" required>
                                </div>
                                <p class="field__hint field--full" style="grid-column: 1 / -1;"><?php echo e(\App\Core\PasswordPolicy::describe()); ?></p>
                            </div>
                            <div class="form-actions">
                                <span class="field__hint" id="password-feedback" role="status" aria-live="polite" style="margin-right: auto;"></span>
                                <button class="btn btn--primary" type="submit" id="password-submit">Mettre à jour le mot de passe</button>
                            </div>
                        </form>
                    </section>
                </div>

                <?php if ($peutVoirSysteme): ?>
                <section class="panel mt-16" aria-labelledby="system-title">
                    <div class="panel__header">
                        <div>
                            <h2 class="panel__title" id="system-title">Paramètres système</h2>
                            <p class="text-3" style="margin: 4px 0 0; font-size: 12.5px;">Ces réglages sont enregistrés en base et utilisés par les moteurs d’alerte, de prévision et d’audit.</p>
                        </div>
                        <?php if (!$peutModifierSysteme): ?>
                            <span class="badge badge--neutral">Lecture seule</span>
                        <?php endif; ?>
                    </div>
                    <form id="system-form" class="panel__body">
                        <?php if (empty($categories)): ?>
                            <p class="field__hint">Aucun paramètre modifiable n’est disponible.</p>
                        <?php else: ?>
                            <div class="settings-groups">
                                <?php foreach ($categories as $cat => $items): ?>
                                    <fieldset class="settings-group">
                                        <legend><?php echo e($categoryLabels[$cat] ?? ucfirst((string) $cat)); ?></legend>
                                        <div class="form-grid">
                                            <?php foreach ($items as $p): ?>
                                                <?php $id = 'set-' . preg_replace('/[^a-z0-9]+/i', '-', $p['key']); ?>
                                                <div class="field">
                                                    <label class="field__label" for="<?php echo e($id); ?>"><?php echo e($p['label']); ?></label>
                                                    <?php if (in_array($p['type'], ['BOOL', 'BOOLEAN'], true)): ?>
                                                        <select class="field__input" id="<?php echo e($id); ?>" name="<?php echo e($p['key']); ?>" data-type="BOOLEAN" <?php echo $peutModifierSysteme ? '' : 'disabled'; ?>>
                                                            <option value="1"<?php echo in_array(strtolower($p['value']), ['1', 'true', 'oui', 'yes'], true) ? ' selected' : ''; ?>>Activé</option>
                                                            <option value="0"<?php echo in_array(strtolower($p['value']), ['1', 'true', 'oui', 'yes'], true) ? '' : ' selected'; ?>>Désactivé</option>
                                                        </select>
                                                    <?php elseif (in_array($p['type'], ['INT', 'INTEGER', 'FLOAT', 'DECIMAL'], true)): ?>
                                                        <input class="field__input" id="<?php echo e($id); ?>" name="<?php echo e($p['key']); ?>" type="number" step="<?php echo in_array($p['type'], ['INT', 'INTEGER'], true) ? '1' : 'any'; ?>" value="<?php echo e($p['value']); ?>" data-type="<?php echo e($p['type']); ?>" <?php echo $peutModifierSysteme ? '' : 'disabled'; ?>>
                                                    <?php else: ?>
                                                        <input class="field__input" id="<?php echo e($id); ?>" name="<?php echo e($p['key']); ?>" type="text" value="<?php echo e($p['value']); ?>" data-type="<?php echo e($p['type']); ?>" <?php echo $peutModifierSysteme ? '' : 'disabled'; ?>>
                                                    <?php endif; ?>
                                                    <?php if ($p['description'] !== ''): ?><p class="field__hint"><?php echo e($p['description']); ?></p><?php endif; ?>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </fieldset>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($peutModifierSysteme && !empty($categories)): ?>
                            <div class="form-actions">
                                <span class="field__hint" id="system-feedback" role="status" aria-live="polite" style="margin-right: auto;"></span>
                                <button class="btn btn--primary" type="submit" id="system-submit">Enregistrer les paramètres</button>
                            </div>
                        <?php endif; ?>
                    </form>
                </section>
                <?php endif; ?>
            </div>
        </main>
    </div>
    <div class="app-scrim" data-sidebar-close hidden></div>
</div>

<script type="module">
    import { apiCall, notify, notifyError, responseMessage } from '/assets/js/ui/actions.js';

    function showFeedback(el, text, ok) {
        if (!el) return;
        el.textContent = text;
        el.style.color = ok ? 'var(--state-success)' : 'var(--state-danger)';
    }

    function firstDetail(err) {
        if (err && err.details) {
            const first = Object.values(err.details)[0];
            if (Array.isArray(first) && first.length) return String(first[0]);
            if (typeof first === 'string') return first;
        }
        return err && err.message ? String(err.message) : 'La mise à jour a échoué.';
    }

    /* Profil */
    const profileForm = document.getElementById('profile-form');
    profileForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const feedback = document.getElementById('profile-feedback');
        const btn = document.getElementById('profile-submit');
        const data = Object.fromEntries(new FormData(profileForm).entries());
        delete data._csrf;
        btn.disabled = true;
        try {
            const res = await apiCall('PUT', 'auth/profile', data);
            showFeedback(feedback, responseMessage(res, 'Profil mis à jour.'), true);
            notify('Profil enregistré.', 'success');
            window.setTimeout(() => window.location.reload(), 700);
        } catch (err) {
            showFeedback(feedback, firstDetail(err), false);
            notifyError(err, 'Mise à jour impossible');
        } finally {
            btn.disabled = false;
        }
    });

    /* Mot de passe */
    const passwordForm = document.getElementById('password-form');
    passwordForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const feedback = document.getElementById('password-feedback');
        const btn = document.getElementById('password-submit');
        const data = Object.fromEntries(new FormData(passwordForm).entries());
        delete data._csrf;
        if (data.new_password !== data.confirm_password) {
            showFeedback(feedback, 'Les deux mots de passe ne correspondent pas.', false);
            return;
        }
        btn.disabled = true;
        try {
            const res = await apiCall('POST', 'auth/password', data);
            showFeedback(feedback, responseMessage(res, 'Mot de passe mis à jour.'), true);
            notify('Mot de passe mis à jour.', 'success');
            passwordForm.reset();
        } catch (err) {
            showFeedback(feedback, firstDetail(err), false);
            notifyError(err, 'Mise à jour impossible');
        } finally {
            btn.disabled = false;
        }
    });

    /* Paramètres système */
    const systemForm = document.getElementById('system-form');
    systemForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const feedback = document.getElementById('system-feedback');
        const btn = document.getElementById('system-submit');
        if (btn?.disabled) return;
        const payload = {};
        systemForm.querySelectorAll('[data-type]').forEach((el) => {
            if (el.disabled) return;
            const type = el.dataset.type;
            let value = el.value;
            if (type === 'BOOLEAN' || type === 'BOOL') value = value === '1' || value === 'true';
            else if (type === 'INTEGER' || type === 'INT') value = parseInt(value, 10) || 0;
            else if (type === 'DECIMAL' || type === 'FLOAT') value = Number(String(value).replace(',', '.')) || 0;
            payload[el.name] = value;
        });
        if (btn) btn.disabled = true;
        try {
            const res = await apiCall('PUT', 'admin/settings', { settings: payload });
            showFeedback(feedback, responseMessage(res, 'Paramètres enregistrés.'), true);
            notify('Paramètres enregistrés.', 'success');
        } catch (err) {
            showFeedback(feedback, firstDetail(err), false);
            notifyError(err, 'Enregistrement impossible');
        } finally {
            if (btn) btn.disabled = false;
        }
    });
</script>
</body>
</html>
