# StockMind AI — Plan d'intégration des illustrations

> Document de travail pour l'arrivée progressive des images générées.
> Il recense les emplacements réels de l'application et fixe les règles de
> nommage, de rangement et d'optimisation. Les lots 1 à 5 sont reçus, rangés
> dans `storage/asset-sources/` et intégrés dans les vues (voir
> `documentation/identite_visuelle.md`, section 5.1).

---

## 1. Ce qui est en place

| Élément | État | Fichier |
| --- | --- | --- |
| Symbole propre du cube | Intégré | `public/assets/img/brand/logo-symbole.svg` |
| Icône d'application vectorielle | Intégrée | `public/assets/img/brand/app-icon.svg` |
| Icône d'application PNG | Générée depuis le SVG | `brand/app-icon-1024.png`, `-512.png`, `-192.png` |
| Favicon cube | Intégré | `public/assets/img/favicon.svg`, `brand/favicon-32.png`, `favicon-16.png`, `public/favicon.ico` |
| Icône Apple | Intégrée | `public/apple-touch-icon.png` (180 × 180, opaque) |
| Logo de l'interface | Mis à jour (icône cube) | `public/assets/img/logo.svg` |
| Noms de marque dans l'interface | Conservés | `brand/logo-carre.svg` |
| Sources reçues | Rangées hors `public/` | `storage/asset-sources/lot1/` |
| Script d'optimisation | Prêt et testé | `cli/optimize-images.php` |
| Partial d'image réutilisable | Prêt | `app/views/partials/picture.php` |
| Styles d'image | Ajoutés | `.img-picture` dans `public/assets/css/redesign.css` |

Les icônes Apple et les favicons PNG sont déclarés une seule fois dans
`app/views/partials/theme.php`, inclus par toutes les vues dans `<head>`.
Le manifeste web n'existe pas dans le projet : il n'a pas été créé.

---

## 2. Dossiers et nommage

```
storage/asset-sources/          sources reçues, non versionnées, exclues du livrable
  lot1/                         icône d'appli, logos, visuel d'accueil, symbole
  lot2/                         à remplir dès que les 6 fichiers sont disponibles
  lot3/                         à remplir dès que les 6 fichiers sont disponibles
public/assets/img/brand/        logos, icônes, favicons optimisés (PNG)
public/assets/img/illustrations/ illustrations de l'application (WebP + PNG)
documentation/                  plan, identité visuelle, galerie éventuelle
```

Règles de nommage : minuscules, tirets, sans suffixe `-source` (`slugify()` du
script). Chaque image d'application produit deux fichiers de même nom :
`<nom>.webp` (prioritaire) et `<nom>.png` (repli).

### Profils du script

| Profil | Dimensions max | Qualité WebP | Usage |
| --- | --- | --- | --- |
| `illustration` | 1200 × 900 | 82 | visuels d'en-tête, tableaux de bord, grands états |
| `empty` | 480 × 360 | 84 | états vides et confirmations dans les listes |
| `brand` | 1024 × 1024 | 90 | logos et icônes |
| `doc` | 1600 × 1200 | 82 | README, documentation, captures |

Options utiles : `--trim` (enlève les marges transparentes ou unies),
`--white` (aplatit sur blanc pour les visuels posés sur fond clair),
`--name=<nom>` (nom imposé pour un fichier unique), `--no-png` (WebP seul).

Exemple :

```bash
php cli/optimize-images.php \
  --src=storage/asset-sources/lot2/colis-loupe.png \
  --out=public/assets/img/illustrations \
  --name=etat-vide-recherche --profile=empty --trim
```

Le script nettoie le RGB caché des pixels transparents (bruit gris des sources)
avant redimensionnement : il supprime le halo gris autour des détourages.

### Partial d'image

```php
<?php
$src = '/assets/img/illustrations/etat-vide-recherche.png';
$alt = '';
$width = 480; $height = 360;
$class = 'empty__art';
include __DIR__ . '/../partials/picture.php';
?>
```

Le partial émet `<picture>` avec source WebP si le fichier `.webp` existe,
sinon `<img>` simple. Un SVG reste rendu tel quel. Les attributs `loading`,
`decoding`, `sizes`, `fetchpriority` et `aria-hidden` sont disponibles.

---

## 3. Emplacements réels à illustrer

### 3.1 Connexion et pages publiques

| Écran / route | Fichier vue | Emplacement actuel | Image proposée | Notes |
| --- | --- | --- | --- | --- |
| `/login` | `app/views/login.php` | `.login-visual__figure` (visuel d'accueil WebP/PNG) | Visuel d'accueil généré (lot 1) | Intégré |
| `/register` | `app/views/register.php` | `.auth-card__art` au-dessus du titre | `illustrations/inscription.svg` | Intégré, 112 px sur mobile |
| `/reset-password` | `app/views/reset-password.php` | `.auth-card__art` au-dessus du titre | `illustrations/reinitialisation-mot-de-passe.svg` | Intégré, 112 px sur mobile |
| 404 | `app/views/errors/404.php` | `.error-page__art` (visuel `erreur-404` WebP/PNG) | « 404 » colis + loupe (lot 3) | Intégré |
| 403 / refus | bandeaux `.error-banner` | pas de page dédiée | pas d'illustration | ne pas changer la logique des bandeaux |
| 500 | pas de vue dédiée | `Application::exceptionResponse()` | « 500 » colis + engrenage (lot 3) | à prévoir seulement si une page HTML 500 est créée |

### 3.2 Tableaux de bord, analytique et rapports

| Écran / route | Fichier vue | Emplacement | Image proposée |
| --- | --- | --- | --- |
| `/dashboard` | `app/views/dashboard/index.php` | `.page-head__art` (visuel `bandeau-graphique`) | tableau de bord / rapport (lot 2) |
| `/dashboard/stock`, `/purchases`, `/sales`, `/analytics` | `app/views/dashboard/role.php` | `.page-head` (aucune image) | une image par périmètre : flux, livraison, analyse (lots 2–3) |
| `/analytics` | `app/views/analytics/index.php` | en-tête et état vide des ventes | tableau de bord / rapport (lot 2) |
| `/reports/ai` | `app/views/ai/report.php` | en-tête du rapport | tableau de bord / rapport (lot 2) |
| `/forecasts` | `app/views/forecasts/index.php` | `empty-state` « Aucune prévision » | intelligence / pilotage (lot 2) |
| `/risks` | `app/views/risks/index.php` | `empty-state` rupture et surstock | intelligence / pilotage (lot 2) |
| `/anomalies`, `/anomalies/{id}` | `app/views/anomalies/*.php` | `empty-state` de liste et de fiche | intelligence / pilotage (lot 2) |
| `/ai/simulations`, `/compare` | `app/views/ai/simulations*.php` | `empty-state` simulations | intelligence / pilotage (lot 2) |

### 3.3 Assistant IA

| Écran / route | Fichier vue / CSS | Emplacement | Image proposée |
| --- | --- | --- | --- |
| `/ai/copilot` | `app/views/ai/copilot.php`, `page-copilot.css` | fond `.copilot-empty` (visuel `ia-pilotage`) | cube + engrenages + ampoule (lot 2) |
| `/ai/recommendations` | `app/views/ai/recommendations.php` | `empty-state` | intelligence / pilotage (lot 2) |
| `/ai/decisions` | `app/views/ai/decisions.php` | `empty-state` | intelligence / pilotage (lot 2) |

### 3.4 États vides des listes (33 vues)

Toutes les vues ci-dessous ont déjà un bloc `.empty` ou `.empty-state`.
Les listes `products`, `sales` et `movements` utilisent les visuels WebP/PNG
intégrés (`etat-vide-ajout`, `etat-vide-recherche`, `livraison-commande`,
`mouvements-cycle`).

| Vue | Route | Message / état | Image candidate |
| --- | --- | --- | --- |
| `products/list.php` | `/products` | Aucun produit trouvé (art SVG existante) | colis + loupe (lot 2) pour une recherche vide |
| `sales/index.php` | `/sales` | Aucune commande client (art SVG existante) | camion + entrepôt (lot 2) ou SVG existant |
| `operations/list.php` | `/movements` | Aucun mouvement trouvé (art SVG existante) | colis + flèches cycle (lot 3) ou SVG existant |
| `purchasing/index.php` | `/purchases` | Aucune commande fournisseur | camion + entrepôt (lot 2) |
| `purchasing/requests.php` | `/purchase-requests` | Aucune demande d'achat | camion + entrepôt (lot 2) |
| `deliveries/index.php` | `/deliveries` | Aucune livraison | camion + entrepôt (lot 2) |
| `returns/index.php` | `/returns` | Aucun retour client | colis + cycle (lot 3) |
| `sales/backorders.php` | `/backorders` | Aucun reliquat | colis + loupe (lot 2) |
| `operations/tasks.php` | `/tasks` | Aucune tâche logistique | colis + flèches cycle (lot 3) |
| `operations/wms.php` | `/wms` | états vides de réappro / cross-docking | colis + flèches cycle (lot 3) |
| `inventory/index.php` | `/stock` | Aucune ligne de stock | colis + loupe (lot 2) |
| `inventories/index.php` | `/inventories` | Aucune campagne d'inventaire | colis atelier (lot 3) |
| `alerts/index.php` | `/alerts` | Aucune alerte ouverte | colis + coche verte (lot 3) |
| `suppliers/list.php` | `/suppliers` | Aucun fournisseur trouvé | fiches + bouton plus (lot 3) |
| `suppliers/scorecards.php`, `score.php` | `/suppliers/scorecards`, `/suppliers/{id}/score` | Aucune fiche / aucun calcul | tableau de bord (lot 2) |
| `customers/list.php` | `/customers` | tableau vide | fiches + bouton plus (lot 3) |
| `categories/list.php`, `brands/list.php`, `units/list.php` | `/categories`, `/brands`, `/units` | Aucun élément enregistré | colis + loupe (lot 2) |
| `warehouses/index.php` | `/warehouses` | Aucun entrepôt enregistré | camion + entrepôt (lot 2) |
| `references/list.php` | 10 référentiels secondaires | `empty-state` générique | colis + loupe (lot 2) |
| `documents/index.php` | `/documents` | Aucun document | colis + loupe (lot 2) |
| `analytics/index.php` | `/analytics` | Aucune donnée de vente | colis + graphique (lot 2) |
| `anomalies/index.php`, `view.php` | `/anomalies` | Aucune anomalie / aucune note | intelligence / pilotage (lot 2) |
| `forecasts/index.php` | `/forecasts` | Aucune prévision | intelligence / pilotage (lot 2) |
| `risks/index.php` | `/risks` | Aucun risque | intelligence / pilotage (lot 2) |
| `ai/recommendations.php`, `decisions.php` | `/ai/*` | Aucune recommandation / décision | intelligence / pilotage (lot 2) |
| `ai/simulations*.php` | `/ai/simulations*` | Aucune simulation | intelligence / pilotage (lot 2) |
| `dashboard/role.php` | 4 tableaux de bord par rôle | tableaux vides | tableau de bord (lot 2) |
| `admin/roles.php` | `/roles` | consultation seule | pas d'illustration (message métier) |

### 3.5 Formulaires et confirmations

| Écran | Fichier | Emplacement | Image candidate |
| --- | --- | --- | --- |
| Fiche produit | `app/views/products/form.php` | en-tête `.product-header__art` | `illustrations/fiche-produit.svg` (intégré, 92 px sur mobile) |
| Import CSV produits | `app/views/products/list.php` (modale) | après import réussi | colis + coche verte (lot 3) dans un encart de confirmation |
| Réception / expédition / vente | `app/views/sales/index.php`, `purchasing/index.php` | message de succès | colis + coche verte + graphique (lot 2) ou coche simple (lot 3) |
| Paramètres | `app/views/settings.php` | en-tête | colis atelier / sécurité (lot 3), optionnel |

### 3.6 README et documentation

| Support | Fichier | Emplacement | Image candidate |
| --- | --- | --- | --- |
| README | `README.md` | bandeau d'en-tête au-dessus du titre | logo horizontal fond sombre (lot 1) ou logo clair |
| README — Aperçu | `README.md` | tableau de captures | `docs/screenshots/*.png` existants (inchangés) |
| Documentation identité | `documentation/identite_visuelle.md` | section 5 (images et illustrations) | galerie des SVG existants + nouveaux visuels |
| Documentation interface | `docs/INTERFACE.md` | section 9 (icônes et images) | mention des nouveaux assets WebP/PNG |
| Ce plan | `documentation/plan_illustrations.md` | — | référence de travail |

---

## 4. Correspondance prévue du lot 2 (fichiers à récupérer)

| Visuel décrit | Nom de fichier proposé | Destination principale |
| --- | --- | --- |
| Cube, engrenages, curseurs, ampoule | `ia-pilotage` | `/ai/copilot`, `/ai/recommendations`, `/ai/decisions`, `/dashboard/role` |
| Colis, wifi coupé, point d'exclamation | `erreur-reseau` | états d'erreur de chargement, `/health` |
| Colis ouvert, loupe, point d'interrogation | `etat-vide-recherche` | listes sans résultat, `/documents`, `/stock` |
| Colis, coche verte, graphique, badge | `confirmation-succes` | succès de vente, réception, import |
| Colis, camembert, barres, courbe, fiche | `tableau-de-bord` | `/dashboard`, `/analytics`, `/reports/ai` |
| Camion, entrepôt, feuille de route, colis | `livraison-commande` | `/deliveries`, `/purchases`, `/sales` |

## 5. Correspondance prévue du lot 3 (fichiers à récupérer)

| Visuel décrit | Nom de fichier proposé | Destination principale |
| --- | --- | --- |
| « 404 », colis ouvert, loupe | `erreur-404` | `app/views/errors/404.php` |
| « 500 », colis, engrenage | `erreur-500` | future page d'erreur technique |
| Colis atelier, étagères, outils, cadenas | `colis-atelier` | `/inventories`, `/settings`, `/roles` |
| Colis entouré de flèches en cycle | `mouvements-cycle` | `/movements`, `/tasks`, `/returns` |
| Colis avec coche verte | `confirmation-valide` | validations, succès simples |
| Fiches clients avec bouton plus | `fiches-tiers` | `/customers`, `/suppliers` |

---

## 6. État d'avancement

1. Lots 1 à 5 : sources rangées dans `storage/asset-sources/lot1/` à `lot5/`.
2. Optimisation terminée : WebP + PNG dans `public/assets/img/illustrations/`
   et logos dans `public/assets/img/brand/` (profils `illustration` et `brand`,
   détourage serré, nettoyage des pixels transparents). Trois SVG complètent la
   série (`inscription.svg`, `reinitialisation-mot-de-passe.svg`,
   `fiche-produit.svg`).
3. Intégration terminée dans les vues avec `partials/illustration.php` et
   `partials/picture.php` : connexion, barre latérale, 404, 500, tableaux de
   bord, module IA, alertes, mouvements, commandes, fiches clients et
   fournisseurs, inventaires, documents, référentiels.
4. Logos branchés : horizontal clair/sombre dans la barre latérale, la
   connexion et le README ; vertical dans `documentation/identite_visuelle.md`.
5. Documentation mise à jour : `documentation/identite_visuelle.md`,
   `README.md`, ce plan. `package.php` autorise `docs/IA.md` et
   `docs/screenshots`.

Terminé : les pages d'inscription (`inscription.svg`) et de réinitialisation du
mot de passe (`reinitialisation-mot-de-passe.svg`) ainsi que l'en-tête de la
fiche produit (`fiche-produit.svg`) sont illustrés. Les neuf anciens SVG
historiques ont été supprimés.
