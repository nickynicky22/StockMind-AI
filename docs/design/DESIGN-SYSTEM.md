# StockMind AI — système de design « Le carnet de stock »

Ce document décrit les fondations visuelles et les composants ajoutés par la
refonte. Tout est dans le dépôt : aucun CDN, aucune police distante, aucun
framework CSS.

## 1. Direction

Le carnet de stock : un fond papier ivoire, des surfaces blanches, des titres
en serif système (Palatino, Georgia), un texte sans système, des cartes
arrondies et des ombres chaudes. La palette métier reste indigo, encre, cyan
et violet.

| Rôle | Variable | Valeur |
|---|---|---|
| Papier (fond de page) | `--sm-paper` | `#F6F3EC` |
| Surface blanche | `--surface-1` | `#FFFFFF` |
| Sable (bordures, séparateurs) | `--sm-sand` | `#E5DECF` |
| Indigo (marque, actions) | `--sm-indigo` | `#4F46E5` |
| Encre (texte) | `--sm-ink` | `#0F172A` |
| Cyan (mouvement, coût) | `--sm-cyan` | `#0EA5E9` |
| Violet (dormance) | `--sm-violet` | `#7C3AED` |
| Titres | `--font-display` | `"Palatino Linotype", Palatino, Georgia, serif` |
| Texte | `--font-body` | `system-ui, -apple-system, "Segoe UI", sans-serif` |
| Code / SKU | `--font-mono` | `ui-monospace, "Cascadia Mono", Consolas, monospace` |

Les tokens sont déclarés dans `public/assets/css/design-system.css`, complétés
par les tokens existants de `tokens.css`. Le thème sombre est géré par
`html[data-theme="dark"]` (mêmes variables, valeurs sombres).

## 2. Fichiers

| Fichier | Rôle |
|---|---|
| `public/assets/css/design-system.css` | Tokens, surcharges de coquille, composants du récit, responsive, mouvement réduit |
| `public/assets/js/ui/narrative.js` | Révélation au défilement, compteurs animés, scrollytelling |
| `public/assets/js/ui/hero-3d.js` | Scène three.js de l'accueil (planches, cartons, lumières) |
| `public/assets/js/vendor/three.min.js` | three.js r149 vendorisé |
| `app/Services/StockStoryService.php` | Lecture seule des données du récit (valeur, manque, dormance, coût, mouvements) |
| `app/views/partials/dashboard-hero.php` | Héros de l'accueil + bandeau de chiffres + 3 cartes |
| `app/views/partials/stock-story.php` | Page Stock : manque / dort / coûte |
| `app/views/partials/product-story.php` | Fiche produit : récit du stock d'une référence |
| `app/views/partials/purchase-journey.php` | Achats : parcours en 4 étapes |
| `app/views/synthese/index.php` | Page `/synthese` : scrollytelling en 4 temps |

## 3. Composants

- **`.story-hero`** : héros sombre de l'accueil (indigo → encre), chiffres clés
  animés, actions, scène 3D. Sans WebGL ou avec mouvement réduit, la classe
  `.is-fallback` affiche l'illustration CSS `.story-boxes`.
- **`.story-ticker`** : bandeau de chiffres qui défile ; pause au survol et au
  focus ; doublon `aria-hidden="true"` ; défilement désactivé si mouvement
  réduit.
- **`.story-questions` / `.story-card`** : trois cartes « Ce qui va manquer »,
  « Ce qui dort », « Ce qui coûte », liste `.story-list`, badge `.story-card__no`.
- **`.journey`** : parcours de réapprovisionnement en 4 étapes (besoin →
  demande → commande → réception), chaque étape est un lien.
- **`.product-story` / `.product-gauge` / `.fact`** : récit d'une fiche produit
  (quantité, jauge seuil/max, 6 faits, derniers mouvements).
- **`.scrolly`** : section scrollytelling. La scène `.scrolly__stage` reste
  collante ; chaque `.scrolly__step` visible active le `.scrolly__panel` de même
  rang (`is-active`, `aria-current="step"`, `data-etape`).
- **`.stage-big`, `.stage-bar`, `.stage-chart`, `.stage-bars-chart`** : grands
  chiffres, barres par entrepôt, courbes SVG (`.draw-line`) et barres
  quotidiennes dessinées à l'activation.
- **`.story-metrics` / `.story-metric`** : bande de 4 chiffres clés.
- **`.story-cta`** : bandeau de clôture avec appel à l'action.
- **`.reveal`** : apparition douce à l'entrée dans le viewport (`is-visible`).

### Animations

| Effet | Déclencheur | Désactivation |
|---|---|---|
| Compteurs | `data-countup`, `data-decimales`, `data-suffixe`, `data-duree` | `prefers-reduced-motion` |
| Apparitions | IntersectionObserver sur `.reveal` | `prefers-reduced-motion` (tout visible) |
| Scrollytelling | IntersectionObserver sur `.scrolly__step` | sans JS : premier panneau visible |
| Tracé SVG | `.draw-line` à l'activation du panneau | mouvement réduit : tracé complet |
| Scène 3D | `requestAnimationFrame`, pause hors écran / onglet masqué | mouvement réduit : rendu fixe ; sans WebGL : repli CSS |

## 4. Accessibilité

- Contraste AA : texte encre sur papier et blanc ; textes secondaires
  `--text-2` / `--text-3` calibrés sur les surfaces claires.
- Navigation clavier : liens et boutons natifs, focus visible conservé
  (`:focus-visible` de `base.css`), `aria-current` sur l'étape active.
- Le contenu reste lisible sans JavaScript : le premier panneau est visible et
  les blocs `.reveal` sont affichés si `html.sm-js` est absent.
- Mouvement réduit respecté globalement (durées à 0, ticker arrêté, 3D figée).
- Responsive vérifié à 390 px de large : aucun débordement horizontal sur les
  cinq écrans.

## 5. Maquettes et captures

- Références : `docs/design/references.md`.
- Maquettes HTML : `docs/design/maquettes/{accueil,stock,produit,reappro}.html`.
- Maquettes rendues en PNG : `docs/design/maquette-<écran>-bureau.png` et
  `docs/design/maquette-<écran>-mobile.png`.
- Les maquettes mobiles sont capturées dans un cadre d'iPhone récent
  (`docs/design/maquettes/_frame-iphone.html`) : HTML/CSS, texte réel, pas
  d'image générée.
- Captures de l'application : `docs/screenshots/refonte-<écran>-{bureau,mobile}.png`
  (1440×900 et 390×844, Chrome headless via Playwright, session admin locale).
  L'écran `synthese` n'a pas de maquette : il a été conçu directement avec les
  mêmes composants.
