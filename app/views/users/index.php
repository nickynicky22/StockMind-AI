<?php
/**
 * Utilisateurs — comptes et rôles (administration).
 *
 * Données servies par la route /users (AdminController::users).
 *   $utilisateurs  lignes users + roles, role_codes
 *   $meta          pagination
 */

$utilisateurs = $utilisateurs ?? [];
$meta         = $meta ?? [];
$peutReset    = \App\Core\Rbac::can('users.reset_password');
$peutCreer    = \App\Core\Rbac::can('users.create');
$peutModifier = \App\Core\Rbac::can('users.update');
$peutSupprimer = \App\Core\Rbac::can('users.delete');
$roles        = $roles ?? [];
$moiMeme      = (int) \App\Core\Auth::id();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Utilisateurs — StockMind AI</title>
    <link rel="icon" type="image/svg+xml" href="/assets/img/favicon.svg">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <link rel="stylesheet" href="/assets/css/redesign.css">
    <link rel="stylesheet" href="/assets/css/design-system.css">
    <link rel="stylesheet" href="/assets/css/page-table.css">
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
                    <h1>Utilisateurs</h1>
                    <span class="page-head__hint"><?php echo (int) ($meta['total'] ?? count($utilisateurs)); ?> compte(s)</span>
                    <?php if ($peutCreer): ?>
                        <button class="btn btn--primary" type="button" id="user-new-toggle">Nouvel utilisateur</button>
                    <?php endif; ?>
                </div>

                <div class="alert alert--neutral" id="user-feedback" role="status" aria-live="polite" hidden style="margin-bottom: var(--sp-12);"></div>

                <?php if ($peutCreer): ?>
                <section class="panel" id="user-create-panel" hidden style="margin-bottom: var(--sp-16);">
                    <div class="panel__header"><h2 class="panel__title">Nouvel utilisateur</h2></div>
                    <form class="panel__body" id="user-create-form">
                        <div class="form-grid">
                            <div class="field">
                                <label class="field__label" for="nu-username">Identifiant</label>
                                <input class="field__input" id="nu-username" name="username" required minlength="3" maxlength="60" autocomplete="off">
                            </div>
                            <div class="field">
                                <label class="field__label" for="nu-email">Adresse e-mail</label>
                                <input class="field__input" id="nu-email" name="email" type="email" required maxlength="190">
                            </div>
                            <div class="field">
                                <label class="field__label" for="nu-first">Prénom</label>
                                <input class="field__input" id="nu-first" name="first_name" required maxlength="80">
                            </div>
                            <div class="field">
                                <label class="field__label" for="nu-last">Nom</label>
                                <input class="field__input" id="nu-last" name="last_name" required maxlength="80">
                            </div>
                            <div class="field">
                                <label class="field__label" for="nu-job">Fonction</label>
                                <input class="field__input" id="nu-job" name="job_title" maxlength="120">
                            </div>
                            <div class="field">
                                <label class="field__label" for="nu-dept">Service</label>
                                <input class="field__input" id="nu-dept" name="department" maxlength="120">
                            </div>
                            <div class="field">
                                <label class="field__label" for="nu-password">Mot de passe provisoire</label>
                                <input class="field__input" id="nu-password" name="password" type="password" required minlength="12" autocomplete="new-password">
                                <p class="field__hint">12 caractères minimum : majuscule, minuscule, chiffre et caractère spécial. L’utilisateur devra le changer à sa première connexion.</p>
                            </div>
                        </div>
                        <fieldset style="margin-top: var(--sp-12); border: 0; padding: 0;">
                            <legend class="field__label">Rôles</legend>
                            <div style="display: flex; flex-wrap: wrap; gap: var(--sp-12);">
                                <?php foreach ($roles as $role): ?>
                                    <label class="checkbox">
                                        <input type="checkbox" class="nu-role" name="role_codes[]" value="<?php echo htmlspecialchars((string) $role['code']); ?>">
                                        <span class="checkbox__text"><?php echo htmlspecialchars((string) $role['name']); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>
                        <div class="form-actions">
                            <button class="btn btn--primary" type="submit" id="nu-submit">Créer l’utilisateur</button>
                            <button class="btn btn--ghost" type="button" id="nu-cancel">Annuler</button>
                        </div>
                    </form>
                </section>
                <?php endif; ?>

                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th scope="col">Nom</th>
                                <th scope="col">Identifiant</th>
                                <th scope="col">E-mail</th>
                                <th scope="col">Rôles</th>
                                <th scope="col">Service</th>
                                <th scope="col">Statut</th>
                                <th scope="col">Dernière connexion</th>
                                <?php if ($peutModifier || $peutReset || $peutSupprimer): ?><th scope="col">Actions</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($utilisateurs as $u): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars(trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? '')) ?: (string) ($u['username'] ?? '—')); ?></td>
                                    <td class="mono"><?php echo htmlspecialchars((string) ($u['username'] ?? '—')); ?></td>
                                    <td><?php echo htmlspecialchars((string) ($u['email'] ?? '—')); ?></td>
                                    <td><?php echo htmlspecialchars((string) ($u['roles'] ?? '—')); ?></td>
                                    <td><?php echo htmlspecialchars((string) ($u['department'] ?? '—')); ?></td>
                                    <td>
                                        <span class="status-pill <?php echo ((int) ($u['is_active'] ?? 0)) === 1 ? 'status-pill--ok' : 'status-pill--danger'; ?>">
                                            <span class="dot"></span><?php echo ((int) ($u['is_active'] ?? 0)) === 1 ? 'Actif' : 'Désactivé'; ?>
                                        </span>
                                    </td>
                                    <td><?php echo htmlspecialchars((string) ($u['last_login_at'] ?? 'jamais')); ?></td>
                                    <?php if ($peutModifier || $peutReset || $peutSupprimer): ?>
                                        <td>
                                            <div class="row-actions" style="opacity: 1; gap: var(--sp-4);">
                                            <?php if ($peutModifier && (int) $u['id'] !== $moiMeme): ?>
                                                <button class="btn btn--sm btn--ghost" type="button" data-toggle="<?php echo (int) $u['id']; ?>" data-active="<?php echo (int) ($u['is_active'] ?? 0); ?>"><?php echo ((int) ($u['is_active'] ?? 0)) === 1 ? 'Désactiver' : 'Activer'; ?></button>
                                            <?php endif; ?>
                                            <?php if ($peutReset): ?>
                                                <button class="btn btn--sm btn--ghost" type="button" data-reset="<?php echo (int) $u['id']; ?>" data-user="<?php echo htmlspecialchars((string) ($u['username'] ?? '')); ?>" title="Réinitialiser le mot de passe de ce compte">Réinitialiser</button>
                                            <?php endif; ?>
                                            <?php if ($peutSupprimer && (int) $u['id'] !== $moiMeme): ?>
                                                <button class="btn btn--sm btn--danger" type="button" data-delete-user="<?php echo (int) $u['id']; ?>" data-username="<?php echo htmlspecialchars((string) ($u['username'] ?? '')); ?>">Supprimer</button>
                                            <?php endif; ?>
                                            </div>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ((int) ($meta['total_pages'] ?? 1) > 1): ?>
                    <div class="pagination">
                        <span class="pagination__count">Page <?php echo (int) ($meta['page'] ?? 1); ?>/<?php echo (int) ($meta['total_pages'] ?? 1); ?></span>
                        <div class="pagination__nav">
                            <a class="btn btn--sm btn--secondary" href="/users?page=<?php echo max(1, (int) ($meta['page'] ?? 1) - 1); ?>">Précédent</a>
                            <a class="btn btn--sm btn--primary" href="/users?page=<?php echo (int) ($meta['page'] ?? 1) + 1; ?>">Suivant</a>
                        </div>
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

    const panneau = document.getElementById('user-create-panel');
    const boutonNouveau = document.getElementById('user-new-toggle');
    const formulaire = document.getElementById('user-create-form');
    const retour = document.getElementById('user-feedback');

    // Affiche un message dans le bandeau unique de la page.
    const message = (texte, ok) => {
        if (!retour) return;
        retour.hidden = false;
        retour.className = 'alert alert--' + (ok ? 'success' : 'danger');
        retour.textContent = texte;
    };

    // Appel API JSON : renvoie { res, data }, lève une erreur explicite si la requête échoue.
    const appel = async (url, method, corps) => {
        const init = {
            method,
            headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        };
        if (corps !== undefined) init.body = JSON.stringify(corps);
        const res = await fetch(url, init);
        const data = await res.json().catch(() => null);
        if (!res.ok) throw new Error(erreurDetail(data, res.status));
        return data;
    };

    // Message d'erreur API, avec le premier détail de validation s'il existe.
    const erreurDetail = (data, status) => {
        let detail = data?.error?.message || 'La requête a échoué (HTTP ' + status + ').';
        const details = data?.error?.details;
        if (details && typeof details === 'object') {
            const premier = Object.values(details)[0];
            if (Array.isArray(premier) && premier.length) detail = String(premier[0]);
            else if (typeof premier === 'string') detail = premier;
        }
        return detail;
    };

    const ouvrirPanneau = (ouvert) => {
        if (panneau) panneau.hidden = !ouvert;
        if (boutonNouveau) boutonNouveau.textContent = ouvert ? 'Fermer le formulaire' : 'Nouvel utilisateur';
        if (ouvert && panneau) panneau.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    };

    boutonNouveau?.addEventListener('click', () => {
        if (!panneau) return;
        ouvrirPanneau(panneau.hidden);
    });
    document.getElementById('nu-cancel')?.addEventListener('click', () => ouvrirPanneau(false));

    const rechargerApres = (delai) => window.setTimeout(() => window.location.reload(), delai);

    // Création d'un utilisateur.
    formulaire?.addEventListener('submit', async (evenement) => {
        evenement.preventDefault();
        const submit = document.getElementById('nu-submit');
        const roleCodes = Array.from(formulaire.querySelectorAll('.nu-role:checked')).map((c) => c.value);
        if (roleCodes.length === 0) {
            message('Sélectionnez au moins un rôle.', false);
            return;
        }
        const payload = {
            username: formulaire.querySelector('#nu-username').value.trim(),
            email: formulaire.querySelector('#nu-email').value.trim(),
            first_name: formulaire.querySelector('#nu-first').value.trim(),
            last_name: formulaire.querySelector('#nu-last').value.trim(),
            job_title: formulaire.querySelector('#nu-job').value.trim(),
            department: formulaire.querySelector('#nu-dept').value.trim(),
            password: formulaire.querySelector('#nu-password').value,
            role_codes: roleCodes,
        };
        if (submit) submit.disabled = true;
        message('Création en cours…', true);
        try {
            const data = await appel('/api/admin/users', 'POST', payload);
            message(data?.message || 'Utilisateur créé.', true);
            rechargerApres(700);
        } catch (e) {
            message(e.message || 'La création a échoué.', false);
        } finally {
            if (submit) submit.disabled = false;
        }
    });

    // Activation / désactivation d'un compte.
    document.querySelectorAll('[data-toggle]').forEach((bouton) => {
        bouton.addEventListener('click', async () => {
            const actif = bouton.dataset.active === '1';
            if (!window.confirm(actif ? 'Désactiver ce compte ?' : 'Réactiver ce compte ?')) return;
            bouton.disabled = true;
            try {
                const data = await appel('/api/admin/users/' + bouton.dataset.toggle + '/toggle', 'POST', {});
                message(data?.message || 'Statut du compte mis à jour.', true);
                rechargerApres(500);
            } catch (e) {
                message(e.message || 'Le changement de statut a échoué.', false);
                bouton.disabled = false;
            }
        });
    });

    // Suppression définitive d'un compte (jamais le sien).
    document.querySelectorAll('[data-delete-user]').forEach((bouton) => {
        bouton.addEventListener('click', async () => {
            const nom = bouton.dataset.username || '';
            if (!window.confirm('Supprimer définitivement le compte « ' + nom + ' » ? Cette action est irréversible.')) return;
            bouton.disabled = true;
            try {
                const data = await appel('/api/admin/users/' + bouton.dataset.deleteUser, 'DELETE');
                message(data?.message || 'Utilisateur supprimé.', true);
                rechargerApres(600);
            } catch (e) {
                message(e.message || 'La suppression a échoué.', false);
                bouton.disabled = false;
            }
        });
    });

    // Réinitialisation d'un mot de passe : nouveau mot de passe saisi par
    // l'administrateur (l'utilisateur devra le changer à sa prochaine connexion).
    document.querySelectorAll('[data-reset]').forEach((bouton) => {
        bouton.addEventListener('click', async () => {
            const username = bouton.dataset.user;
            const motDePasse = window.prompt('Nouveau mot de passe pour « ' + username + ' » (12 caractères minimum : majuscule, minuscule, chiffre, caractère spécial) :');
            if (!motDePasse) return;
            if (motDePasse.length < 12) {
                message('Le mot de passe doit contenir au moins 12 caractères, avec majuscule, minuscule, chiffre et caractère spécial.', false);
                return;
            }
            bouton.disabled = true;
            try {
                await appel('/api/admin/users/' + bouton.dataset.reset + '/reset-password', 'POST', { password: motDePasse });
                message('Mot de passe réinitialisé. L’utilisateur devra le changer à sa prochaine connexion.', true);
            } catch (e) {
                message(e.message || 'La réinitialisation a échoué.', false);
            } finally {
                bouton.disabled = false;
            }
        });
    });
</script>
</body>
</html>
