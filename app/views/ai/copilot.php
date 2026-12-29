<?php
/**
 * Copilote IA — conversation en langage naturel.
 *
 * Données servies par la route /ai/copilot :
 *   $iaEtat  état de la couche IA (fournisseur, modèle, mode, indicateurs)
 *
 * Le contenu de la conversation est chargé par le client via l'API :
 *   GET  /api/ai/copilot/conversations
 *   GET  /api/ai/copilot/conversations/{uuid}
 *   POST /api/ai/copilot/ask
 *   POST /api/ai/copilot/messages/{id}/rate
 */

$iaEtat = is_array($iaEtat ?? null) ? $iaEtat : [];

$configure  = (bool) ($iaEtat['configure'] ?? false);
$mode       = (string) ($iaEtat['mode'] ?? 'moteur analytique local');
$fournisseur = (string) ($iaEtat['fournisseur'] ?? 'local');
$modele     = (string) ($iaEtat['modele'] ?? '');

$suggestions = [
    'Quels produits risquent la rupture de stock ?',
    'Quel est mon taux de service ces 30 derniers jours ?',
    'Où sont mes surstocks et quel capital immobilisent-ils ?',
    'Quels fournisseurs livrent en retard ?',
    'Comment se déroule la réception des marchandises ?',
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include __DIR__ . '/../partials/theme.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?php echo htmlspecialchars(\App\Core\Auth::csrfToken()); ?>">
    <title>Copilote IA — StockMind AI</title>
    <link rel="icon" type="image/svg+xml" href="/assets/img/favicon.svg">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/layout.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/utilities.css">
    <link rel="stylesheet" href="/assets/css/redesign.css">
    <link rel="stylesheet" href="/assets/css/design-system.css">
    <link rel="stylesheet" href="/assets/css/page-copilot.css">
    <link rel="stylesheet" href="/assets/css/ai-insights.css">
</head>
<body>
<a class="skip-link" href="#main">Aller au contenu</a>
<div class="app" data-sidebar="expanded">
    <?php $actif = '/ai/copilot'; include __DIR__ . '/../partials/sidebar.php'; ?>
    <div class="app-main">
        <?php $scope = 'Copilote IA'; include __DIR__ . '/../partials/topbar.php'; ?>
        <main class="app-content page-enter" id="main">
            <div class="app-content__inner">
                <div class="page-head">
                    <h1>Copilote IA & Télémétrie Décisionnelle</h1>
                    <span class="page-head__hint"><?php echo (int) ($iaEtat['conversations'] ?? 0); ?> conversation(s) · <?php echo (int) ($iaEtat['documents_indexes'] ?? 0); ?> document(s) indexé(s)</span>
                </div>

                <div class="copilot">
                    <aside class="copilot-aside">
                        <p class="copilot-aside__title">Historique</p>
                        <button class="btn btn--sm btn--primary" type="button" id="copilot-new">Nouvelle conversation</button>
                        <button class="btn btn--sm btn--ai" type="button" data-ai-briefing>Briefing du jour</button>
                        <ul class="copilot-conversations" id="copilot-conversations"></ul>
                    </aside>

                    <section class="copilot-main">
                        <div class="copilot-mode">
                            <span class="copilot-mode__badge<?php echo $configure ? '' : ' copilot-mode__badge--local'; ?>">
                                <?php echo $configure ? 'IA Gemini + moteur local' : 'IA locale'; ?>
                            </span>
                            <span>
                                <?php if ($configure): ?>
                                    Fournisseur <strong><?php echo htmlspecialchars($fournisseur); ?></strong>
                                    <?php if ($modele !== ''): ?>· modèle <strong><?php echo htmlspecialchars($modele); ?></strong><?php endif; ?>
                                    — réponse produite par le modèle, appuyée sur les données et la documentation internes.
                                <?php else: ?>
                                    Aucune clé Gemini configurée : les réponses proviennent du <strong>moteur analytique local</strong> (calculs déterministes sur les données réelles).
                                <?php endif; ?>
                            </span>
                        </div>

                        <div class="copilot-thread" id="copilot-thread" role="log" aria-live="polite" aria-label="Conversation avec le copilote"></div>

                        <div class="copilot-compose">
                            <div class="copilot-suggestions">
                                <?php foreach ($suggestions as $suggestion): ?>
                                    <button class="copilot-suggestion" type="button" data-question="<?php echo htmlspecialchars($suggestion); ?>">
                                        <?php echo htmlspecialchars($suggestion); ?>
                                    </button>
                                <?php endforeach; ?>
                            </div>

                            <form class="copilot-form" id="copilot-form" autocomplete="off">
                                <label class="visually-hidden" for="copilot-input">Votre question</label>
                                <textarea class="copilot-input" id="copilot-input" name="question" rows="2"
                                          placeholder="Posez votre question : stocks, ruptures, fournisseurs, procédures…"
                                          maxlength="4000" required></textarea>
                                <button class="btn btn--primary" type="submit" id="copilot-send">Envoyer</button>
                            </form>

                            <p class="copilot-status" id="copilot-status" role="status" aria-live="polite"></p>
                        </div>
                    </section>
                </div>
            </div>
        </main>
    </div>
    <div class="app-scrim" data-sidebar-close hidden></div>
</div>
<script type="module" src="/assets/js/core/dom.js"></script>
<script type="module" src="/assets/js/ui/menu.js"></script>
<script type="module">
    import { initTheme } from '/assets/js/ui/theme.js';
    import { initCopilot } from '/assets/js/ui/copilot.js';
    import { initAiInsights } from '/assets/js/ui/ai-insights.js';

    initTheme();
    initAiInsights();
    
    initCopilot();
</script>
</body>
</html>

