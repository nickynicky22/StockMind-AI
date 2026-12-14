<?php
/**
 * Fournisseurs — liste des fournisseurs.
 */

$state = $state ?? 'loading';
$error = $error ?? null;
$suppliers = $suppliers ?? [];
$meta = $meta ?? [];
$search = $search ?? '';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Fournisseurs — StockMind AI</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🏢</text></svg>">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <style nonce="<?php echo htmlspecialchars($cspNonce ?? ''); ?>">
        .table-wrap { overflow-x: auto; border: 1px solid var(--border-1); border-radius: var(--r-md); background-color: var(--surface-1); }
        .table { width: 100%; border-collapse: collapse; font-size: var(--fs-13); }
        .table th { text-align: left; padding: var(--sp-12) var(--sp-16); background-color: var(--surface-2); font-weight: var(--fw-medium); border-bottom: 1px solid var(--border-1); white-space: nowrap; }
        .table td { padding: var(--sp-12) var(--sp-16); border-bottom: 1px solid var(--border-subtle); white-space: nowrap; }
        .pagination { display: flex; align-items: center; justify-content: space-between; gap: var(--sp-12); margin-top: var(--sp-16); }
        .pagination__count { font-size: var(--fs-13); color: var(--text-2); }
        .toolbar { display: flex; gap: var(--sp-8); flex-wrap: wrap; align-items: center; margin-bottom: var(--sp-16); }
        .toolbar__search { flex: 1 1 280px; display: flex; gap: var(--sp-4); }
    </style>
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="app" data-sidebar="compact">
    <?php include __DIR__ . '/../partials/sidebar.php'; ?>
    <div class="app-main">
        <?php include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content" id="main" tabindex="0">
            <div class="app-content__inner">
                <?php if ($state === 'loading'): ?>
                    <div class="loading"><span class="spinner"></span>Chargement des fournisseurs…</div>
                <?php elseif ($state === 'unauthorized'): ?>
                    <div class="error-banner">Session expirée — veuillez vous reconnecter.</div>
                    <script nonce="<?php echo htmlspecialchars($cspNonce ?? ''); ?>">window.location.href = '/login';</script>
                <?php elseif ($state === 'forbidden'): ?>
                    <div class="error-banner">Vous n'avez pas la permission d'accéder à cette liste (suppliers.view).</div>
                <?php elseif ($state === 'error'): ?>
                    <div class="error-banner"><?php echo htmlspecialchars($error['message'] ?? 'Erreur'); ?></div>
                <?php else: ?>
                    <div class="page-header">
                        <div class="page-header__main">
                            <h1 class="page-header__title">Fournisseurs</h1>
                            <p class="page-header__description">Référentiel des fournisseurs et partenaires.</p>
                        </div>
                    </div>
                    <div class="toolbar">
                        <div class="toolbar__search">
                            <svg class="icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                            <input type="search" id="search-input" placeholder="Rechercher…" value="<?php echo htmlspecialchars($search); ?>">
                        </div>
                        <div class="btn-group" style="margin-left: auto;">
                            <a class="btn btn--sm btn--secondary" href="/api/export/suppliers?format=csv" title="Exporter en CSV" download>
                                <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg> CSV
                            </a>
                            <a class="btn btn--sm btn--secondary" href="/api/export/suppliers?format=excel" title="Exporter en Excel" download>
                                <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg> Excel
                            </a>
                        </div>
                    </div>
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Code</th>
                                    <th>Raison sociale</th>
                                    <th>Email</th>
                                    <th>Téléphone</th>
                                    <th>Statut</th>
                                    <th>Score</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($suppliers as $s): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($s['code'] ?? '—'); ?></td>
                                    <td><?php echo htmlspecialchars($s['name'] ?? '—'); ?></td>
                                    <td><?php echo htmlspecialchars($s['email'] ?? '—'); ?></td>
                                    <td><?php echo htmlspecialchars($s['phone'] ?? '—'); ?></td>
                                    <td><?php echo htmlspecialchars($s['status'] ?? '—'); ?></td>
                                    <td><?php echo htmlspecialchars($s['score_global'] ?? '—'); ?></td>
                                    <td><a class="btn btn--sm btn--ghost" href="/suppliers/<?php echo (int)($s['id'] ?? 0); ?>">Détail</a></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if (!empty($meta)): ?>
                        <div class="pagination">
                            <span class="pagination__count"><?php echo (int)$meta['page']; ?>/<?php echo (int)$meta['total_pages'] ?? '0'; ?> · <?php echo (int)$meta['total']; ?> fournisseur(s)</span>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </main>
    </div>
</div>
<script src="/assets/js/core/dom.js"></script>
<script src="/assets/js/ui/menu.js"></script>
</body>
</html>
