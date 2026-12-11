<?php
/**
 * Barre supÃ©rieure partagÃ©e par les pages mÃ©tier â€” StockMind AI
 * Style: Deep Midnight Utilitarianism & Telemetry Precision
 *
 * Variable attendue : $scope â€” libellÃ© de la page courante.
 */
$scope = $scope  'StockMind AI';
?>
        <header class="app-topbar">
            <div class="app-topbar__left">
                <button class="btn btn--icon btn--sm topbar-menu-btn" id="menu-toggle" aria-label="Ouvrir la navigation">
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M3 12h18M3 6h18M3 18h12"/>
                    </svg>
                </button>
                <!-- Breadcrumb / scope -->
                <div class="app-topbar__scope topbar-breadcrumb">
                    <span class="topbar-breadcrumb__root">StockMind Tower</span>
                    <svg class="topbar-breadcrumb__sep" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 18l6-6-6-6"/></svg>
                    <span class="topbar-breadcrumb__current"><?php echo htmlspecialchars($scope); ?></span>
                </div>
                <!-- Indicateur Copilot IA -->
                <div class="topbar-ai-badge" title="Moteur prÃ©dictif et copilote IA actifs">
                    <svg class="icon icon--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>
                    </svg>
                    <span>Copilot IA Actif</span>
                </div>
            </div>
            <div class="app-topbar__center">
                <!-- Recherche globale compacte -->
                <div class="topbar-search">
                    <svg class="topbar-search__icon icon icon--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>
                    </svg>
                    <input type="search" class="topbar-search__input" placeholder="Rechercher SKU, lot, emplacement, commande..." aria-label="Recherche globale">
                    <kbd class="topbar-search__kbd">âŒ˜K</kbd>
                </div>
            </div>
            <div class="app-topbar__right">
                <!-- Notifications rapides -->
                <button class="btn btn--icon btn--sm topbar-notif-btn" aria-label="Notifications" id="notif-toggle" title="Centre d'alertes">
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/>
                        <path d="M13.7 21a2 2 0 0 1-3.4 0"/>
                    </svg>
                    <span class="topbar-notif-dot" aria-hidden="true"></span>
                </button>
                <!-- Bascule de thÃ¨me -->
                <button class="btn btn--icon btn--sm" id="theme-selector" type="button" title="Basculer clair / sombre" aria-label="Basculer le thÃ¨me">
                    <svg class="icon topbar-theme-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32 1.41 1.41M2 12h2m16 0h2M4.93 19.07l1.41-1.41m11.32-11.32 1.41-1.41"/>
                    </svg>
                </button>
                <!-- Profil utilisateur opÃ©rationnel -->
                <div class="user-chip" role="button" tabindex="0" aria-label="Menu utilisateur">
                    <div class="user-chip__avatar">
                        <svg class="icon icon--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-7 8-7s8 3 8 7"/>
                        </svg>
                    </div>
                    <span class="user-chip__text"><?php echo htmlspecialchars(\App\Core\Auth::user()['first_name']  'OpÃ©rateur'); ?></span>
                    <svg class="icon icon--sm user-chip__chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M6 9l6 6 6-6"/>
                    </svg>
                </div>
            </div>
        </header>
        <style>
          .topbar-breadcrumb { display: flex; align-items: center; gap: 6px; font-size: 13px; font-family: var(--font-body); }
          .topbar-breadcrumb__root { color: var(--text-3); font-weight: 500; }
          .topbar-breadcrumb__sep { color: var(--border-2); flex: none; }
          .topbar-breadcrumb__current { color: var(--text-1); font-weight: 600; }
          .topbar-ai-badge { display: flex; align-items: center; gap: 6px; padding: 3px 8px; border-radius: 6px; background: rgba(5,20,36,0.8); border: 1px solid rgba(72,224,232,0.35); box-shadow: 0 0 8px rgba(72,224,232,0.20); color: var(--signal-cyan); font-size: 11px; font-weight: 700; letter-spacing: 0.04em; text-transform: uppercase; white-space: nowrap; }
          .topbar-ai-badge .icon { color: var(--signal-cyan); }
          .topbar-search { position: relative; display: flex; align-items: center; width: 340px; }
          .topbar-search__icon { position: absolute; left: 10px; color: var(--text-3); pointer-events: none; }
          .topbar-search__input { width: 100%; height: 34px; padding: 0 38px 0 32px; background: var(--bg-app); border: 1px solid var(--border-1); border-radius: 8px; color: var(--text-1); font-size: 13px; font-family: var(--font-body); transition: border-color var(--dur-1), box-shadow var(--dur-1); }
          .topbar-search__input::placeholder { color: var(--text-3); }
          .topbar-search__input:focus { outline: none; border-color: var(--accent-electric); box-shadow: 0 0 0 1px var(--accent-electric); }
          .topbar-search__kbd { position: absolute; right: 8px; padding: 2px 5px; border-radius: 4px; background: var(--surface-2); border: 1px solid var(--border-1); color: var(--text-3); font-size: 10px; font-family: var(--font-mono); pointer-events: none; }
          .topbar-notif-btn { position: relative; }
          .topbar-notif-dot { position: absolute; top: 6px; right: 6px; width: 7px; height: 7px; border-radius: 50%; background: var(--alert-coral); box-shadow: 0 0 8px rgba(255,133,94,0.4); }
          .user-chip { display: flex; align-items: center; gap: 6px; padding: 4px 8px; border-radius: 8px; cursor: pointer; border: 1px solid var(--border-1); background: var(--surface-1); transition: border-color var(--dur-1), background-color var(--dur-1); }
          .user-chip:hover { border-color: var(--border-2); background: var(--surface-hover); }
          .user-chip__avatar { width: 22px; height: 22px; border-radius: 50%; background: var(--surface-4); display: grid; place-items: center; color: var(--text-2); flex: none; }
          .user-chip__chevron { color: var(--text-3); }
        </style>

