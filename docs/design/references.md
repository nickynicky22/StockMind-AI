# Références de design — refonte StockMind AI

> Mission : quand on ouvre l'application, le stock raconte une histoire.
> On comprend la situation en parcourant l'écran, sans cliquer partout.
> Ce document note les interfaces étudiées et ce que la refonte en reprend — ou pas.

## 1. Interfaces de gestion de stock et de supply chain

| # | Référence | URL | Ce qui est repris | Pourquoi |
|---|---|---|---|---|
| 1 | **Flexport** — plateforme de fret (étude AdminLTE) | https://adminlte.io/blog/logistics-dashboard-design-examples | Un panneau d'exceptions nommées à côté de la vue d'ensemble : chaque problème a un nom, une cause et une action. | Un gérant n'a pas besoin d'un compteur « 3 alertes » : il a besoin de lire « Échelle télescopique — 0 en stock — commander 22 ». On l'applique dans les blocs *Ce qui va manquer* et dans le récit. |
| 2 | **Ocado Supply Chain Dashboard** (David Reis) | https://www.davidreis.co.uk/ocado-dashboard | Hiérarchie de lecture en F : l'urgent en haut à gauche, la sévérité visuelle portée par la carte, un centre de commande qui se lit avant de se cliquer. | L'accueil doit livrer la situation en moins de 5 secondes. La carte « Ruptures » passe devant les métriques de confort. Les cartes racontent, les tableaux restent pour le détail. |
| 3 | **U1CORE — Inventory Management Platform** (Dribbble) | https://dribbble.com/shots/27980339-Inventory-Management-Platform-Stock-Restock-Suppliers | Le graphique stock vs demande avec le vide qui se creuse avant la rupture ; le panneau « restock suggestions » qui finit en commande fournisseur. | Le récit de la page Stock reprend l'idée : un chiffre seul ne dit rien, c'est l'écart avec le seuil et la demande qui raconte la rupture à venir. Le parcours de réapprovisionnement va du constat à la commande. |
| 4 | **Matt — Supply Planning** (UX case study) | https://uxmatthew.com/case-studies/inventory-management | Position de stock = stock + en transit + besoins à venir. Des barres lisibles plutôt qu'une courbe quand les gestionnaires pensent en « fin de journée ». | Sur la synthèse, les mouvements sont montrés jour par jour en barres entrée/sortie, et chaque produit affiche stock disponible, seuil et quantité à commander. |
| 5 | **Sigma Computing — Inventory dashboards** | https://www.sigmacomputing.com/blog/inventory-management-dashboard | Un écran = une décision. Le vieillissement du stock (articles sans mouvement depuis 100 jours) est un point de vue de premier rang, pas un rapport caché. | Le bloc *Ce qui dort* isole les références sans mouvement et le surstock, avec leur valeur immobilisée en FCFA. C'est une décision (déstocker, arrêter de commander), pas une statistique. |
| 6 | **Tableau — Inventory Dashboard** (Quantize Analytics) | https://www.quantizeanalytics.co.uk/inventory-dashboard-examples | Les états de stock (rupture, sous seuil, en stock, surstock) présentés comme quatre histoires distinctes au lieu d'un camembert. | Les quatre états sont nommés en français métier : *Rupture*, *Sous seuil*, *Disponible*, *Surstock*. La couleur ne porte jamais seule le sens. |
| 7 | **Shopify / Square — Inventory** (Mobbin) | https://mobbin.com/explore/web/screens/inventory-management-dashboard | La liste produit reste sobre et dense ; la fiche produit regroupe stock, seuil et valeur au même endroit. | On garde les tableaux denses existants pour le travail courant, et on ajoute une fiche produit qui répond d'abord à « combien il m'en reste, combien ça vaut, quand je vais en manquer ». |
| 8 | **Envoy Design — UI Patterns Inventory** | https://envydesign.jp/patterns/en/parts/inventory | Le motif « liste sous point de commande » avec quantité suggérée calculée à partir du stock, du maximum et du délai ; l'historique de mouvement avec solde courant. | La quantité à commander affichée dans *Ce qui va manquer* est calculée depuis les seuils réels (`reorder_point`, `max_stock`). La fiche produit montre les derniers mouvements dans l'ordre. |

### Ce qui est volontairement écarté

- Les tableaux de bord « néon sombre » saturés de graphiques décoratifs : l'outil est consulté toute la journée, il doit rester calme et chaleureux.
- Les cartes purement chiffrées sans phrase : chaque grand chiffre de l'accueil est accompagné d'une phrase en français métier qui dit ce qu'il signifie.
- Les visualisations qui ne répondent pas à une question du gérant : chaque graphique de la synthèse sert une des quatre questions (combien vaut le stock, que risque-t-on, qu'est-ce qui dort, comment ça bouge).

## 2. Sites qui racontent une histoire au défilement (scrollytelling)

| # | Référence | URL | Ce qui est repris | Pourquoi |
|---|---|---|---|---|
| 1 | **The Deep Sea** (Neal Agarwal) | https://neal.fun/deep-sea/ | La scène reste fixe pendant que les étapes défilent, et chaque étape change l'état de la visualisation. La progression donne le rythme. | La page de synthèse épingle la visualisation à gauche (ou en haut sur mobile) et chaque étape du récit à droite met à jour les chiffres, les barres et la courbe. |
| 2 | **The Pudding — In Pursuit of Democracy** | https://pudding.cool/2025/11/democracy/ | Montrer d'abord l'ensemble, puis chaque étape n'éclaire que ce qui compte pour la phrase en cours. | Les grands chiffres s'allument à l'apparition : valeur du stock, ruptures, mouvements. Le regard ne se disperse pas sur tout le tableau à la fois. |
| 3 | **Shorthand — EPFL « The science of beautiful buildings »** | https://shorthand.com/the-craft/scrollytelling-examples | Chiffres qui comptent en montant, graphiques qui se dessinent au défilement. | Repris pour les compteurs (valeur du stock en FCFA, nombre de ruptures) et le tracé progressif de la courbe des mouvements. |
| 4 | **Every Last Drop** | https://everylastdrop.co.uk/ | Une scène tenue, des nombres qui changent à chaque idée, aucune bibliothèque lourde. | Le récit se fait en DOM + SVG + IntersectionObserver + CSS. Pas de moteur de scroll, pas de dépendance externe. Le défilement natif est conservé. |
| 5 | **Stuff — « The tale of two pandemics »** | https://interactives.stuff.co.nz/2021/09/covid-delta-lockdown-auckland/ | Un compteur qui défile sous le pouce rend un chiffre physique ; un axe temporel qui avance avec l'histoire. | La section *Mouvements* fait défiler les jours et affiche entrée/sortie jour par jour, avec le solde cumulé. |
| 6 | **R2D3 — A visual introduction to machine learning** | https://r2d3.us/visual-intro-to-machine-learning-part-1/ | Une seule idée par étape ; la visualisation se redessine quand l'étape change ; rien ne bouge sans raison. | Chaque étape de la synthèse porte une phrase courte et une seule mise à jour visuelle. Les transitions durent moins de 400 ms et sont coupées avec `prefers-reduced-motion`. |

### Règles de mouvement retenues

- Les grands chiffres s'animent **une fois** à l'apparition (compteur + fondu), jamais en boucle.
- Les bandeaux de chiffres défilent lentement et s'arrêtent au survol ou au focus.
- Les graphiques se dessinent (tracé SVG, barres qui poussent) quand leur section entre dans l'écran.
- `prefers-reduced-motion: reduce` : tout est visible immédiatement, aucun défilement automatique, aucune scène 3D animée.
- La 3D de l'accueil est une scène three.js locale, légère (une étagère et quelques cartons stylisés), coupée hors écran et remplacée par une illustration de repli sans WebGL.

## 3. Palette et typographie

- Base conservée : indigo `#4F46E5`, encre `#0F172A`, cyan `#0EA5E9`, violet `#7C3AED`.
- Le fond passe d'un gris bleuté froid à un **papier ivoire chaleureux** `#F6F3EC`, les surfaces restent blanches, les bordures deviennent sable `#E5DECF`.
- Titres d'histoire en **serif système** (Palatino / Georgia) pour la chaleur éditoriale ; texte et tableaux en pile sans système ; chiffres en `tabular-nums`.
- Le violet reste réservé à l'IA et le cyan au signal ; la couleur ne porte jamais seule un état.
