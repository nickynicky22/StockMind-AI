<?php
$documents = $documents ?? [];
$meta      = $meta ?? [];
$state     = $state ?? 'data';
$fichiers  = $fichiers ?? [];
$peutGerer = $peutGerer ?? false;
$lienPagination = static fn (int $page): string => '/documents?' . http_build_query(['page' => $page]);
$csrf = \App\Core\Auth::csrfToken();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?php echo htmlspecialchars($csrf); ?>">
    <title>Documentation — StockMind AI</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>📚</text></svg>">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <style>
        .table-wrap { overflow-x: auto; border: 1px solid var(--border-1); border-radius: var(--r-md); background: var(--surface-1); }
        .table { width: 100%; border-collapse: collapse; font-size: var(--fs-13); }
        .table th { text-align: left; padding: var(--sp-12) var(--sp-16); background: var(--surface-2); border-bottom: 1px solid var(--border-1); white-space: nowrap; }
        .table td { padding: var(--sp-12) var(--sp-16); border-bottom: 1px solid var(--border-subtle); vertical-align: top; }
        .pagination { display: flex; align-items: center; justify-content: space-between; gap: var(--sp-12); margin-top: var(--sp-16); flex-wrap: wrap; }
        .pagination__count { font-size: var(--fs-13); color: var(--text-2); }
        .empty { padding: var(--sp-40) var(--sp-24); text-align: center; color: var(--text-3); }
        .file-list { list-style: none; margin: 0 0 var(--sp-8); padding: 0; display: grid; gap: var(--sp-6); }
        .file-list li { display: flex; align-items: center; gap: var(--sp-8); flex-wrap: wrap; }
        .file-list a { color: var(--text-link); font-weight: var(--fw-medium); }
        .file-list small { color: var(--text-3); }
        .file-form { display: flex; align-items: center; gap: var(--sp-6); flex-wrap: wrap; }
        .file-form input[type=file] { max-width: 190px; font-size: 11px; }
        .file-error { color: var(--state-danger); font-size: var(--fs-12); }
    </style>
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="app" data-sidebar="compact">
    <?php include __DIR__ . '/../partials/sidebar.php'; ?>
    <div class="app-main">
        <?php $scope = 'Documentation'; include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content" id="main" tabindex="0">
            <div class="app-content__inner">
                <div class="page-header">
                    <div class="page-header__main">
                        <h1 class="page-header__title">Documentation</h1>
                        <p class="page-header__description">Base documentaire RAG et fichiers joints.</p>
                    </div>
                </div>

                <?php if ($documents === []): ?>
                    <div class="empty"><p>Aucun document.</p></div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Titre</th>
                                    <th>Source</th>
                                    <th>Catégorie</th>
                                    <th>Fichiers</th>
                                    <th>Créé</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($documents as $d): ?>
                                <?php $liste = $fichiers[(int) ($d['id'] ?? 0)] ?? []; ?>
                                <tr>
                                    <td><?php echo htmlspecialchars((string) ($d['title'] ?? '—')); ?></td>
                                    <td><?php echo htmlspecialchars((string) ($d['source'] ?? '—')); ?></td>
                                    <td><?php echo htmlspecialchars((string) ($d['category'] ?? '—')); ?></td>
                                    <td>
                                        <?php if ($liste !== []): ?>
                                            <ul class="file-list">
                                                <?php foreach ($liste as $f): ?>
                                                    <li>
                                                        <a href="<?php echo htmlspecialchars((string) $f['download_url']); ?>" download>
                                                            <?php echo htmlspecialchars((string) $f['original_name']); ?>
                                                        </a>
                                                        <small><?php echo number_format((int) $f['size_bytes'] / 1024, 1, ',', ' '); ?> Ko</small>
                                                        <?php if ($peutGerer): ?>
                                                            <button class="btn btn--sm btn--ghost file-delete" type="button"
                                                                    data-uuid="<?php echo htmlspecialchars((string) $f['uuid']); ?>"
                                                                    aria-label="Supprimer <?php echo htmlspecialchars((string) $f['original_name']); ?>">Supprimer</button>
                                                        <?php endif; ?>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ul>
                                        <?php else: ?>
                                            <small class="text-3">Aucun fichier</small>
                                        <?php endif; ?>

                                        <?php if ($peutGerer): ?>
                                            <form class="file-form" data-document="<?php echo (int) ($d['id'] ?? 0); ?>">
                                                <input type="file" name="file" required
                                                       accept=".pdf,.png,.jpg,.jpeg,.webp,.txt,.csv,.xls,.xlsx,.doc,.docx">
                                                <button class="btn btn--sm btn--secondary" type="submit">Joindre</button>
                                                <span class="file-error" role="status" aria-live="polite"></span>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars(dt((string) ($d['created_at'] ?? ''))); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if (!empty($meta['total_pages'])): ?>
                        <div class="pagination">
                            <span class="pagination__count">Page <?php echo (int) $meta['page']; ?>/<?php echo (int) $meta['total_pages']; ?> · <?php echo (int) $meta['total']; ?></span>
                            <div class="pagination__nav">
                                <?php if ((int) $meta['page'] > 1): ?>
                                    <a class="btn btn--sm btn--secondary" href="<?php echo htmlspecialchars($lienPagination((int) $meta['page'] - 1)); ?>">Précédent</a>
                                <?php endif; ?>
                                <?php if ((int) $meta['page'] < (int) $meta['total_pages']): ?>
                                    <a class="btn btn--sm btn--primary" href="<?php echo htmlspecialchars($lienPagination((int) $meta['page'] + 1)); ?>">Suivant</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </main>
    </div>
    <div class="app-scrim" data-sidebar-close hidden></div>
</div>
<script type="module" src="/assets/js/core/dom.js"></script>
<script type="module" src="/assets/js/ui/menu.js"></script>
<script type="module">import { initTheme } from '/assets/js/ui/theme.js'; initTheme();</script>
<script>
    (function () {
        const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

        document.querySelectorAll('.file-form').forEach((form) => {
            form.addEventListener('submit', async (event) => {
                event.preventDefault();
                const error = form.querySelector('.file-error');
                const button = form.querySelector('button');
                error.textContent = '';
                button.disabled = true;
                button.textContent = 'Envoi…';

                const data = new FormData(form);
                data.append('_csrf', csrf);

                try {
                    const response = await fetch('/api/documents/' + form.dataset.document + '/files', {
                        method: 'POST',
                        body: data,
                        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf },
                    });
                    const payload = await response.json();
                    if (!response.ok) {
                        throw new Error(payload?.error?.message || 'Le téléversement a échoué.');
                    }
                    window.location.reload();
                } catch (e) {
                    error.textContent = e.message || 'Le téléversement a échoué.';
                    button.disabled = false;
                    button.textContent = 'Joindre';
                }
            });
        });

        document.querySelectorAll('.file-delete').forEach((button) => {
            button.addEventListener('click', async () => {
                if (!window.confirm('Supprimer ce fichier ?')) return;
                button.disabled = true;
                try {
                    const response = await fetch('/api/files/' + button.dataset.uuid, {
                        method: 'DELETE',
                        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf },
                    });
                    if (!response.ok) {
                        const payload = await response.json();
                        throw new Error(payload?.error?.message || 'La suppression a échoué.');
                    }
                    window.location.reload();
                } catch (e) {
                    window.alert(e.message || 'La suppression a échoué.');
                    button.disabled = false;
                }
            });
        });
    })();
</script>
</body>
</html>
