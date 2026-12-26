# StockMind AI — Identité visuelle

> Document de référence, rédigé avant toute production graphique ou modification
> de l'interface. Il décrit la marque, le logo, la palette, les typographies,
> les illustrations et leur emplacement dans l'application réelle.
>
> Date : 24 décembre 2026 (mise à jour après intégration des visuels générés).

---

## 1. Positionnement et personnalité

StockMind AI est un outil de travail pour les équipes qui gèrent du stock au
quotidien : magasiniers, gestionnaires de stock, achats, commerciaux, direction
et analystes. La plateforme suit les produits et leurs variantes, les
entrepôts, les mouvements, les achats, les ventes, les livraisons et les
inventaires. L'assistant IA lit ces données réelles et explique ce qu'il
constate, sans inventer de chiffre.

La marque doit inspirer **le calme et la précision d'un bon inventaire** :

- **Claire** : une information par écran, des libellés simples, aucun décor
  inutile. L'interface reste dense mais lisible pendant une journée entière.
- **Fiable** : les chiffres sont traçables. Une quantité, un mouvement, une
  alerte portent leur origine. La couleur ne porte jamais seule le sens.
- **Utile** : chaque élément visuel aide à décider ou à agir. Pas de
  clinquant, pas de promesse abstraite.
- **Humaine et discrète** : l'IA est un éclaireur, pas une vedette. Elle porte
  un accent cyan et violet distinct, et signale toujours qu'un contenu est
  estimé ou généré.

En une phrase : **StockMind AI rend le stock lisible, traçable et actionnable.**

Ce que la marque n'est pas : un tableau de bord « futuriste » sombre et
lumineux, un logiciel ludique, une marque de luxe. Le bleu indigo est posé,
le cyan est un signal réservé à l'IA et aux flux, le reste est neutre.

---

## 2. Logo

### 2.1 Idée

Le logo s'appelle **« le Cube Éclairé »**. Il assemble les deux mots du nom :

- **Stock** : un cube isométrique, la boîte entreposée, le colis, l'unité de
  stock. Ses trois faces visibles rappellent une pile, une étagère, un volume.
- **Mind** : une étincelle à quatre branches posée sur la face supérieure du
  cube. Elle figure l'intelligence qui éclaire la donnée, sans cerveau, sans
  robot et sans éclair de bande dessinée.

Le cube est stable, posé sur sa pointe basse. L'étincelle est centrée sur la
face du dessus : elle éclaire le stock, elle ne le remplace pas.

### 2.2 Construction géométrique (grille 64 × 64)

Le symbole est construit sur une grille de 64 unités, marge de sécurité de
8 unités sur les côtés.

**Cube isométrique**

| Sommet | Coordonnées (x ; y) | Rôle |
| --- | --- | --- |
| T | 32 ; 7 | sommet haut |
| R | 54 ; 19 | sommet droit |
| B | 32 ; 31 | sommet central |
| L | 10 ; 19 | sommet gauche |
| L₂ | 10 ; 45 | bas gauche |
| B₂ | 32 ; 57 | pointe basse |
| R₂ | 54 ; 45 | bas droit |

- Face supérieure : polygone **T-R-B-L**, couleur `#6366F1`.
- Face gauche : polygone **L-B-B₂-L₂**, couleur `#4F46E5`.
- Face droite : polygone **B-R-R₂-B₂**, couleur `#3730A3`.
- Largeur totale : 44 unités. Hauteur totale : 50 unités. Rapport largeur /
  hauteur : **0,88**.
- Les arêtes intérieures visibles (L-B, B-R, B-B₂) sont séparées par un filet
  blanc de 1,5 unité, pour conserver la lecture des volumes à petite taille.

**Étincelle**

- Centrée sur la face supérieure, au point **32 ; 19**.
- Quatre branches : rayon horizontal 8 unités, rayon vertical 8 unités.
- Sommets : (32 ; 11), (34,5 ; 16,5), (40 ; 19), (34,5 ; 21,5), (32 ; 27),
  (29,5 ; 21,5), (24 ; 19), (29,5 ; 16,5).
- Couleur blanche `#FFFFFF` sur les fonds colorés ; cyan `#0EA5E9` sur fond
  sombre.

**Zone de respiration** : autour du symbole, réserver une marge égale à la
largeur d'une branche de l'étincelle, soit 1/8 de la largeur du symbole
(8 unités sur 64). Aucun texte, aucune bordure, aucune icône ne doit entrer
dans cette zone.

**Taille minimale** : 24 px pour le symbole complet, 16 px pour le favicon et
le monogramme.

### 2.3 Déclinaisons

Toutes les déclinaisons existent en SVG dans `public/assets/img/brand/` et
`public/assets/img/`.

| Forme | Fichier | Description | Usage |
| --- | --- | --- | --- |
| Symbole seul | `brand/logo-symbole.svg` | Le cube et son étincelle, fond transparent, viewBox 0 0 64 64. | Filigranes, pied de page, partage, documents. |
| Monogramme | `brand/logo-monogramme.svg` | Carré arrondi indigo `#4F46E5` (rayon 16 sur 64) portant un **M** blanc géométrique : deux jambages de 6 unités, hauteur 32 unités, V central descendant à y = 40. | Avatar, favicon, icône compacte, app icon réduite. |
| Version horizontale | `brand/logo-horizontal.svg` | Symbole à gauche, mot « StockMind » en indigo encre, « AI » en cyan signal, sur une seule ligne. Hauteur du symbole = hauteur de la ligne de texte. | En-tête de document, courriel, page de connexion bureau, signature. |
| Version verticale | `brand/logo-vertical.svg` | Symbole centré au-dessus du mot « StockMind AI », puis la baseline « Gestion de stock intelligente » en gris ardoise. | Page de connexion mobile, couverture, présentations. |
| Carré application / réseaux | `brand/logo-carre.svg` | Carré 512 × 512, coins arrondis (rayon 112), fond indigo `#4F46E5`, cube clair et étincelle cyan `#0E7490`. Lisible à 1024 px comme à 40 px. | Icône d'application, réseaux sociaux, vignette de partage. |
| Favicon | `public/assets/img/favicon.svg` | Carré arrondi indigo `#4F46E5`, cube clair et étincelle cyan `#0EA5E9`. Exports PNG 16/32/48 et `public/favicon.ico`. | Onglet du navigateur. |
| Version monochrome | `brand/logo-monochrome.svg` | Cube en contour (trait 3 unités) et étincelle pleine, une seule encre `#0F172A`. Utilisable en `currentColor` dans un SVG inline. | Impression noir et blanc, tampon, gravure, documents administratifs. |
| Version sur fond sombre | `brand/logo-fond-sombre.svg` | Symbole éclairci (faces `#818CF8`, `#6366F1`, `#4F46E5`) et mot en blanc `#F8FAFC`, « AI » en cyan clair `#38BDF8`. | Barre latérale sombre, thème sombre, présentations sur fond nuit. |
| Logo de l'application | `public/assets/img/logo.svg` | Symbole cube seul dans un carré indigo arrondi, étincelle cyan. | Mode replié de la barre latérale, favicon, icône compacte. |
| Logo horizontal clair | `brand/logo-horizontal-clair.webp` / `.png` | Cube + « StockMind AI » (texte indigo encre, « AI » cyan) sur fond transparent, 1165 × 298. | Barre latérale en thème clair, carte de connexion mobile, README. |
| Logo horizontal sombre | `brand/logo-horizontal-sombre.webp` / `.png` | Cube + « StockMind AI » (texte blanc, « AI » cyan) sur fond transparent, 1200 × 330. | Connexion (panneau gauche), barre latérale en thème sombre, README en thème sombre. |
| Logo vertical | `brand/logo-vertical.webp` / `.png` | Cube au-dessus de « StockMind AI » et de la devise « Gestion de stock intelligente », texte sombre sur fond transparent, 729 × 677. | Documentation et présentations sur fond clair. |

<img src="../public/assets/img/brand/logo-vertical.png" alt="Logo vertical StockMind AI — Gestion de stock intelligente" width="240">

Le mot-symbole est toujours écrit **StockMind AI** (deux majuscules à « AI »,
une espace avant « AI »). Dans le logo horizontal, « StockMind » est en gras
(800) et « AI » en cyan signal, même graisse.

### 2.4 Règles d'usage

- Poser le logo sur un fond uni ou très peu contrasté : blanc, gris très clair
  `#F4F6FB`, indigo encre `#0F172A` ou indigo `#4F46E5`.
- Sur fond sombre, utiliser la version fond sombre ou le symbole aux couleurs
  éclaircies ; ne jamais poser le mot indigo encre sur un fond nuit.
- Conserver les proportions. Toujours redimensionner le logo de façon
  proportionnelle.
- Laisser la zone de respiration libre.
- Utiliser le monogramme seul quand l'espace est plus petit que 120 px de
  large, ou quand la marque est déjà nommée à côté (onglet, avatar).
- En monochrome, accepter une seule encre ; ne pas simuler les trois faces par
  des gris différents.

### 2.5 Interdits

- Ne pas déformer, étirer, pencher ni faire pivoter le logo.
- Ne pas changer les couleurs des faces, de l'étincelle ou du mot « AI ».
- Ne pas ajouter d'ombre portée, de contour, de halo, de reflet ou de
  dégradé supplémentaire.
- Ne pas placer le logo dans un cercle, un badge ou une bulle qui n'est pas
  prévu.
- Ne pas écrire « Stock Mind », « StockMindAI » ou « StockMind-AI » dans le
  logo.
- Ne pas utiliser le logo comme fond de page, motif répété ou image de
  décoration.
- Ne pas animer le logo en permanence. Seul l'indicateur de chargement
  dédié du tableau de bord a une animation lente et documentée.
- Ne pas utiliser l'étincelle seule comme logo : elle est toujours portée par
  le cube, sauf dans les illustrations où elle marque un contenu IA.

---

## 3. Palette

Les couleurs reprennent les jetons déjà en place dans `public/assets/css/tokens.css`
et `redesign.css`. Aucune couleur nouvelle n'est introduite sans mise à jour de
ces jetons.

### 3.1 Couleurs de marque

| Rôle | Nom | Code hexadécimal | Usage |
| --- | --- | --- | --- |
| Primaire | Indigo StockMind | `#4F46E5` | Actions principales, logo, liens, onglet actif. |
| Primaire foncé | Indigo profond | `#3730A3` | Survol, face droite du cube, textes sur fond indigo clair. |
| Primaire clair | Indigo ciel | `#6366F1` | Face haute du cube, accents doux, états sélectionnés. |
| Primaire très clair | Indigo brume | `#EEF2FF` | Fonds d'icônes, sélections, badges doux. |
| Signal IA | Cyan signal | `#0EA5E9` | Réservé à l'IA et aux flux : étincelle sur fond sombre, éléments de l'assistant, courbes prévisionnelles. En thème sombre : `#38BDF8`. |
| Encre | Indigo encre | `#0F172A` | Texte principal, fonds de la barre latérale sombre, logo monochrome. |

### 3.2 Neutres

| Rôle | Code | Usage |
| --- | --- | --- |
| Blanc | `#FFFFFF` | Surfaces, cartes, texte sur indigo. |
| Fond d'application | `#F4F6FB` | Arrière-plan général (thème clair). |
| Fond secondaire | `#F8FAFC` | En-têtes, zones creuses. |
| Bordure | `#E4E9F2` | Séparateurs, contours de cartes. |
| Bordure forte | `#CBD5E1` | Champs, boutons secondaires. |
| Texte secondaire | `#475569` | Descriptions, légendes. |
| Texte tertiaire | `#7B8799` | Métadonnées (vérifié AA sur surfaces claires). |
| Fond sombre | `#0A1020` | Arrière-plan du thème sombre. |
| Surface sombre | `#111827` | Cartes du thème sombre. |

### 3.3 Couleurs d'état (métier)

| État | Texte / trait | Fond | Signification |
| --- | --- | --- | --- |
| Succès | `#047857` | `#ECFDF5` | Entrée, réception, validation, disponibilité. |
| Avertissement | `#B45309` | `#FFFBEB` | Sous seuil, reliquat, retard à surveiller. |
| Danger | `#DC2626` | `#FEF2F2` | Rupture, anomalie critique, refus. |
| Information | `#2563EB` | `#EFF6FF` | Information neutre, transport, réservation. |
| IA | `#7C3AED` | `#F5F3FF` | Contenu produit ou suggéré par un modèle. Le violet reste réservé à cet usage. |

Règle d'accessibilité : tout texte porte un contraste d'au moins **4,5:1**.
Les couleurs d'état ne sont jamais utilisées seules : elles accompagnent
toujours un libellé, une icône ou une forme.

### 3.4 Répartition dans une illustration

- 60 % de neutres clairs ou sombres selon le fond ;
- 30 % d'indigo (formes principales, volumes) ;
- 10 % de cyan signal (étincelle, nœud, flux IA), jamais plus.
- Le violet `#7C3AED` et le rose ne servent pas dans les illustrations de
  marque : ils restent dans l'interface pour les états et l'IA.

---

## 4. Typographies

Aucune police n'est téléchargée : la plateforme fonctionne hors ligne. Les
polices sont déclarées en pile système.

| Usage | Police | Graisse | Remarque |
| --- | --- | --- | --- |
| Titres, KPI, logo | `Manrope`, puis `Inter`, `Segoe UI`, `system-ui`, `sans-serif` | 700 à 800 | Lettrage serré (`-0.02em`), chiffres tabulaires. |
| Texte courant, tableaux, formulaires | `Inter`, `Segoe UI`, `system-ui`, `-apple-system`, `sans-serif` | 400, 500, 600 | Interlignage 1,5 pour le texte, 1,25 pour les titres. |
| Données techniques (SKU, références, codes-barres) | `ui-monospace`, `Cascadia Mono`, `Consolas`, `monospace` | 400 à 600 | Chiffres tabulaires obligatoires. |
| Mot-symbole du logo | `Inter` 800 (ou tracé vectoriel équivalent) | 800 | « AI » en cyan, même graisse. |

Échelle utilisée dans l'interface : 11 / 12 / 13 / 14 / 15 / 16 / 18 / 20 / 24
/ 28 / 32 px. Les titres de page sont à 25–26 px en graisse 800, les valeurs
d'indicateurs à 28 px, les libellés de tableau à 11–12 px en capitales
espacées. Ne pas descendre sous 11 px pour un texte lisible.

Les polices ne sont pas embarquées dans les SVG d'illustration. Le logo
horizontal et vertical utilise une pile système ; pour l'impression ou un
usage tiers, convertir le texte en courbes si la police disponible diffère.

---

## 5. Images et illustrations de l'application

Style commun : **vecteur plat, géométrie douce, sans dégradé décoratif, sans
photographie, sans emoji**. Les volumes sont isométriques ou frontaux, les
traits sont arrondis (2 à 3 px sur une base 24), les formes sont simples. Les
illustrations sont décoratives ou pédagogiques : elles portent toujours un
texte à côté ou un `alt` utile quand elles expliquent. Aucune image de stock
générique, aucun visage, aucun logo de tiers.

Chaque illustration est listée avec son rôle, son style, sa composition, ses
couleurs, son format et son emplacement. La colonne **Mode** distingue :

- **WebP/PNG généré** : visuel raster livré en WebP (prioritaire) et PNG (repli) ;
- **SVG produit** : fichier vectoriel créé dans ce dépôt ;
- **CSS** : motif ou effet réalisé uniquement en feuille de style, sans
  fichier image ;
- **Génération d'image ultérieure** : visuel non produit aujourd'hui, à créer
  plus tard avec un outil de génération d'images.

| # | Image / rôle | Mode | Fichier | Écran et emplacement |
| --- | --- | --- | --- | --- |
| 1 | Visuel de connexion — montrer le stock, les flux et l'IA sur un seul espace | **WebP/PNG généré** | `illustrations/accueil.webp` / `.png` | Page `/login`, panneau gauche `.login-visual__figure`. |
| 2 | En-tête du tableau de bord — rappeler le pilotage par les données | **WebP/PNG généré** | `illustrations/bandeau-graphique.webp` / `.png` | En-tête de `/dashboard`, `/analytics` et `/reports/ai` (`.page-head__art`). |
| 3 | État vide « aucun produit » | **WebP/PNG généré** | `illustrations/etat-vide-ajout.webp` / `.png` et `etat-vide-recherche.webp` / `.png` | Liste `/products` quand la liste est vide ou filtrée. |
| 4 | État vide « aucune vente » | **WebP/PNG généré** | `illustrations/livraison-commande.webp` / `.png` | Liste `/sales`, livraisons et entrepôts sans donnée. |
| 5 | État vide « aucun mouvement » | **WebP/PNG généré** | `illustrations/mouvements-cycle.webp` / `.png` | Journal `/movements`, tâches WMS, retours clients. |
| 6 | Assistant IA — aider à poser une bonne question | **WebP/PNG généré** + **CSS** | `illustrations/ia-pilotage.webp` / `.png` | Fil de conversation vide du copilote (`/ai/copilot`, `.copilot-empty`), états vides et blocs IA. |
| 7 | En-têtes de sections — repère de lecture | **CSS** | — (aucun fichier) | Trait court indigo devant `.page-head__eyebrow` et séparateur de `.panel__header` / `.section__header`, réalisés en pseudo-éléments CSS. |
| 8 | Page d'erreur 404 | **WebP/PNG généré** | `illustrations/erreur-404.webp` / `.png` | Page HTML « page introuvable » servie par `Application::notFoundResponse()` sur une adresse inconnue hors API. |
| 9 | Page d'erreur 500 | **WebP/PNG généré** | `illustrations/erreur-500.webp` / `.png` | Page HTML d'erreur technique servie hors API par `Application::serverErrorPage()`. |
| 10 | Écran de chargement | **SVG inline** + **CSS** | dans `app/views/dashboard/index.php` | Bloc de chargement du tableau de bord (`/dashboard`) quand les indicateurs ne sont pas encore là ; animation CSS lente respectant `prefers-reduced-motion`. |
| 11 | Page d'inscription | **SVG produit** | `illustrations/inscription.svg` | Page `/register`, au-dessus du titre dans `.login-card__header` (`.auth-card__art`). |
| 12 | Réinitialisation du mot de passe | **SVG produit** | `illustrations/reinitialisation-mot-de-passe.svg` | Page `/reset-password` (demande et nouveau mot de passe), au-dessus du titre dans la carte (`.auth-card__art`). |
| 13 | En-tête de la fiche produit | **SVG produit** | `illustrations/fiche-produit.svg` | En-tête de `/products/{id}` et `/products/form` (`app/views/products/form.php`), bloc `.product-header__art`. |
| 14 | Banques d'illustrations plus riches (scènes d'entrepôt photoréalistes, tutoriels visuels, couvertures de rapports) | **Génération d'image ultérieure** | à définir | Non installées aujourd'hui. À produire plus tard uniquement si un écran en a besoin, en respectant la palette et le style plat ci-dessus. |

### 5.1 Visuels générés intégrés (décembre 2026)

Les 19 illustrations ci-dessous sont livrées en WebP (prioritaire) et PNG (repli)
dans `public/assets/img/illustrations/`. Elles sont affichées par
`app/views/partials/illustration.php`, qui s'appuie sur `partials/picture.php`.
Les images décoratives portent `alt=""` et `aria-hidden="true"` ; le chargement
est différé (`loading="lazy"`) hors écran. Les visuels 404, 500 et le visuel
d'accueil sont chargés immédiatement (`loading="eager"`) avec un `alt` utile.

| Visuel | Fichiers | Emplacement dans l'application |
| --- | --- | --- |
| Visuel d'accueil | `accueil.webp` / `.png` | Page `/login`, panneau gauche `.login-visual__figure`. |
| Pilotage IA | `ia-pilotage.webp` / `.png` | Accueil vide du copilote `/ai/copilot` (`.copilot-empty`), états vides des recommandations, décisions, simulations, comparaison, prévisions et note d'anomalie ; bloc « Aucune recommandation en attente » du tableau de bord. |
| Erreur réseau | `erreur-reseau.webp` / `.png` | En-tête décoratif de `/health` (santé applicative). |
| Recherche sans résultat | `etat-vide-recherche.webp` / `.png` | Liste produits en recherche, reliquats, stock, catégories, marques, unités, référentiels, documents, surstock, anomalies et historique de score fournisseur. |
| Confirmation après action | `confirmation-succes.webp` / `.png` | Modale d'import CSV des produits, encart de succès après import. |
| Tableau de bord | `tableau-de-bord.webp` / `.png` | État vide de l'analytique, tableaux de bord par rôle, fiches de score fournisseur. |
| Livraison et commande | `livraison-commande.webp` / `.png` | États vides des ventes, livraisons et entrepôts. |
| Page 404 | `erreur-404.webp` / `.png` | `app/views/errors/404.php`, illustration principale. |
| Page 500 | `erreur-500.webp` / `.png` | `app/views/errors/500.php`, page d'erreur technique servie hors API par `Application::serverErrorPage()`. |
| Colis atelier | `colis-atelier.webp` / `.png` | État vide des campagnes d'inventaire, en-tête décoratif des paramètres. |
| Mouvements en cycle | `mouvements-cycle.webp` / `.png` | États vides des mouvements, tâches WMS, retours clients et blocs réappro/cross-docking du WMS. |
| Validation simple | `confirmation-valide.webp` / `.png` | État vide « Aucune alerte ouverte » de `/alerts`. |
| Fiches tiers | `fiches-tiers.webp` / `.png` | États vides des listes clients et fournisseurs. |
| Bandeau graphique | `bandeau-graphique.webp` / `.png` | En-têtes décoratifs de `/dashboard`, `/analytics` et `/reports/ai`. |
| État vide d'ajout | `etat-vide-ajout.webp` / `.png` | Liste produits vide sans recherche (créer ou importer un premier produit). |
| Bon de commande | `bon-commande.webp` / `.png` | États vides des commandes fournisseurs et des demandes d'achat. |
| Entrées et sorties | `entrees-sorties-stock.webp` / `.png` | En-tête décoratif du journal des mouvements `/movements`. |
| Alerte de stock | `alerte-stock.webp` / `.png` | État vide « Aucun risque de rupture » de `/risks`. |
| Confirmation rapide | `confirmation-simple.webp` / `.png` | Bloc « Aucune alerte active » du tableau de bord. |

Trois illustrations SVG complètent ces visuels pour les écrans d'inscription
(`inscription.svg`), de réinitialisation du mot de passe
(`reinitialisation-mot-de-passe.svg`) et l'en-tête de la fiche produit
(`fiche-produit.svg`). Elles reprennent les traits arrondis, les aplats
lavande et les accents cyan de la série, sans texte incrusté, sur fond
transparent. Le thème sombre les éclaircit par un léger filtre CSS
(`html[data-theme="dark"]`). Sur mobile (390 px), elles se réduisent sans
déborder : 112 px pour les pages d'authentification et 92 px pour la fiche
produit.

Les neuf anciens SVG historiques (`login-hero.svg`, `dashboard-flux.svg`,
`etat-vide-produits.svg`, `etat-vide-ventes.svg`, `etat-vide-mouvements.svg`,
`ia-assistant.svg`, `error-404.svg`, `error-403.svg` et `chargement.svg`) ont
été supprimés après vérification qu'aucune vue, feuille de style, script, test
ou documentation ne les référençait plus. Le chargement du tableau de bord,
seul usage restant de `chargement.svg`, est désormais un SVG inline dans
`app/views/dashboard/index.php`.

### 5.2 Détail des illustrations SVG ajoutées

**11. `inscription.svg` — page d'inscription**

- Rôle : accueillir sans gêner la saisie et rappeler la création d'un compte.
- Composition : colis isométrique indigo, carte de profil flottante avec
  pastille plus cyan, cercle en pointillés, étincelles et ligne de sol.
- Couleurs : contours `#6366F1`, aplats `#EEF2FF` / `#E0E7FF` / `#C7D2FE`,
  accents cyan `#0EA5E9` et `#38BDF8`.
- Format : SVG transparent, viewBox 280 × 200, sans texte.
- Affichage : `.auth-card__art` centré au-dessus du titre, largeur 150 px
  (112 px sous 640 px), `alt=""` et `aria-hidden="true"`.

**12. `reinitialisation-mot-de-passe.svg` — réinitialisation du mot de passe**

- Rôle : évoquer la sécurité du compte sans ton alarmiste.
- Composition : cadenas indigo devant un colis, clé cyan flottante, cercle en
  pointillés et étincelles.
- Couleurs : contours `#6366F1` / `#4F46E5`, aplats lavande, accents `#0EA5E9`
  et `#38BDF8`.
- Format : SVG transparent, viewBox 280 × 200, sans texte.
- Affichage : `.auth-card__art` au-dessus du titre, sur la demande comme sur le
  choix du nouveau mot de passe.

**13. `fiche-produit.svg` — en-tête de la fiche produit**

- Rôle : identifier la fiche d'un produit (colis étiqueté, données associées).
- Composition : colis isométrique avec bande adhésive, étiquette suspendue,
  petite carte de barres indigo, étincelles cyan et ligne de sol.
- Couleurs : contours `#6366F1`, aplats `#EEF2FF` / `#E0E7FF` / `#C7D2FE`,
  accents cyan `#0EA5E9` et `#38BDF8`.
- Format : SVG transparent, viewBox 280 × 200, sans texte.
- Affichage : `.product-header__art` dans l'en-tête de `/products/{id}` et
  `/products/form`, largeur 144 px (92 px sous 640 px), `alt=""` et
  `aria-hidden="true"`.

---
## 6. Application et cohérence avec l'existant

- Les jetons de couleur existants (`tokens.css`, `redesign.css`) ne changent
  pas : l'identité s'appuie sur l'indigo `#4F46E5`, l'indigo encre `#0F172A`
  et le cyan signal déjà présents.
- Les nouveaux fichiers sont rangés dans `public/assets/img/brand/` et
  `public/assets/img/illustrations/`. Les fichiers historiques
  `public/assets/img/logo.svg` et `public/assets/img/favicon.svg` sont mis à
  jour pour que tous les écrans existants en profitent sans modification de
  leurs chemins.
- Les illustrations sont chargées comme simples images locales, sans CDN ni
  police distante. Les SVG décoratifs portent `alt=""` et
  `aria-hidden="true"` ; les SVG porteurs de sens ont un titre accessible.
- Les règles CSS ajoutées vivent dans `redesign.css` (composants communs) et
  `page-copilot.css` (assistant). Les adaptations responsive suivent les
  points de rupture existants : 1024 px pour l'en-tête, 640 px pour les
  états vides.
- Les contrastes sont vérifiés dans les deux thèmes (clair et sombre). Les
  images ne portent jamais le sens à la place du texte.

---

## 7. Fichiers livrés

| Fichier | Nature |
| --- | --- |
| `documentation/identite_visuelle.md` | Ce document. |
| `public/assets/img/brand/logo-symbole.svg` | Symbole seul. |
| `public/assets/img/brand/logo-monogramme.svg` | Monogramme M. |
| `public/assets/img/brand/logo-horizontal.svg` | Version horizontale. |
| `public/assets/img/brand/logo-vertical.svg` | Version verticale. |
| `public/assets/img/brand/logo-carre.svg` | Carré application et réseaux. |
| `public/assets/img/brand/logo-monochrome.svg` | Version monochrome. |
| `public/assets/img/brand/logo-fond-sombre.svg` | Version sur fond sombre. |
| `public/assets/img/logo.svg` | Logo affiché dans l'interface (carré application). |
| `public/assets/img/favicon.svg` | Favicon (monogramme). |
| `public/assets/img/illustrations/inscription.svg` | Illustration page d'inscription. |
| `public/assets/img/illustrations/reinitialisation-mot-de-passe.svg` | Illustration réinitialisation du mot de passe. |
| `public/assets/img/illustrations/fiche-produit.svg` | Illustration en-tête de la fiche produit. |
| `public/assets/img/brand/app-icon.svg` + `app-icon-1024.png`, `-512.png`, `-192.png` | Icône d'application vectorielle et ses exports PNG. |
| `public/assets/img/brand/favicon-16.png`, `favicon-32.png`, `favicon-48.png`, `public/favicon.ico` | Favicons cube. |
| `public/apple-touch-icon.png` | Icône Apple 180 × 180. |
| `public/assets/img/brand/logo-horizontal-clair.webp` / `.png` | Logo horizontal pour fond clair. |
| `public/assets/img/brand/logo-horizontal-sombre.webp` / `.png` | Logo horizontal pour fond sombre. |
| `public/assets/img/brand/logo-vertical.webp` / `.png` | Logo vertical avec devise. |
| `public/assets/img/illustrations/*.webp` / `.png` | 19 illustrations intégrées (liste en 5.1). |
| `public/assets/img/illustrations/inscription.svg`, `reinitialisation-mot-de-passe.svg`, `fiche-produit.svg` | 3 illustrations SVG des écrans d'inscription, réinitialisation et fiche produit. |
