<?php
/**
 * Produits — catalogue.
 * Actions réelles : recherche, pagination, création, modification, import CSV.
 */
$state    = $state ?? 'data';
$error    = $error ?? null;
$products = $products ?? [];
$meta     = $meta ?? [];
$search   = $search ?? '';
$canCreate = \App\Core\Rbac::can('products.create');

$page  = max(1, (int) ($meta['page'] ?? 1));
$pages = max(1, (int) ($meta['total_pages'] ?? 1));
$total = (int) ($meta['total'] ?? count($products));
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?php echo e(\App\Core\Auth::csrfToken() ?? ''); ?>">
    <title>Produits — StockMind AI</title>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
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
    <?php include __DIR__ . '/../partials/sidebar.php'; ?>
    <div class="app-main">
        <?php $scope = 'Produits'; include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content page-enter" id="main" tabindex="0">
            <div class="app-content__inner">

                <div class="page-head">
                    <div class="page-head__main">
                        <span class="page-head__eyebrow">Catalogue</span>
                        <h1 class="page-head__title">Produits</h1>
                        <p class="page-head__desc">Trouvez une référence, vérifiez son stock et modifiez sa fiche. Importez aussi votre catalogue en CSV.</p>
                    </div>
                    <div class="page-head__actions">
                        <a class="btn btn--secondary btn--sm" href="/api/export/products?format=csv" download>Exporter CSV</a>
                        <?php if ($canCreate): ?>
                            <button class="btn btn--secondary btn--sm" id="btn-open-import" type="button" data-modal-open="modal-import">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                                Importer CSV
                            </button>
                            <a class="btn btn--primary btn--sm" href="/products/form">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                                Nouveau produit
                            </a>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($state === 'unauthorized'): ?>
                    <div class="error-banner">Session expirée — redirection…</div>
                    <script>window.location.href = '/login';</script>
                <?php elseif ($state === 'forbidden'): ?>
                    <div class="error-banner">Permission requise : products.view.</div>
                <?php elseif ($state === 'error'): ?>
                    <div class="error-banner"><?php echo e((string) ($error['message'] ?? 'Erreur de chargement.')); ?></div>
                <?php else: ?>

                    <form class="filters" method="get" action="/products" role="search">
                        <div class="filters__search">
                            <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                            <input type="search" name="search" placeholder="Nom, SKU ou code-barres…" value="<?php echo e($search); ?>" aria-label="Rechercher un produit">
                        </div>
                        <button class="btn btn--secondary btn--sm" type="submit">Rechercher</button>
                        <?php if ($search !== ''): ?>
                            <a class="btn btn--ghost btn--sm" href="/products">Réinitialiser</a>
                        <?php endif; ?>
                        <span class="filters__spacer"></span>
                        <span class="filters__count"><?php echo $total; ?> produit(s)</span>
                    </form>

                    <section class="panel">
                        <div class="table-wrap">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th scope="col">Produit</th>
                                        <th scope="col">Catégorie</th>
                                        <th scope="col" class="num">Stock disponible</th>
                                        <th scope="col" class="num">Seuil min.</th>
                                        <th scope="col" class="num">Prix de vente</th>
                                        <th scope="col" class="num">Valeur stock</th>
                                        <th scope="col">État</th>
                                        <th scope="col" class="num">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($products)): ?>
                                        <tr><td colspan="8">
                                            <div class="empty">
                                                <?php $illu = $search !== '' ? 'etat-vide-recherche' : 'etat-vide-ajout'; $illuClass = 'empty__art'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?>
                                                <span class="empty__title">Aucun produit trouvé</span>
                                                <span class="empty__text"><?php echo $search !== '' ? 'Essayez un autre terme de recherche.' : 'Créez votre premier produit ou importez un fichier CSV.'; ?></span>
                                            </div>
                                        </td></tr>
                                    <?php else: ?>
                                        <?php foreach ($products as $p): ?>
                                            <?php
                                            $actif = (int) ($p['is_active'] ?? 1) === 1;
                                            $dispo = (float) ($p['qty_available'] ?? 0);
                                            $seuil = (float) ($p['min_stock'] ?? 0);
                                            if (!$actif) { $etat = ['neutral', 'Inactif']; }
                                            elseif ($dispo <= 0) { $etat = ['danger', 'Rupture']; }
                                            elseif ($seuil > 0 && $dispo <= $seuil) { $etat = ['warn', 'Sous seuil']; }
                                            else { $etat = ['ok', 'Disponible']; }
                                            ?>
                                            <tr>
                                                <td>
                                                    <span class="cell-main"><?php echo e((string) ($p['name'] ?? '—')); ?></span>
                                                    <span class="cell-sub mono"><?php echo e((string) ($p['sku'] ?? '')); ?></span>
                                                </td>
                                                <td><span class="badge badge--neutral"><?php echo e((string) ($p['category'] ?? 'Sans catégorie')); ?></span></td>
                                                <td class="num"><strong style="color: var(--text-1);"><?php echo e(qty($dispo)); ?></strong></td>
                                                <td class="num"><?php echo e(qty($seuil)); ?></td>
                                                <td class="num"><?php echo e(money((float) ($p['selling_price'] ?? 0))); ?></td>
                                                <td class="num"><?php echo e(money((float) ($p['stock_value'] ?? 0))); ?></td>
                                                <td><span class="status-pill status-pill--<?php echo e($etat[0]); ?>"><span class="dot"></span><?php echo e($etat[1]); ?></span></td>
                                                <td class="num">
                                                    <a class="btn btn--sm btn--secondary" href="/products/<?php echo (int) ($p['id'] ?? 0); ?>">Modifier</a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php if ($pages > 1): ?>
                            <div class="pagination">
                                <span class="pagination__count">Page <?php echo $page; ?> / <?php echo $pages; ?> · <?php echo $total; ?> produit(s)</span>
                                <div class="pagination__nav">
                                    <a class="pagination__btn" href="/products?page=<?php echo max(1, $page - 1); ?><?php echo $search !== '' ? '&search=' . urlencode($search) : ''; ?>" <?php echo $page <= 1 ? 'aria-disabled="true"' : ''; ?>>Précédent</a>
                                    <a class="pagination__btn" href="/products?page=<?php echo min($pages, $page + 1); ?><?php echo $search !== '' ? '&search=' . urlencode($search) : ''; ?>" <?php echo $page >= $pages ? 'aria-disabled="true"' : ''; ?>>Suivant</a>
                                </div>
                            </div>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <?php if ($canCreate): ?>
    <div class="modal-scrim" id="modal-import" hidden>
        <div class="modal modal--lg" role="dialog" aria-modal="true" aria-labelledby="import-title">
            <div class="modal__header">
                <div>
                    <h2 class="modal__title" id="import-title">Importer des produits (CSV)</h2>
                    <p class="modal__subtitle">Colonnes reconnues : sku, name (ou nom), category, brand, purchase_price, selling_price, min_stock, max_stock.</p>
                </div>
                <button class="modal__close" type="button" data-modal-close aria-label="Fermer">
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6L6 18M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="modal__body">
                <div class="form-block">
                    <div class="field">
                        <label class="field__label" for="import-file-input">Fichier CSV</label>
                        <input class="field__input" type="file" id="import-file-input" accept=".csv,text/csv,text/plain">
                    </div>
                    <div class="field">
                        <label class="field__label" for="import-csv-text">Ou collez le contenu CSV</label>
                        <textarea class="field__input" id="import-csv-text" placeholder="sku;name;category;purchase_price;selling_price;min_stock" style="min-height: 110px; font-family: var(--font-mono); font-size: 12px;"></textarea>
                    </div>
                    <div class="flex items-center gap-8" style="flex-wrap: wrap;">
                        <button class="btn btn--secondary btn--sm" id="btn-preview-import" type="button">Analyser le fichier</button>
                        <span class="field__hint">L’analyse ne crée rien : vous validez après vérification.</span>
                    </div>

                    <div id="import-preview-section" hidden style="margin-top: 6px; border-top: 1px solid var(--border-subtle); padding-top: 14px;">
                        <div class="flex items-center justify-between mb-12" style="flex-wrap: wrap; gap: 8px;">
                            <div class="cluster" style="gap: 6px;">
                                <span class="badge badge--neutral" id="preview-total-badge">Total : 0</span>
                                <span class="badge badge--success" id="preview-valid-badge">0 valide(s)</span>
                                <span class="badge badge--danger" id="preview-error-badge">0 erreur(s)</span>
                            </div>
                            <button class="btn btn--primary btn--sm" id="btn-confirm-import" type="button" disabled>Valider et importer</button>
                        </div>
                        <div class="table-wrap" style="max-height: 280px; overflow-y: auto; border: 1px solid var(--border-1); border-radius: 12px;">
                            <table class="table" style="font-size: 12px;">
                                <thead>
                                    <tr><th scope="col">SKU</th><th scope="col">Nom</th><th scope="col" class="num">Achat</th><th scope="col" class="num">Vente</th><th scope="col">Statut</th><th scope="col">Détail</th></tr>
                                </thead>
                                <tbody id="preview-table-body"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="notice notice--success" id="import-success" role="status" style="display: flex; align-items: center; gap: 12px; margin-top: 12px;" hidden>
                    <?php $illu = 'confirmation-succes'; $illuClass = 'import-success__art'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?>
                    <span id="import-success-text">Importation terminée.</span>
                </div>
            </div>
            <div class="modal__footer">
                <button class="btn btn--secondary" type="button" data-modal-close>Fermer</button>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="app-scrim" data-sidebar-close hidden></div>
</div>

<?php if ($canCreate): ?>
<script type="module">
    import { notify, notifyError, modalError } from '/assets/js/ui/actions.js';
    import { money } from '/assets/js/core/format.js';

    const modal = document.getElementById('modal-import');
    const fileInput = document.getElementById('import-file-input');
    const textArea = document.getElementById('import-csv-text');
    const previewBtn = document.getElementById('btn-preview-import');
    const confirmBtn = document.getElementById('btn-confirm-import');
    const previewSection = document.getElementById('import-preview-section');
    const previewBody = document.getElementById('preview-table-body');
    const totalBadge = document.getElementById('preview-total-badge');
    const validBadge = document.getElementById('preview-valid-badge');
    const errorBadge = document.getElementById('preview-error-badge');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    const successBox = document.getElementById('import-success');
    const successText = document.getElementById('import-success-text');
    let currentToken = '';

    fileInput?.addEventListener('change', async (e) => {
        const file = e.target.files[0];
        if (file && textArea) textArea.value = await file.text();
    });

    async function postJson(url, body) {
        const res = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                ...(csrf ? { 'X-CSRF-Token': csrf } : {}),
            },
            body: JSON.stringify(body),
        });
        const json = await res.json().catch(() => ({}));
        return { res, json };
    }

    previewBtn?.addEventListener('click', async () => {
        const content = (textArea?.value || '').trim();
        if (!content) {
            notify('Contenu vide', 'warning', 'Sélectionnez un fichier CSV ou collez des lignes.');
            textArea?.focus();
            return;
        }
        previewBtn.disabled = true;
        previewBtn.textContent = 'Analyse en cours…';
        try {
            const { res, json } = await postJson('/api/products/import/preview', { csv_content: content });
            const data = json.data || {};
            if (!res.ok || data.success === false) {
                notifyError(json.error || data, 'Analyse impossible');
                return;
            }
            currentToken = data.token || '';
            totalBadge.textContent = `Total : ${data.total ?? 0}`;
            validBadge.textContent = `${data.valid_count ?? 0} valide(s)`;
            errorBadge.textContent = `${data.error_count ?? 0} erreur(s)`;
            confirmBtn.disabled = !(data.valid_count > 0);
            confirmBtn.textContent = `Valider et importer (${data.valid_count ?? 0})`;
            previewBody.replaceChildren();
            (data.rows || []).forEach((r) => {
                const ok = r.status === 'VALID';
                const tr = document.createElement('tr');
                const cells = [
                    ['mono', r.sku || '—'],
                    ['', r.name || '—'],
                    ['num', money(Number(r.purchase_price ?? 0))],
                    ['num', money(Number(r.selling_price ?? 0))],
                    ['', null],
                    ['', null],
                ];
                cells.forEach(([cls, val], idx) => {
                    const td = document.createElement('td');
                    if (cls) td.className = cls;
                    if (idx === 4) {
                        const pill = document.createElement('span');
                        pill.className = 'status-pill ' + (ok ? 'status-pill--ok' : 'status-pill--danger');
                        const dot = document.createElement('span');
                        dot.className = 'dot';
                        pill.append(dot, document.createTextNode(ok ? (r.is_update ? 'Mise à jour' : 'Nouveau') : 'Erreur'));
                        td.appendChild(pill);
                    } else if (idx === 5) {
                        let errs = r.errors;
                        if (Array.isArray(errs)) errs = errs.join(' · ');
                        else if (errs && typeof errs === 'object') errs = Object.values(errs).flat().join(' · ');
                        td.textContent = errs || '—';
                        if (!ok) td.style.color = 'var(--state-danger)';
                    } else {
                        td.textContent = val;
                    }
                    tr.appendChild(td);
                });
                previewBody.appendChild(tr);
            });
            previewSection.hidden = false;
        } catch (err) {
            notifyError(err, 'Erreur réseau');
        } finally {
            previewBtn.disabled = false;
            previewBtn.textContent = 'Analyser le fichier';
        }
    });

    confirmBtn?.addEventListener('click', async () => {
        if (!currentToken) return;
        confirmBtn.disabled = true;
        confirmBtn.textContent = 'Importation en cours…';
        try {
            const { res, json } = await postJson('/api/products/import/confirm', { token: currentToken });
            if (res.ok) {
                const message = json.data?.message || 'Importation terminée.';
                notify(message, 'success');
                if (successBox) {
                    if (successText) successText.textContent = message;
                    successBox.hidden = false;
                }
                setTimeout(() => window.location.reload(), 1100);
            } else {
                notifyError(json.error || json.data, 'Importation impossible');
                confirmBtn.disabled = false;
                confirmBtn.textContent = 'Valider et importer';
            }
        } catch (err) {
            notifyError(err, 'Erreur réseau');
            confirmBtn.disabled = false;
            confirmBtn.textContent = 'Valider et importer';
        }
    });
</script>
<?php endif; ?>
</body>
</html>
