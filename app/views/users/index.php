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
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Utilisateurs — StockMind AI</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>👥</text></svg>">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <link rel="stylesheet" href="/assets/css/page-table.css">
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="app" data-sidebar="compact">
    <?php include __DIR__ . '/../partials/sidebar.php'; ?>
    <div class="app-main">
        <?php include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content" id="main" tabindex="0">
            <div class="app-content__inner">
                <div class="page-head">
                    <h1>Utilisateurs</h1>
                    <span class="page-head__hint"><?php echo (int) ($meta['total'] ?? count($utilisateurs)); ?> compte(s)</span>
                </div>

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
                                <?php if ($peutReset): ?><th scope="col"></th><?php endif; ?>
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
                                    <?php if ($peutReset): ?>
                                        <td>
                                            <button class="btn btn--sm btn--ghost" type="button" data-reset="<?php echo (int) $u['id']; ?>" data-user="<?php echo htmlspecialchars((string) ($u['username'] ?? '')); ?>">Réinitialiser le mot de passe</button>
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
    

    // Réinitialisation d'un mot de passe : nouveau mot de passe saisi par
    // l'administrateur (l'utilisateur devra le changer à sa prochaine connexion).
    document.querySelectorAll('[data-reset]').forEach((button) => {
        button.addEventListener('click', async () => {
            const id = button.dataset.reset;
            const username = button.dataset.user;
            const motDePasse = window.prompt('Nouveau mot de passe pour « ' + username + ' » (10 caractères minimum) :');
            if (!motDePasse) return;
            if (motDePasse.length < 10) { window.alert('Le mot de passe doit contenir au moins 10 caractères.'); return; }
            button.disabled = true;
            try {
                const res = await fetch('/api/admin/users/' + id + '/reset-password', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify({ password: motDePasse }),
                });
                const data = await res.json().catch(() => null);
                if (res.ok) {
                    window.alert('Mot de passe réinitialisé. L\'utilisateur devra le changer à sa prochaine connexion.');
                } else {
                    window.alert(data?.error?.message || 'La réinitialisation a échoué.');
                }
            } catch {
                window.alert('La réinitialisation a échoué.');
            } finally {
                button.disabled = false;
            }
        });
    });
</script>
</body>
</html>

