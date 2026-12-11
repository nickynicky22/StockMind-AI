<?php
/**
 * Produit — formulaire d'édition/création.
 *
 * Consomme l'API : GET /api/catalog/products/{id}
 *                     PUT /api/catalog/products/{id}
 *                     POST /api/catalog/products
 *
 * Gestion des 5 cas d'erreur standards :
 *   401  → session expirée → /login
 *   403  → permission manquante
 *   404  → produit introuvable
 *   409  → conflit / règle métier
 *   422  → validation ÉCHOUÉE (champs manquants, format invalide)
 *   500  → erreur serveur
 */

$state = $state ?? 'idle'; // idle | loading | submitting | validated | error
$error = $error ?? null;
$product = $product ?? [];
$formAction = '/products' . ($product['id'] ?? '');
$method = $method ?? 'POST';
$showValidation = !empty($validationErrors);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo ($product['id'] ?? null) ? 'Modifier le produit' : 'Nouveau produit'; ?> — StockMind AI</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>📦</text></svg>">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <style>
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(320px, 100%), 1fr)); gap: var(--sp-16) var(--sp-24); }
        .field { display: flex; flex-direction: column; gap: var(--sp-4); }
        .field__label { display: flex; align-items: center; gap: var(--sp-4); color: var(--text-2); font-size: var(--fs-12); font-weight: var(--fw-medium); }
        .field__required .label-text::after { content: '*'; color: var(--state-danger); font-weight: var(--fw-regular); }
        .field__hint { color: var(--text-3); font-size: var(--fs-12); line-height: var(--lh-snug); }
        .field__error { color: var(--state-danger); font-size: var(--fs-12); display: flex; align-items: center; gap: var(--sp-4); margin-top: var(--sp-2); }
        .field__input { padding: var(--sp-10) var(--sp-12); border: 1px solid var(--border-2); border-radius: var(--r-md); background-color: var(--surface-1); color: var(--text-1); font-size: var(--fs-14); box-shadow: var(--sh-xs); transition: border-color var(--dur-1) var(--ease-out), box-shadow var(--dur-1) var(--ease-out); }
        .field__input:focus { outline: none; border-color: var(--c-primary-500); box-shadow: var(--ring-focus); }
        .field__input.invalid { border-color: var(--state-danger); box-shadow: var(--ring-danger); }
        .field.full-width { grid-column: 1 / -1; }
        .field-group { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(200px, 100%), 1fr)); gap: var(--sp-12); }
        .btn-group { display: flex; gap: var(--sp-8); justify-content: flex-end; margin-top: var(--sp-20); flex-wrap: wrap; }
        .error-summary { display: flex; align-items: center; gap: var(--sp-8); padding: var(--sp-12) var(--sp-16); border: 1px solid var(--state-danger-bd); border-radius: var(--r-md); background-color: var(--state-danger-bg); color: var(--state-danger); font-size: var(--fs-13); }
        .steps { display: flex; gap: var(--sp-8); margin-bottom: var(--sp-16); }
        .step { display: flex; align-items: center; gap: var(--sp-8); }
        .step__dot { width: 8px; height: 8px; border-radius: var(--r-full); background-color: var(--border-1); flex: none; }
        .step--active .step__dot { background-color: var(--c-primary-500); }
        .step--done .step__dot { background-color: var(--state-success); }
        .step__label { font-size: var(--fs-13); font-weight: var(--fw-medium); color: var(--text-3); }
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
                <div class="app-topbar__scope">Produit</div>
            </div>
            <div class="app-topbar__right">
                <button class="btn btn--icon btn--sm" id="theme-selector" type="button" title="Basculer clair / sombre" aria-label="Basculer le thème clair ou sombre">☀️</button>
            </div>
        </header>
        <main class="app-content" id="main">
            <div class="app-content__inner">
                <?php if ($state === 'unauthorized'): ?>
                    <div class="error-banner">Session expirée — veuillez vous reconnecter.</div>
                    <script>window.location.href = '/login';</script>
                <?php elseif ($state === 'forbidden'): ?>
                    <div class="error-banner">Permission requise : products.create ou products.update.</div>
                <?php elseif ($state === 'notFound'): ?>
                    <div class="error-banner">Produit introuvable. <a href="/products">Retour à la liste</a></div>
                <?php elseif ($state === 'error'): ?>
                    <div class="error-summary"><svg class="icon icon--danger" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg><?php echo htmlspecialchars($error['message'] ?? 'Erreur'); ?></div>
                    <p class="text-13 text-3">Code <?php echo (int)$error['code'] ?? '0'; ?></p>
                <?php elseif ($state === 'validating'): ?>
                    <div class="field__error">Vérification en cours…</div>
                <?php endif; ?>

                <?php if (!empty($showValidation) && is_array($validationErrors)): ?>
                    <div class="error-summary"><svg class="icon icon--danger" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>
                        <div>
                            <div class="text-14">Veuillez corriger les champs suivants :</div>
                            <ul class="text-13" style="margin: 0; padding-left: var(--sp-16);">
                                <?php foreach ($validationErrors as $field => $messages): ?>
                                    <li><?php echo htmlspecialchars($messages[0] ?? $field); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>
                <?php endif; ?>

                <form method="POST" action="<?php echo htmlspecialchars($formAction); ?>" class="w-full">
                    <?php if ($method === 'POST'): ?>
                        <input type="hidden" name="_csrf" value="<?php echo htmlspecialchars(\App\Core\Auth::csrfToken() ?? ''); ?>">
                    <?php endif; ?>

                    <div class="form-grid">
                        <div class="field">
                            <label class="field__label label-text <?php echo in_array('name', $required ?? []); ?>">
                                <span>Désignation du produit <?php echo in_array('name', $required ?? []) ? '<span class="field__required">Obligatoire</span>' : ''; ?></span>
                            </label>
                            <input class="field__input <?php echo in_array('name', $errors ?? []); ?>" type="text" name="name" value="<?php echo htmlspecialchars($product['name'] ?? ''); ?>" placeholder="Ex. Bruit de circulation 50 dB">
                            <?php if (!empty($errors['name'] ?? [])): ?><p class="field__error"><?php echo htmlspecialchars($errors['name'][0] ?? ''); ?></p><?php endif; ?>
                        </div>

                        <div class="field">
                            <label class="field__label label-text <?php echo in_array('sku', $required ?? []); ?>">
                                <span>Référence SKU <?php echo in_array('sku', $required ?? []) ? '<span class="field__required">Obligatoire</span>' : ''; ?></span>
                            </label>
                            <input class="field__input <?php echo in_array('sku', $errors ?? []); ?>" type="text" name="sku" value="<?php echo htmlspecialchars($product['sku'] ?? ''); ?>" placeholder="EX-2026-001">
                            <?php if (!empty($errors['sku'] ?? [])): ?><p class="field__error"><?php echo htmlspecialchars($errors['sku'][0] ?? ''); ?></p><?php endif; ?>
                        </div>

                        <div class="field">
                            <label class="field__label label-text">Catégorie</label>
                            <select class="field__input" name="category_id" id="category-id">
                                <option value="">Sélectionner…</option>
                                <?php foreach ($categories ?? [] as $cat): ?>
                                    <option value="<?php echo (int)$cat['id']; ?>" <?php echo ($product['category_id'] ?? '') == $cat['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($cat['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="field">
                            <label class="field__label label-text">Prix de revient (€)</label>
                            <input class="field__input" type="number" step="0.01" min="0" name="unit_cost" value="<?php echo htmlspecialchars($product['unit_cost'] ?? '0.00'); ?>">
                        </div>

                        <div class="field-group">
                            <div class="field">
                                <label class="field__label">Stock physique (u)</label>
                                <input class="field__input" type="number" step="1" min="0" name="qty_on_hand" value="<?php echo htmlspecialchars($product['qty_on_hand'] ?? '0'); ?>">
                            </div>
                            <div class="field">
                                <label class="field__label">Reappro (u)</label>
                                <input class="field__input" type="number" step="1" min="0" name="reorder_point" value="<?php echo htmlspecialchars($product['reorder_point'] ?? '0'); ?>">
                            </div>
                        </div>

                        <div class="field">
                            <label class="field__label">Statut</label>
                            <select class="field__input" name="status">
                                <?php foreach (['ACTIVE', 'INACTIVE', 'SUSPENDED'] as $s): ?>
                                    <option value="<?php echo $s; ?>" <?php echo ($product['status'] ?? 'ACTIVE') === $s ? 'selected' : ''; ?>><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $s))); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="btn-group">
                        <button class="btn btn--primary" type="submit"><svg class="icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 6L9 17l-5-5"/></svg><?php echo ($product['id'] ?? null) ? 'Mettre à jour' : 'Créer le produit'; ?>
</button>
                        <a class="btn btn--secondary" href="/products">Annuler</a>
                    </div>
                </form>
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
    // Gestion du sous-événement de soumission : dévoilement progressif
    document.addEventListener('DOMContentLoaded', () => {
        const form = document.querySelector('form');
        if (!form) return;

        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            const btn = form.querySelector('button[type="submit"]');
            btn.disabled = true;
            btn.classList.add('is-loading');

            const payload = new FormData(form);
            try {
                const res = await fetch('<?php echo htmlspecialchars($formAction); ?>', {
                    method: '<?php echo $method; ?>',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: payload
                });
                const data = await res.json();

                if (res.ok) {
                    // Validation réussie
                    document.body.innerHTML = `<div class="alert-item status--success"><svg class="icon--success" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18"><path d="M20 6L9 17l-5-5"/></svg><div class="text-14"><?php echo htmlspecialchars(($product['id'] ?? null) ? 'Produit mis à jour avec succès.' : 'Produit créé avec succès.'); ?></div></div>`;
                    setTimeout(() => { window.location.href = '/products'; }, 1200);
                } else {
                    // 409 ou 422 ou 500 → affichage détaillé
                    const code = res.status;
                    if (code === 409) {
                        document.getElementById('main').innerHTML = `<div class="error-summary"><svg class="icon icon--danger" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg><?php echo htmlspecialchars($error['message'] ?? 'Conflit métier.'); ?></div>`;
                    } else if (code === 422) {
                        const errors = data.error?.details || {};
                        const fields = document.querySelectorAll('.field');
                        fields.forEach(f => {
                            const name = f.querySelector('input, select')?.name;
                            if (errors[name]) {
                                f.classList.add('invalid');
                                const errEl = document.createElement('p');
                                errEl.className = 'field__error';
                                errEl.textContent = errors[name].join(' ');
                                f.appendChild(errEl);
                            }
                        });
                    } else {
                        document.getElementById('main').innerHTML = `<div class="error-summary"><svg class="icon icon--danger" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg><?php echo htmlspecialchars($error['message'] ?? 'Erreur serveur.'); ?></div>`;
                    }
                }
            } catch (err) {
                document.getElementById('main').innerHTML = `<div class="error-summary"><?php echo htmlspecialchars($error['message'] ?? 'Connexion au serveur impossible.'); ?></div>`;
            } finally {
                btn.disabled = false;
                btn.classList.remove('is-loading');
            }
        });
    });
</script>
</body>
</html>

