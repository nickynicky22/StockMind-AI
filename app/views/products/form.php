<?php
/**
 * Produit — formulaire de création ou de modification.
 *
 * Consomme l'API :
 *   POST /api/catalog/products
 *   PUT  /api/catalog/products/{id}
 *
 * Le formulaire est envoyé en JSON par le client. La validation HTML sert de
 * premier filtre, puis la validation client bloque les erreurs évidentes. Le
 * serveur reste l'autorité : ses erreurs 422 sont replacées sous chaque champ.
 */

$state      = $state ?? 'idle'; // idle | loading | error | unauthorized | forbidden | notFound
$error      = $error ?? null;
$product    = $product ?? [];
$categories = $categories ?? [];
$estEdition = !empty($product['id']);
$formAction = $formAction ?? ($estEdition ? '/api/catalog/products/' . (int) $product['id'] : '/api/catalog/products');
$method     = strtoupper((string) ($method ?? ($estEdition ? 'PUT' : 'POST')));
$csrf       = \App\Core\Auth::csrfToken() ?? '';
$titre      = $estEdition ? 'Modifier le produit' : 'Nouveau produit';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?php echo htmlspecialchars($csrf); ?>">
    <title><?php echo htmlspecialchars($titre); ?> — StockMind AI</title>
    <link rel="icon" type="image/svg+xml" href="/assets/img/favicon.svg">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <link rel="stylesheet" href="/assets/css/redesign.css">
    <link rel="stylesheet" href="/assets/css/design-system.css">
    <link rel="stylesheet" href="/assets/css/ai-insights.css">
    <style>
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(320px, 100%), 1fr)); gap: var(--sp-16) var(--sp-24); }
        .field { display: flex; flex-direction: column; gap: var(--sp-4); }
        .field__label { display: flex; align-items: center; gap: var(--sp-4); color: var(--text-2); font-size: var(--fs-12); font-weight: var(--fw-medium); }
        .field__required { color: var(--state-danger); }
        .field__hint { color: var(--text-3); font-size: var(--fs-12); line-height: var(--lh-snug); }
        .field__error { color: var(--state-danger); font-size: var(--fs-12); margin: 0; }
        .field__input { padding: var(--sp-10) var(--sp-12); border: 1px solid var(--border-2); border-radius: var(--r-md); background-color: var(--surface-1); color: var(--text-1); font-size: var(--fs-14); box-shadow: var(--sh-xs); transition: border-color var(--dur-1) var(--ease-out), box-shadow var(--dur-1) var(--ease-out); }
        .field__input:focus { outline: none; border-color: var(--c-primary-500); box-shadow: var(--ring-focus); }
        .field__input[aria-invalid="true"] { border-color: var(--state-danger); box-shadow: var(--ring-danger); }
        .field.full-width { grid-column: 1 / -1; }
        .field-group { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(200px, 100%), 1fr)); gap: var(--sp-12); }
        .btn-group { display: flex; gap: var(--sp-8); justify-content: flex-end; margin-top: var(--sp-20); flex-wrap: wrap; }
        .error-summary, .success-summary { display: flex; align-items: flex-start; gap: var(--sp-8); padding: var(--sp-12) var(--sp-16); border: 1px solid var(--state-danger-bd); border-radius: var(--r-md); background-color: var(--state-danger-bg); color: var(--state-danger); font-size: var(--fs-13); }
        .success-summary { border-color: var(--state-success); background-color: var(--state-success-bg, var(--surface-2)); color: var(--state-success); }
        .form-actions-note { margin-right: auto; align-self: center; color: var(--text-3); font-size: var(--fs-12); }
    </style>
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="app" data-sidebar="expanded">
    <?php include __DIR__ . '/../partials/sidebar.php'; ?>
    <div class="app-main">
        <?php $scope = 'Produit'; include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content" id="main" tabindex="0">
            <div class="app-content__inner">
                <?php if ($estEdition && !empty($recit['stock'])): ?>
                    <?php include __DIR__ . '/../partials/product-story.php'; ?>
                <?php else: ?>
                <div class="page-header product-header">
                    <div class="page-header__main">
                        <h1 class="page-header__title"><?php echo htmlspecialchars($titre); ?></h1>
                        <p class="page-header__description">Les champs marqués d'un astérisque sont obligatoires.</p>
                    </div>
                    <div class="page-header__actions">
                        <a class="btn btn--sm btn--ghost" href="/products">← Retour à la liste</a>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($state === 'unauthorized'): ?>
                    <div class="error-summary" role="alert">Session expirée. <a href="/login">Se reconnecter</a>.</div>
                <?php elseif ($state === 'forbidden'): ?>
                    <div class="error-summary" role="alert">Permission requise : products.create ou products.update.</div>
                <?php elseif ($state === 'notFound'): ?>
                    <div class="error-summary" role="alert">Produit introuvable. <a href="/products">Retour à la liste</a></div>
                <?php elseif ($state === 'error'): ?>
                    <div class="error-summary" role="alert"><?php echo htmlspecialchars((string) ($error['message'] ?? 'Une erreur est survenue.')); ?></div>
                <?php endif; ?>

                <?php if ($estEdition): ?>
                    <section class="panel mb-16" aria-labelledby="ai-product-title">
                        <div class="panel__header">
                            <h2 class="panel__title" id="ai-product-title">Conseils IA sur ce produit</h2>
                        </div>
                        <div class="panel__body" data-ai-advice="<?php echo (int) $product['id']; ?>">
                            <p class="text-3">Analyse en cours…</p>
                        </div>
                    </section>
                <?php endif; ?>

                <div class="error-summary" id="form-errors" role="alert" tabindex="-1" hidden></div>
                <div class="success-summary" id="form-success" role="status" hidden></div>

                <form id="product-form" method="post" action="<?php echo htmlspecialchars($formAction); ?>" novalidate>
                    <input type="hidden" name="_csrf" value="<?php echo htmlspecialchars($csrf); ?>">

                    <div class="form-grid">
                        <div class="field" data-field="name">
                            <label class="field__label" for="product-name">Désignation <span class="field__required" aria-hidden="true">*</span></label>
                            <input class="field__input" id="product-name" type="text" name="name" maxlength="255" required autocomplete="off" value="<?php echo htmlspecialchars((string) ($product['name'] ?? '')); ?>" placeholder="Ex. Coffret d'outils 94 pièces">
                            <p class="field__error" data-error-for="name" hidden></p>
                        </div>

                        <div class="field" data-field="sku">
                            <label class="field__label" for="product-sku">Référence SKU <span class="field__required" aria-hidden="true">*</span></label>
                            <input class="field__input" id="product-sku" type="text" name="sku" maxlength="64" required autocomplete="off" value="<?php echo htmlspecialchars((string) ($product['sku'] ?? '')); ?>" placeholder="EX-2026-001">
                            <p class="field__error" data-error-for="sku" hidden></p>
                        </div>

                        <div class="field" data-field="category_id">
                            <label class="field__label" for="product-category">Catégorie</label>
                            <select class="field__input" id="product-category" name="category_id">
                                <option value="">Sélectionner…</option>
                                <?php foreach ($categories as $categorie): ?>
                                    <option value="<?php echo (int) $categorie['id']; ?>" <?php echo (int) ($product['category_id'] ?? 0) === (int) $categorie['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars((string) $categorie['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="field__error" data-error-for="category_id" hidden></p>
                        </div>

                        <div class="field" data-field="is_active">
                            <label class="field__label" for="product-active">Statut</label>
                            <select class="field__input" id="product-active" name="is_active">
                                <option value="1" <?php echo (int) ($product['is_active'] ?? 1) === 1 ? 'selected' : ''; ?>>Actif</option>
                                <option value="0" <?php echo (int) ($product['is_active'] ?? 1) === 0 ? 'selected' : ''; ?>>Inactif</option>
                            </select>
                        </div>

                        <div class="field-group">
                            <div class="field" data-field="cost_price">
                                <label class="field__label" for="product-cost">Prix de revient (<?php echo e(currency_label()); ?>)</label>
                                <input class="field__input" id="product-cost" type="number" name="cost_price" min="0" step="0.01" inputmode="decimal" value="<?php echo htmlspecialchars((string) ($product['cost_price'] ?? '0.00')); ?>">
                                <p class="field__error" data-error-for="cost_price" hidden></p>
                            </div>
                            <div class="field" data-field="selling_price">
                                <label class="field__label" for="product-price">Prix de vente (<?php echo e(currency_label()); ?>)</label>
                                <input class="field__input" id="product-price" type="number" name="selling_price" min="0" step="0.01" inputmode="decimal" value="<?php echo htmlspecialchars((string) ($product['selling_price'] ?? '0.00')); ?>">
                                <p class="field__error" data-error-for="selling_price" hidden></p>
                            </div>
                        </div>

                        <div class="field-group">
                            <div class="field" data-field="min_stock">
                                <label class="field__label" for="product-min">Stock minimum (u)</label>
                                <input class="field__input" id="product-min" type="number" name="min_stock" min="0" step="1" inputmode="numeric" value="<?php echo htmlspecialchars((string) ($product['min_stock'] ?? '0')); ?>">
                                <p class="field__error" data-error-for="min_stock" hidden></p>
                            </div>
                            <div class="field" data-field="reorder_point">
                                <label class="field__label" for="product-reorder">Seuil de réappro (u)</label>
                                <input class="field__input" id="product-reorder" type="number" name="reorder_point" min="0" step="1" inputmode="numeric" value="<?php echo htmlspecialchars((string) ($product['reorder_point'] ?? '0')); ?>">
                                <p class="field__error" data-error-for="reorder_point" hidden></p>
                            </div>
                        </div>

                        <div class="field full-width" data-field="description">
                            <label class="field__label" for="product-description">Description</label>
                            <textarea class="field__input" id="product-description" name="description" rows="3" maxlength="2000" placeholder="Caractéristiques, conditionnement, remarques…"><?php echo htmlspecialchars((string) ($product['description'] ?? '')); ?></textarea>
                            <p class="field__error" data-error-for="description" hidden></p>
                        </div>
                    </div>

                    <div class="btn-group">
                        <span class="form-actions-note" id="form-note">Aucune modification en attente.</span>
                        <a class="btn btn--secondary" href="/products">Annuler</a>
                        <button class="btn btn--primary" type="submit" id="product-submit"><?php echo $estEdition ? 'Enregistrer les modifications' : 'Créer le produit'; ?></button>
                    </div>
                </form>
            </div>
        </main>
    </div>
    <div class="app-scrim" data-sidebar-close hidden></div>
</div>

<script type="module">
    import { post, put } from '/assets/js/core/api.js';

    const formulaire = document.getElementById('product-form');
    const bouton = document.getElementById('product-submit');
    const synthese = document.getElementById('form-errors');
    const succes = document.getElementById('form-success');
    const produitId = <?php echo (int) ($product['id'] ?? 0); ?>;
    const estEdition = produitId > 0;
    const libelleInitial = bouton.textContent;
    const champs = ['name', 'sku', 'category_id', 'cost_price', 'selling_price', 'min_stock', 'reorder_point', 'description'];

    function viderErreurs() {
        champs.forEach((nom) => {
            const zone = document.querySelector(`[data-error-for="${nom}"]`);
            const controle = formulaire.elements.namedItem(nom);
            if (zone) {
                zone.hidden = true;
                zone.textContent = '';
            }
            if (controle instanceof HTMLElement) {
                controle.removeAttribute('aria-invalid');
            }
        });
        synthese.hidden = true;
        synthese.textContent = '';
    }

    function afficherErreur(nom, message) {
        const zone = document.querySelector(`[data-error-for="${nom}"]`);
        const controle = formulaire.elements.namedItem(nom);
        if (zone) {
            zone.textContent = message;
            zone.hidden = false;
        }
        if (controle instanceof HTMLElement) {
            controle.setAttribute('aria-invalid', 'true');
            controle.setAttribute('aria-describedby', `erreur-${nom}`);
        }
        if (zone) {
            zone.id = `erreur-${nom}`;
        }
    }

    function nombre(valeur) {
        const brut = String(valeur ?? '').trim().replace(',', '.');
        if (brut === '') return 0;
        return Number(brut);
    }

    function collecter() {
        const donnees = new FormData(formulaire);
        return {
            name: String(donnees.get('name') ?? '').trim(),
            sku: String(donnees.get('sku') ?? '').trim(),
            category_id: donnees.get('category_id') ? Number(donnees.get('category_id')) : null,
            is_active: Number(donnees.get('is_active')) === 1 ? 1 : 0,
            cost_price: nombre(donnees.get('cost_price')),
            selling_price: nombre(donnees.get('selling_price')),
            min_stock: nombre(donnees.get('min_stock')),
            reorder_point: nombre(donnees.get('reorder_point')),
            description: String(donnees.get('description') ?? '').trim(),
        };
    }

    function valider(payload) {
        let premierInvalide = null;
        if (payload.name === '') {
            afficherErreur('name', 'La désignation est obligatoire.');
            premierInvalide ??= formulaire.elements.namedItem('name');
        }
        if (payload.sku === '') {
            afficherErreur('sku', 'La référence SKU est obligatoire.');
            premierInvalide ??= formulaire.elements.namedItem('sku');
        }
        ['cost_price', 'selling_price', 'min_stock', 'reorder_point'].forEach((nom) => {
            if (!Number.isFinite(payload[nom]) || payload[nom] < 0) {
                afficherErreur(nom, 'Saisissez un nombre positif.');
                premierInvalide ??= formulaire.elements.namedItem(nom);
            }
        });
        return premierInvalide;
    }

    formulaire.addEventListener('submit', async (evenement) => {
        evenement.preventDefault();
        viderErreurs();
        succes.hidden = true;

        const payload = collecter();
        const premierInvalide = valider(payload);
        if (premierInvalide instanceof HTMLElement) {
            premierInvalide.focus();
            synthese.textContent = 'Corrigez les champs signalés avant d’enregistrer.';
            synthese.hidden = false;
            return;
        }

        bouton.disabled = true;
        bouton.setAttribute('aria-busy', 'true');
        bouton.textContent = 'Enregistrement…';

        try {
            if (estEdition) {
                await put(`catalog/products/${produitId}`, payload);
            } else {
                await post('catalog/products', payload);
            }

            succes.textContent = estEdition ? 'Produit mis à jour.' : 'Produit créé.';
            succes.hidden = false;
            window.setTimeout(() => { window.location.href = '/products'; }, 700);
        } catch (erreur) {
            const details = erreur?.details;
            if (details && typeof details === 'object') {
                Object.entries(details).forEach(([nom, messages]) => {
                    const texte = Array.isArray(messages) ? String(messages[0] ?? '') : String(messages);
                    afficherErreur(nom, texte);
                });
            }
            synthese.textContent = String(erreur?.message ?? 'L’enregistrement a échoué. Réessayez.');
            synthese.hidden = false;
            synthese.focus();
        } finally {
            bouton.disabled = false;
            bouton.removeAttribute('aria-busy');
            bouton.textContent = libelleInitial;
        }
    });

    formulaire.addEventListener('input', () => {
        document.getElementById('form-note').textContent = 'Modifications non enregistrées.';
    });
</script>
<script type="module">
    import { initAiInsights } from '/assets/js/ui/ai-insights.js';
    initAiInsights();
</script>
<script type="module" src="/assets/js/ui/narrative.js"></script>
</body>
</html>
