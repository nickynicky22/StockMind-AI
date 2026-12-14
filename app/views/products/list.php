<?php
/**
 * Produits — liste des produits.
 *
 * Consomme l'API : GET /api/catalog/products
 *
 * Comporte les 5 cas d'erreur standards :
 *   401  → session expirée, redirection vers /login
 *   403  → permission manquante (products.view)
 *   409  → état métier bloqué
 *   422  → données invalides côté client/serveur
 *   500  → erreur serveur
 */

$state = $state ?? 'loading'; // loading | error | empty | data
$error = $error ?? null;
$products = $products ?? [];
$meta = $meta ?? [];
$search = $search ?? '';
$filters = $filters ?? [];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?php echo htmlspecialchars(\App\Core\Auth::csrfToken() ?? ''); ?>">
    <title>Produits — StockMind AI</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>📦</text></svg>">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <style>
        .table-wrap { overflow-x: auto; border: 1px solid var(--border-1); border-radius: var(--r-md); background-color: var(--surface-1); }
        .table { width: 100%; border-collapse: collapse; font-size: var(--fs-13); }
        .table th { text-align: left; padding: var(--sp-12) var(--sp-16); background-color: var(--surface-2); font-weight: var(--fw-medium); border-bottom: 1px solid var(--border-1); white-space: nowrap; }
        .table td { padding: var(--sp-12) var(--sp-16); border-bottom: 1px solid var(--border-subtle); white-space: nowrap; }
        .table tbody tr:hover { background-color: var(--surface-hover); }
        .actions { display: flex; gap: var(--sp-6); flex-wrap: wrap; }
        .toolbar { display: flex; gap: var(--sp-8); flex-wrap: wrap; align-items: center; margin-bottom: var(--sp-16); }
        .toolbar__search { flex: 1 1 280px; display: flex; gap: var(--sp-4); }
        .toolbar__search input { flex: 1; }
        .state-badge { display: inline-flex; align-items: center; gap: 6px; padding: 2px var(--sp-8); border-radius: var(--r-full); font-size: var(--fs-12); font-weight: var(--fw-medium); text-transform: uppercase; letter-spacing: var(--ls-wide); }
        .state-badge .icon { width: 14px; height: 14px; }
        .pagination { display: flex; align-items: center; justify-content: space-between; gap: var(--sp-12); margin-top: var(--sp-16); }
        .pagination__count { font-size: var(--fs-13); color: var(--text-2); }
        .pagination__nav { display: flex; gap: var(--sp-4); }
        .empty { padding: var(--sp-40) var(--sp-24); text-align: center; color: var(--text-3); }
        .back-link { display: inline-flex; align-items: center; gap: var(--sp-4); color: var(--text-link); font-size: var(--fs-13); text-decoration: none; }
    </style>
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="app" data-sidebar="compact">
    <?php include __DIR__ . '/../partials/sidebar.php'; ?>
    <div class="app-main">
        <header class="app-topbar">
            <div class="app-topbar__left">
                <button class="btn btn--icon btn--sm" id="menu-toggle" aria-label="Ouvrir la navigation"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 12h18M3 6h18M3 18h18"/></svg></button>
                <div class="app-topbar__scope">Produits</div>
            </div>
            <div class="app-topbar__right">
                <button class="btn btn--icon btn--sm" id="theme-selector" type="button" title="Basculer clair / sombre" aria-label="Basculer le thème clair ou sombre">☀️</button>
                <div class="btn-group">
                    <a class="btn btn--sm btn--secondary" href="/api/export/products?format=csv" title="Exporter en CSV" download>
                        <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg> CSV
                    </a>
                    <a class="btn btn--sm btn--secondary" href="/api/export/products?format=excel" title="Exporter en Excel" download>
                        <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg> Excel
                    </a>
                </div>
                <?php if (\App\Core\Rbac::can('products.create')): ?>
                    <button class="btn btn--sm btn--secondary" id="btn-open-import" type="button">
                        <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg> Importer CSV
                    </button>
                    <a class="btn btn--sm btn--primary" href="/products/form"><svg class="icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"/></svg>Ajouter</a>
                <?php endif; ?>
            </div>
        </header>
        <main class="app-content" id="main" tabindex="0">
            <div class="app-content__inner">
                <?php if ($state === 'loading'): ?>
                    <div class="loading"><span class="spinner"></span>Chargement des produits…</div>
                <?php elseif ($state === 'unauthorized'): ?>
                    <div class="error-banner">Session expirée — veuillez vous reconnecter.</div>
                    <script>window.location.href = '/login';</script>
                <?php elseif ($state === 'forbidden'): ?>
                    <div class="error-banner">Vous n'avez pas la permission d'accéder à cette liste (products.view).</div>
                <?php elseif ($state === 'error'): ?>
                    <div class="error-banner"><?php echo htmlspecialchars($error['message'] ?? 'Erreur'); ?></div>
                    <p class="text-13 text-3">Code <?php echo (int)$error['code'] ?? '0'; ?></p>
                <?php else: ?>
                    <div class="page-header">
                        <div class="page-header__main">
                            <h1 class="page-header__title">Produits</h1>
                            <p class="page-header__description">Référentiel des produits, variantes et articles commandables.</p>
                        </div>
                        <div class="page-header__actions">
                            <form class="toolbar" method="get" action="/products" role="search">
                                <div class="toolbar__search">
                                    <svg class="icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                                    <input type="search" id="search-input" name="search" aria-label="Rechercher un produit" placeholder="SKU, nom ou code-barres…" value="<?php echo htmlspecialchars($search); ?>">
                                </div>
                                <button class="btn btn--sm btn--secondary" type="submit">Rechercher</button>
                                <?php if ($search !== ''): ?><a class="btn btn--sm btn--ghost" href="/products">Réinitialiser</a><?php endif; ?>
                            </form>
                        </div>
                    </div>
                    <div class="table-wrap">
                        <table class="table">
                            <caption class="visually-hidden">Liste des produits</caption>
                            <thead>
                                <tr>
                                    <th>Produit</th>
                                    <th>Catégorie</th>
                                    <th>Référence</th>
                                    <th>Stock (disponible)</th>
                                    <th>Seuil</th>
                                    <th>Valeur</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($products === []): ?>
                                    <tr><td colspan="7"><div class="empty">Aucun produit ne correspond à la recherche.</div></td></tr>
                                <?php endif; ?>
                                <?php foreach ($products as $p): ?>
                                <tr>
                                    <td><div class="cluster"><div><b><?php echo htmlspecialchars($p['name'] ?? 'N/A'); ?></b><?php if (!empty($p['variant'])): ?><span class="text-13">· <?php echo htmlspecialchars($p['variant']); ?></span><?php endif; ?></div></div></td>
                                    <td><?php echo htmlspecialchars($p['category'] ?? '—'); ?></td>
                                    <td><?php echo htmlspecialchars($p['sku'] ?? '—'); ?></td>
                                    <td><?php echo htmlspecialchars(qty($p['qty_available'] ?? 0)); ?></td>
                                    <td><?php echo qty($p['min_stock'] ?? 0); ?></td>
                                    <td><?php echo htmlspecialchars(money($p['stock_value'] ?? 0)); ?></td>
                                    <td class="actions">
                                        <a class="btn btn--sm btn--ghost" href="/products/<?php echo (int)($p['id'] ?? 0); ?>"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"/></svg>Détail</a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php $pageCourante = (int) ($meta['page'] ?? 1); $totalPages = (int) ($meta['total_pages'] ?? 1); ?>
                    <?php if ($totalPages > 1): ?>
                        <div class="pagination">
                            <span class="pagination__count">Page <?php echo $pageCourante; ?>/<?php echo $totalPages; ?> · <?php echo (int) ($meta['total'] ?? 0); ?> produit(s)</span>
                            <div class="pagination__nav">
                                <?php if ($pageCourante > 1): ?><a class="btn btn--sm btn--secondary" href="/products?page=<?php echo $pageCourante - 1; ?><?php echo $search !== '' ? '&search=' . urlencode($search) : ''; ?>">Précédent</a><?php endif; ?>
                                <?php if ($pageCourante < $totalPages): ?><a class="btn btn--sm btn--secondary" href="/products?page=<?php echo $pageCourante + 1; ?><?php echo $search !== '' ? '&search=' . urlencode($search) : ''; ?>">Suivant</a><?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </main>
    </div>
    <div class="app-scrim" data-sidebar-close hidden></div>
</div>

<!-- Modal Importation CSV Produits avec aperçu des erreurs -->
<div class="modal" id="modal-import" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.6); z-index: 1000; align-items: center; justify-content: center; padding: var(--sp-16);">
    <div style="background: var(--surface-1); border: 1px solid var(--border-1); border-radius: var(--r-lg); max-width: 900px; width: 100%; max-height: 85vh; display: flex; flex-direction: column; box-shadow: var(--sh-xl);">
        <div style="padding: var(--sp-16); border-bottom: 1px solid var(--border-subtle); display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0; font-size: var(--fs-16);">Importer des produits (CSV)</h3>
            <button class="btn btn--icon btn--sm" id="btn-close-import" aria-label="Fermer"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
        </div>
        <div style="padding: var(--sp-16); overflow-y: auto; flex: 1;">
            <p class="text-13 text-2" style="margin-top: 0;">
                Téléversez un fichier CSV ou collez son contenu ci-dessous. Les en-têtes reconnus sont : <code>sku</code>, <code>name</code> (ou <code>nom</code>), <code>category</code>, <code>brand</code>, <code>purchase_price</code>, <code>selling_price</code>, <code>min_stock</code>, <code>max_stock</code>.
            </p>
            <div style="display: flex; gap: var(--sp-12); align-items: center; margin-bottom: var(--sp-12);">
                <input type="file" id="import-file-input" accept=".csv,text/csv,text/plain" style="font-size: var(--fs-13);">
                <button class="btn btn--sm btn--primary" id="btn-preview-import" type="button">Analyser le fichier</button>
            </div>
            <textarea id="import-csv-text" placeholder="...ou collez le contenu CSV ici avec séparateur point-virgule ou virgule" style="width: 100%; height: 90px; font-family: var(--font-mono); font-size: var(--fs-12); padding: var(--sp-8); border: 1px solid var(--border-2); border-radius: var(--r-md); background: var(--surface-2); color: var(--text-1);"></textarea>

            <div id="import-preview-section" style="display: none; margin-top: var(--sp-16);">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: var(--sp-8);">
                    <div style="display: flex; gap: var(--sp-8); align-items: center;">
                        <span class="badge" id="preview-total-badge">Total: 0</span>
                        <span class="badge badge--success" id="preview-valid-badge" style="background: rgba(22, 163, 74, 0.15); color: var(--state-success, #16a34a);">0 valides</span>
                        <span class="badge badge--danger" id="preview-error-badge" style="background: rgba(220, 38, 38, 0.15); color: var(--state-danger, #dc2626);">0 erreurs</span>
                    </div>
                    <button class="btn btn--sm btn--primary" id="btn-confirm-import" type="button" disabled>Valider et importer</button>
                </div>

                <div class="table-wrap" style="max-height: 38vh; overflow-y: auto;">
                    <table class="table" style="font-size: var(--fs-12);">
                        <thead>
                            <tr>
                                <th>Ligne</th>
                                <th>SKU</th>
                                <th>Désignation</th>
                                <th>Prix achat</th>
                                <th>Prix vente</th>
                                <th>État</th>
                                <th>Remarques / Erreurs</th>
                            </tr>
                        </thead>
                        <tbody id="preview-table-body"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script type="module" src="/assets/js/core/dom.js"></script>
<script type="module" src="/assets/js/ui/menu.js"></script>
<script type="module" src="/assets/js/core/format.js"></script>
<script type="module">
    import { initTheme } from '/assets/js/ui/theme.js';
    initTheme();

    const importModal = document.getElementById('modal-import');
    const openBtn = document.getElementById('btn-open-import');
    const closeBtn = document.getElementById('btn-close-import');
    const fileInput = document.getElementById('import-file-input');
    const textArea = document.getElementById('import-csv-text');
    const previewBtn = document.getElementById('btn-preview-import');
    const confirmBtn = document.getElementById('btn-confirm-import');
    const previewSection = document.getElementById('import-preview-section');
    const previewBody = document.getElementById('preview-table-body');
    const totalBadge = document.getElementById('preview-total-badge');
    const validBadge = document.getElementById('preview-valid-badge');
    const errorBadge = document.getElementById('preview-error-badge');

    let currentToken = '';
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

    if (openBtn) openBtn.addEventListener('click', () => { if (importModal) importModal.style.display = 'flex'; });
    if (closeBtn) closeBtn.addEventListener('click', () => { if (importModal) importModal.style.display = 'none'; });

    if (fileInput) {
        fileInput.addEventListener('change', async (e) => {
            const file = e.target.files[0];
            if (file) {
                const text = await file.text();
                if (textArea) textArea.value = text;
            }
        });
    }

    if (previewBtn) {
        previewBtn.addEventListener('click', async () => {
            const content = textArea.value.trim();
            if (!content) {
                window.alert('Veuillez sélectionner un fichier ou coller des lignes CSV.');
                return;
            }
            previewBtn.disabled = true;
            previewBtn.textContent = 'Analyse en cours…';
            try {
                const res = await fetch('/api/products/import/preview', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf },
                    body: JSON.stringify({ csv_content: content })
                });
                const json = await res.json();
                if (!res.ok || !json.data || !json.data.success) {
                    window.alert(json.data?.message || json.error?.message || 'Erreur lors de l\'analyse du CSV.');
                    return;
                }

                const d = json.data;
                currentToken = d.token || '';
                totalBadge.textContent = `${d.total} ligne(s)`;
                validBadge.textContent = `${d.valid_count} valide(s)`;
                errorBadge.textContent = `${d.error_count} erreur(s)`;

                confirmBtn.disabled = d.valid_count === 0;
                confirmBtn.textContent = `Valider et importer (${d.valid_count} valide(s))`;

                previewBody.innerHTML = '';
                (d.rows || []).forEach(r => {
                    const tr = document.createElement('tr');
                    const isOk = r.status === 'VALID';
                    tr.style.backgroundColor = isOk ? 'transparent' : 'rgba(220, 38, 38, 0.08)';
                    const errorsHtml = isOk
                        ? (r.is_update ? '<span style="color: var(--state-warning);">Mise à jour</span>' : '<span style="color: var(--state-success);">Nouveau</span>')
                        : `<strong style="color: var(--state-danger);">${r.errors.join(', ')}</strong>`;

                    tr.innerHTML = `
                        <td class="mono">${r.line}</td>
                        <td class="mono font-semibold">${r.sku || '—'}</td>
                        <td>${r.name || '—'}</td>
                        <td class="mono">${r.purchase_price} €</td>
                        <td class="mono">${r.selling_price} €</td>
                        <td><span class="status-pill ${isOk ? 'status-pill--ok' : 'status-pill--danger'}"><span class="dot"></span>${r.status}</span></td>
                        <td>${errorsHtml}</td>
                    `;
                    previewBody.appendChild(tr);
                });

                previewSection.style.display = 'block';
            } catch (err) {
                window.alert('Erreur réseau lors de la prévisualisation.');
            } finally {
                previewBtn.disabled = false;
                previewBtn.textContent = 'Analyser le fichier';
            }
        });
    }

    if (confirmBtn) {
        confirmBtn.addEventListener('click', async () => {
            if (!currentToken) return;
            confirmBtn.disabled = true;
            confirmBtn.textContent = 'Importation en cours…';
            try {
                const res = await fetch('/api/products/import/confirm', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf },
                    body: JSON.stringify({ token: currentToken })
                });
                const json = await res.json();
                if (res.ok) {
                    window.alert(json.data?.message || 'Importation terminée avec succès.');
                    window.location.reload();
                } else {
                    window.alert(json.error?.message || 'L\'importation a échoué.');
                }
            } catch (err) {
                window.alert('Erreur réseau lors de la confirmation.');
            } finally {
                confirmBtn.disabled = false;
            }
        });
    }
</script>
</body>
</html>

