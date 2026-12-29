<?php
$documents = $documents ?? [];
$peutCreer = \App\Core\Rbac::can('documents.create');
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
    <link rel="icon" type="image/svg+xml" href="/assets/img/favicon.svg">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <link rel="stylesheet" href="/assets/css/redesign.css">
    <link rel="stylesheet" href="/assets/css/design-system.css">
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
        .file-form input[type=file] { max-width: 265px; font-size: 11px; color: var(--text-2); }
        .file-form input[type=file]::file-selector-button { margin-right: 6px; padding: 3px 10px; border: 1px solid var(--border-1); border-radius: var(--r-md); background: var(--surface-2); color: var(--text-2); font: inherit; cursor: pointer; }
        .file-form input[type=file]::file-selector-button:hover { background: var(--surface-hover); }
        .table td.col-date { white-space: nowrap; }
        .file-error { color: var(--state-danger); font-size: var(--fs-12); }
    </style>
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="app" data-sidebar="expanded">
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
                    <?php if ($peutCreer): ?>
                    <div class="page-header__actions">
                        <button class="btn btn--primary" type="button" id="doc-new-toggle">Nouveau document</button>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="alert alert--neutral" id="doc-feedback" role="status" aria-live="polite" hidden style="margin-bottom: var(--sp-12);"></div>

                <?php if ($peutCreer || $peutGerer): ?>
                <section class="panel" id="doc-create-panel" hidden style="margin-bottom: var(--sp-16);">
                    <div class="panel__header"><h2 class="panel__title" id="doc-form-title">Nouveau document</h2></div>
                    <form class="panel__body" id="doc-create-form">
                        <input type="hidden" id="doc-id" value="">
                        <div class="form-grid">
                            <div class="field">
                                <label class="field__label" for="doc-title">Titre</label>
                                <input class="field__input" id="doc-title" name="title" required maxlength="255">
                            </div>
                            <div class="field">
                                <label class="field__label" for="doc-category">Catégorie</label>
                                <select class="field__input" id="doc-category" name="category">
                                    <option value="PROCEDURE">Procédure</option>
                                    <option value="POLITIQUE">Politique</option>
                                    <option value="QUALITE">Qualité</option>
                                    <option value="SECURITE">Sécurité</option>
                                    <option value="FOURNISSEUR">Fournisseur</option>
                                    <option value="PRODUIT">Produit</option>
                                    <option value="AUTRE">Autre</option>
                                </select>
                            </div>
                            <div class="field">
                                <label class="field__label" for="doc-tags">Mots-clés</label>
                                <input class="field__input" id="doc-tags" name="tags" maxlength="255" placeholder="Ex. réception, contrôle, litige">
                            </div>
                        </div>
                        <div class="field" style="margin-top: var(--sp-12);">
                            <label class="field__label" for="doc-content">Contenu</label>
                            <textarea class="field__input" id="doc-content" name="content" rows="6" required placeholder="Texte indexé pour le copilote IA…"></textarea>
                        </div>
                        <div class="form-actions">
                            <button class="btn btn--primary" type="submit" id="doc-submit">Enregistrer le document</button>
                            <button class="btn btn--ghost" type="button" id="doc-cancel">Annuler</button>
                        </div>
                    </form>
                </section>
                <?php endif; ?>

                <?php if ($documents === []): ?>
                    <div class="empty"><?php $illu = 'etat-vide-recherche'; $illuClass = 'empty__art'; include __DIR__ . '/../partials/illustration.php'; unset($illu, $illuClass); ?><p>Aucun document.</p></div>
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
                                    <?php if ($peutGerer || \App\Core\Rbac::can('documents.delete')): ?><th>Action</th><?php endif; ?>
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
                                    <td class="col-date"><?php echo htmlspecialchars(dt((string) ($d['created_at'] ?? ''))); ?></td>
                                    <?php if ($peutGerer || \App\Core\Rbac::can('documents.delete')): ?>
                                        <td>
                                            <div class="row-actions" style="display: flex; gap: var(--sp-4); flex-wrap: wrap;">
                                                <?php if ($peutGerer): ?>
                                                    <button class="btn btn--sm btn--secondary doc-edit" type="button" data-id="<?php echo (int) ($d['id'] ?? 0); ?>">Modifier</button>
                                                <?php endif; ?>
                                                <?php if ($peutGerer && \App\Core\Rbac::can('documents.delete')): ?>
                                                    <button class="btn btn--sm btn--ghost doc-delete" type="button" data-id="<?php echo (int) ($d['id'] ?? 0); ?>">Supprimer</button>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    <?php endif; ?>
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
        const panneau = document.getElementById('doc-create-panel');
        const boutonNouveau = document.getElementById('doc-new-toggle');
        const formulaire = document.getElementById('doc-create-form');
        const retour = document.getElementById('doc-feedback');
        const titrePanneau = document.getElementById('doc-form-title');
        const idDoc = document.getElementById('doc-id');
        const submit = document.getElementById('doc-submit');

        // Bandeau unique de la page pour tous les messages.
        const message = (texte, ok) => {
            if (!retour) return;
            retour.hidden = false;
            retour.className = 'alert alert--' + (ok ? 'success' : 'danger');
            retour.textContent = texte;
        };

        // Appel API : renvoie la réponse JSON, lève une erreur lisible en cas d'échec.
        const appel = async (url, options) => {
            const res = await fetch(url, options);
            const data = await res.json().catch(() => null);
            if (!res.ok) {
                throw new Error(data?.error?.message || 'La requête a échoué (HTTP ' + res.status + ').');
            }
            return data;
        };

        const ouvrirPanneau = (ouvert) => {
            if (panneau) panneau.hidden = !ouvert;
            if (boutonNouveau) boutonNouveau.textContent = ouvert ? 'Fermer le formulaire' : 'Nouveau document';
            if (ouvert && panneau) panneau.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        };

        const modeCreation = () => {
            if (idDoc) idDoc.value = '';
            if (titrePanneau) titrePanneau.textContent = 'Nouveau document';
            if (submit) submit.textContent = 'Enregistrer le document';
            if (formulaire) formulaire.reset();
        };

        // Ouverture / fermeture du panneau de création.
        boutonNouveau?.addEventListener('click', () => {
            if (!panneau) return;
            if (panneau.hidden) modeCreation();
            ouvrirPanneau(panneau.hidden);
        });
        document.getElementById('doc-cancel')?.addEventListener('click', () => ouvrirPanneau(false));

        // Modification : charge le document depuis l'API et préremplit le formulaire.
        document.querySelectorAll('.doc-edit').forEach((bouton) => {
            bouton.addEventListener('click', async () => {
                if (!panneau || !formulaire) return;
                bouton.disabled = true;
                try {
                    const charge = await appel('/api/documents/' + bouton.dataset.id, {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    });
                    if (!charge?.success || !charge.data) {
                        throw new Error('Chargement du document impossible.');
                    }
                    const doc = charge.data;
                    if (idDoc) idDoc.value = String(doc.id ?? bouton.dataset.id);
                    formulaire.querySelector('#doc-title').value = doc.title ?? '';
                    formulaire.querySelector('#doc-tags').value = doc.tags ?? '';
                    formulaire.querySelector('#doc-content').value = doc.content ?? '';
                    const selectCat = formulaire.querySelector('#doc-category');
                    const cat = String(doc.category ?? 'AUTRE');
                    if (selectCat && !Array.from(selectCat.options).some((o) => o.value === cat)) {
                        const option = document.createElement('option');
                        option.value = cat;
                        option.textContent = cat;
                        selectCat.appendChild(option);
                    }
                    if (selectCat) selectCat.value = cat;
                    if (titrePanneau) titrePanneau.textContent = 'Modifier le document';
                    if (submit) submit.textContent = 'Enregistrer les modifications';
                    ouvrirPanneau(true);
                } catch (e) {
                    message(e.message || 'Chargement du document impossible.', false);
                } finally {
                    bouton.disabled = false;
                }
            });
        });

        // Enregistrement (création ou modification).
        formulaire?.addEventListener('submit', async (evenement) => {
            evenement.preventDefault();
            const documentId = (idDoc?.value || '').trim();
            const enModification = documentId !== '';
            if (submit) submit.disabled = true;
            message('Enregistrement…', true);
            try {
                const payload = await appel(enModification ? '/api/documents/' + documentId : '/api/documents', {
                    method: enModification ? 'PUT' : 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf },
                    body: JSON.stringify({
                        title: formulaire.querySelector('#doc-title').value.trim(),
                        category: formulaire.querySelector('#doc-category').value,
                        tags: formulaire.querySelector('#doc-tags').value.trim(),
                        content: formulaire.querySelector('#doc-content').value.trim(),
                    }),
                });
                message(payload?.message || 'Document enregistré.', true);
                window.setTimeout(() => window.location.reload(), 600);
            } catch (e) {
                message(e.message || 'L’enregistrement a échoué.', false);
            } finally {
                if (submit) submit.disabled = false;
            }
        });

        // Suppression d'un document ou d'un fichier joint.
        const supprimer = async (url, bouton, confirmation) => {
            if (!window.confirm(confirmation)) return;
            bouton.disabled = true;
            try {
                await appel(url, {
                    method: 'DELETE',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf },
                });
                window.location.reload();
            } catch (e) {
                message(e.message || 'La suppression a échoué.', false);
                bouton.disabled = false;
            }
        };
        document.querySelectorAll('.doc-delete').forEach((bouton) => {
            bouton.addEventListener('click', () => supprimer(
                '/api/documents/' + bouton.dataset.id,
                bouton,
                'Supprimer ce document et ses fichiers joints ?'
            ));
        });
        document.querySelectorAll('.file-delete').forEach((bouton) => {
            bouton.addEventListener('click', () => supprimer(
                '/api/files/' + bouton.dataset.uuid,
                bouton,
                'Supprimer ce fichier ?'
            ));
        });

        // Téléversement d'un fichier joint.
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
                    await appel('/api/documents/' + form.dataset.document + '/files', {
                        method: 'POST',
                        body: data,
                        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf },
                    });
                    window.location.reload();
                } catch (e) {
                    error.textContent = e.message || 'Le téléversement a échoué.';
                    button.disabled = false;
                    button.textContent = 'Joindre';
                }
            });
        });
    })();
</script>
</body>
</html>
