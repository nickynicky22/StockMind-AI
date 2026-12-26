# StockMind AI — Interface : analyse et système de design

> **Étapes A et B** de la méthode de travail. Ce document fixe les décisions
> avant tout développement de module. Les composants décrits ici sont déjà
> écrits, testés et visibles dans la galerie de validation
> (`resources/dev/styleguide.html`).

---

## 1. Objectif de l'étape

Produire le socle visuel et comportemental d'une interface Enterprise de gestion
de stocks, ancré sur **le backend réellement existant** : 234 routes REST, 129
permissions réparties en 27 modules, 7 rôles.

Le travail a commencé par la lecture du contrat réel plutôt que par la maquette :
l'authentification (session PHP, cookie `HttpOnly` + `SameSite=Lax`), la protection
des mutations (vérification d'origine côté routeur), l'enveloppe de réponse
(`{success, data, meta}` et `{success:false, error:{code,message,details}}`) et le
catalogue de permissions. Ces éléments conditionnent directement la navigation, la
gestion des erreurs et la distinction entre données accessibles et actions
autorisées.

**Résultat attendu de cette étape** : un système de design vérifié, documenté et
reproductible, et une preuve visuelle qu'il tient — pas un écran métier de plus.

---

## 2. Décisions de conception et justifications

### 2.1 Identité

| Décision | Justification |
| --- | --- |
| Fond gris neutre, surfaces blanches | L'outil est consulté des heures durant : aucun effet de contraste inutile. Les tableaux restent la surface dominante. |
| Primaire **bleu pétrole** `#12556A` | Distinct du bleu générique des tableaux de bord SaaS, assez sombre pour porter du texte blanc (8,3:1), assez calme pour être employé en masse sur des boutons. |
| **Accent violet réservé à l'IA** | L'accent porte une *signification*, pas une décoration : tout élément violet est un contenu produit par un modèle. C'est la réponse visuelle à la règle « ne présentez jamais un contenu généré comme un fait vérifié ». |
| Barre latérale **claire** | Une barre sombre colorée est le cliché signalé dans le brief. Le blanc, séparé par une simple bordure, met l'accent sur l'item actif, qui porte trois indices (barre latérale, teinte, graisse) et jamais la couleur seule. |

### 2.2 Niveau de contraste

Toutes les valeurs de texte sont mesurées, pas estimées : **52 contrôles
automatisés** dans le navigateur, seuil AA (4,5:1). Quatre défauts ont été
corrigés à la racine, dans les jetons, et non dans les pages :

| Élément | Mesure initiale | Correctif |
| --- | --- | --- |
| Pastille « Sous seuil » | 4,37:1 | `--c-warning-600` assombri `#A0660A` → `#8A5505` |
| Provenance « Estimé » | 4,37:1 | même jeton |
| Note IA — avertissement | 4,39:1 | `--text-3` → `--text-2` sur fond violet clair |
| Indicateur clé mis en avant | 4,31:1 | libellé et métadonnée remontés en `--text-2` |

### 2.3 Quantités de stock : cinq états, un seul vocabulaire

Le backend distingue déjà `physique`, `réservé`, `disponible`, `en transit` et
`bloqué`. L'interface reprend exactement ces cinq notions, avec les mêmes couleurs
et les mêmes libellés dans **tous** les modules. C'est le correctif du défaut
identifié en phase 2 : l'API exposait 307 unités « disponibles » alors que zéro
était réservable.

### 2.4 Provenance des données

Trois marqueurs explicites : `OBSERVÉ` (mesure), `ESTIMÉ` (modèle), `GÉNÉRÉ PAR IA`
(suggestion). Une prévision, un taux d'occupation ou une recommandation portent
toujours leur provenance et, le cas échéant, leur limite de validité.

### 2.5 Aucune dépendance externe

Pas de CDN, pas de police téléchargée, pas de bibliothèque JS. Pile système, sprite
d'icônes local. L'application fonctionne hors ligne sur un poste WAMP64, le rendu
est immédiat, et la version des icônes est figée dans le dépôt.

---

## 3. Palette (codes exacts)

### Neutres
| Jeton | Valeur | Usage |
| --- | --- | --- |
| `--surface-1` | `#FFFFFF` | Cartes, tableaux, panneaux |
| `--surface-2` | `#FBFCFD` | En-têtes de tableau, menus |
| `--surface-3` | `#EDF1F3` | Zones creuses, squelettes |
| `--bg-app` | `#F5F7F8` | Arrière-plan d'application |
| `--border-1` | `#DDE3E7` | Séparateurs |
| `--border-2` | `#C4CDD3` | Bordures de champs |
| `--text-1` | `#16212A` | Texte principal (16,4:1) |
| `--text-2` | `#4C5A66` | Texte secondaire (7,1:1) |
| `--text-3` | `#667280` | Métadonnées (4,9:1) |

### Primaire (bleu pétrole)
`50 #EAF3F5` · `100 #CFE3E8` · `200 #A3C8D1` · `300 #6FA5B3` · `400 #3F7E90` ·
`500 #23677B` (anneau de focus) · `600 #12556A` (action principale) ·
`700 #0E4356` (survol) · `800 #0B3543`

### Accent (IA)
`50 #F4F1FA` · `100 #E6DEF6` · `600 #613B99` · `700 #4F3079`

### États
| État | Couleur de texte | Fond | Bordure |
| --- | --- | --- | --- |
| Succès | `#146C43` | `#EAF5EE` | `#A3D6B9` |
| Avertissement | `#8A5505` | `#FDF4E3` | `#F0CD8A` |
| Danger | `#B3231C` | `#FCEDEC` | `#F0B3AF` |
| Information | `#1A6099` | `#EBF3FA` | `#A8CBEC` |
| Neutre | `#4C5A66` | `#EDF1F3` | `#C4CDD3` |
| IA | `#613B99` | `#F4F1FA` | `#CBB9EA` |

Un thème sombre est **disponible** (jetons sémantiques redéfinis dans
`tokens.css`) et basculé par le bouton `#theme-selector` de la barre supérieure.
Le script d'application anticipée est centralisé dans
`app/views/partials/theme.php`, inclus par toutes les vues : le thème est posé
avant le chargement des feuilles de style et aucune copie inline ne subsiste.

---

## 4. Typographie

Pile système : `ui-sans-serif, system-ui, "Segoe UI", Roboto, …`. Aucun
téléchargement. Chiffres tabulaires (`tabular-nums`) pour quantités, montants et
indicateurs.

| Taille | Valeur | Usage |
| --- | --- | --- |
| Display | 32 px | Indicateur mis en avant |
| KPI | 24 px | Valeur d'indicateur |
| Titre de page | 20 px | H1 |
| Sous-titre | 17 px | H2 mobile |
| Titre de section | 15 px | H2, titre de modale |
| Texte courant | 14 px | Corps |
| Cellule / champ | 13 px | Tableaux, formulaires |
| Métadonnée | 12 px | En-têtes, légendes, badges |

Graisses utilisées : 400, 500, 600. Interlignage 1,25 (titres) et 1,55 (texte).

---

## 5. Grille, espacements et dimensions

**Espacements** — base 4 px, nom porteur de la valeur : `--sp-2` (2), `--sp-4`,
`--sp-8`, `--sp-12`, `--sp-16`, `--sp-20`, `--sp-24`, `--sp-32`, `--sp-40`,
`--sp-48`, `--sp-64`.

**Structure** — barre latérale 264 px (mode réduit 64 px), barre supérieure 56 px,
largeur de contenu maximale 1560 px. Seule la zone de contenu défile : les en-têtes
de tableau peuvent donc être collants.

**Contrôles** — hauteurs 28 / 34 / 40 px. Ligne de tableau 40 px (mode compact
32 px, piloté par `data-density`).

**Rayons** — 3 / 4 / 6 / 8 / 12 px. **Ombres** — quatre niveaux, tous utilisant une
opacité inférieure à 15 %.

**Plans de profondeur** — échelle unique `--z-sticky` (100) à `--z-tooltip` (700).

---

## 6. Structure de navigation

La navigation est **pilotée par les permissions réelles**. Chaque entrée déclare la
permission qui la rend visible ; le routeur refuse de toute façon tout accès non
autorisé. Masquer une entrée n'est pas une protection, c'est une cohérence d'usage.

| Groupe | Entrées | Permission d'accès |
| --- | --- | --- |
| Vue générale | Tableau de bord | `dashboard.view` |
| Opérations | Stock · Mouvements · Entrepôts · Calendrier · Inventaires · Tâches WMS | `stock.view`, `movements.view`, `warehouses.view`, `events.view`, `inventory.view`, `wms.view` |
| Approvisionnement | Achat · Score fournisseurs | `purchases.view` |
| Ventes | Commandes · Livraisons | `sales.view` |
| Catalogue | Produits · Fournisseurs · Clients · Catégories · Marques · Unités | `products.view`, `suppliers.view`, `customers.view`, `categories.view`, `brands.view`, `units.view` |
| Référentiels (consultation et saisie) | Variantes · Conversions d'unités · Lots · Numéros de série · Contacts · Contrats fournisseurs · Sites · Zones · Racks · Emplacements | `products.view`, `units.view`, `stock.view`, `customers.view`, `suppliers.view`, `warehouses.view`, `locations.view` — écriture : permissions `*.create` / `*.update` / `*.delete` de la famille |
| Analyse et intelligence | Analytique · Prévisions · Alertes · Copilote IA · Recommandations IA · Décisions IA · Simulations · Comparaison de scénarios · Anomalies · Documentation | `analytics.view`, `ai.forecast_view`, `alerts.view`, `ai.copilot`, `ai.recommendation_view`, `ai.decision_view`, `ai.simulation_run`, `ai.anomaly_view`, `documents.view` |
| Administration | Utilisateurs · Paramètres | `users.view`, `dashboard.view` |

La barre latérale est un partial unique (`app/views/partials/sidebar.php`) inclus
par **toutes** les pages, tableau de bord compris : la navigation est donc
identique et filtrée par permission partout, et un groupe dont aucune entrée n'est
autorisée disparaît.

Les sept rôles n'ont pas les mêmes permissions : un magasinier (23 permissions)
voit une navigation d'exploitation, une direction (31) une navigation analytique.
Le même composant sert les deux.

---

## 7. Composition du tableau de bord

Le tableau de bord répond à quatre questions, dans cet ordre :

1. **Où en sommes-nous ?** — bandeau d'indicateurs : valeur du stock, références
   sous seuil, risques de rupture, stock dormant, commandes en retard, taux de
   service. Une seule carte mise en avant ; les autres restent secondaires.
2. **Qu'est-ce qui a changé ?** — évolution de la valeur du stock et entrées/sorties
   sur la période, avec comparaison à la période précédente.
3. **Quels sont les risques ?** — liste d'alertes priorisée (ruptures imminentes,
   expirations, écarts de réception, retards fournisseurs, anomalies).
4. **Que faire ?** — recommandations IA avec leur niveau de confiance et l'action
   de validation.

Chaque indicateur porte son périmètre, sa période, sa comparaison et sa
destination. **Une variation n'est jamais colorée selon son signe** : une hausse de
la valeur du stock peut être un surstock.

Endpoints mobilisés : `/api/dashboard`, `/api/analytics/kpis`, `/trends`, `/risks`,
`/warehouses`, `/api/alerts`, `/api/ai/recommendations`, `/api/events`.

### 7.1 Tableaux de bord par rôle

Les quatre écrans `/dashboard/stock`, `/dashboard/purchases`, `/dashboard/sales` et
`/dashboard/analytics` partagent une vue unique (`app/views/dashboard/role.php`) et
une structure de données identique. L'ordre des blocs est le même partout, et il
est **volontairement l'inverse d'une page de reporting** :

1. **Ce qui est en retard ou en danger** — les cinq alertes les plus graves du
   périmètre (rupture, expiration, retard fournisseur, reliquat, anomalie),
   chacune avec sa référence, sa date et un lien direct vers l'action.
2. **Les indicateurs du périmètre** — cinq cartes au maximum, valeur courte et
   contexte en dessous (sur quoi porte le chiffre). Aucune variation n'est
   colorée selon son signe ; seules les valeurs d'alerte (rupture, retard,
   anomalie) portent la couleur d'état.
3. **Deux tableaux d'analyse** — les références exposées et l'activité du
   périmètre, avec un lien vers l'écran complet.
4. **Les raccourcis métier** — les écrans où agir.

Une carte n'apparaît que si le rôle porte la permission correspondante : le menu
et les routes s'appuient sur les permissions existantes (`stock.view`,
`purchases.view`, `sales.view`, `analytics.view`), sans vocabulaire RBAC
parallèle. Un refus renvoie 403, jamais une page vide.

### 7.2 Matrice des rôles et permissions

`/roles` (permission `roles.view`) rend une matrice complète : 129 permissions en
lignes, groupées par module (27), et un rôle par colonne. Chaque colonne est
enregistrée indépendamment (`PUT /api/admin/roles/{id}/permissions`, permission
`users.manage_roles`) ; l'en-tête et la première colonne restent collants pour
conserver le contexte en défilant. Le rôle ADMIN est affiché coché et désactivé —
l'API refuse d'ailleurs toute modification de ses permissions (409). Un compteur
par colonne indique le nombre de permissions accordées ; un filtre libre porte
sur le module, le code et la description.

### 7.3 Fiche d'anomalie et comparaison de scénarios

`/anomalies/{id}` (`ai.anomaly_view`) ouvre la fiche d'une détection :
caractéristiques et mesures, contexte du produit (SKU, entrepôt, fournisseur),
disponibilité par entrepôt, derniers mouvements, journal d'investigation et
historique d'audit. Un fil d'étapes matérialise le cycle **nouvelle → analysée →
investigation → résolue ou rejetée** ; seules les transitions autorisées depuis
l'état courant sont proposées. Le changement de statut passe par
`POST /api/ai/anomalies/{id}/status` (`ai.anomaly_investigate`), avec un
commentaire obligatoire (422 sinon), audit et événement `ANOMALY_STATUS_CHANGED`.
La liste `/anomalies` mène à chaque fiche par le bouton « Consulter ».

`/ai/simulations/compare?ids=…` (`ai.simulation_run`) compare de **2 à 4**
scénarios enregistrés sélectionnés par cases à cocher. Le tableau place les
scénarios côte à côte : indicateurs avant / après, écart, produits les plus
exposés et conseil du moteur. La sélection est bornée côté écran (2 minimum,
4 maximum) et revérifiée côté API (`GET /api/ai/simulations/compare`).

---

## 8. Composants communs

Écrits et testés : boutons (6 variantes, 3 tailles, états chargé/désactivé),
champs et groupes de champs, validation en ligne, cases/radios/interrupteurs,
pastilles d'état (8 variantes), marqueurs de provenance (3), indicateurs clés,
cartes et panneaux, tableaux (tri, sélection, actions de ligne, densité, en-tête
collant), barre de sélection active, filtres et jetons actifs, segmentation,
pagination, fil d'Ariane, onglets, listes de description, alertes, notes IA avec
confiance, notifications temporaires, états vide/erreur/chargement/restreint,
progression, menus contextuels, modales, tiroirs, avatars, activité, barres de
répartition, légende des quantités.

---

## 9. Icônes et images

- **Lucide**, en **sprite SVG local** (`public/assets/icons/sprite.svg`), 90 icônes,
  tracé 2 px, héritage `currentColor`. Généré par `cli/build-icons.php`.
- Aucun CDN, aucun appel réseau à l'exécution. Licence ISC conservée dans
  `public/assets/icons/LICENSE-lucide.txt`.
- Une icône porte un sens ; seule, elle reçoit un `aria-label`. Dans la navigation
  réduite, chaque lien conserve son nom accessible et une infobulle.
- **Aucun emoji** dans l'interface. Vérifié automatiquement : 0 détecté.
- **Aucune image décorative.** La galerie ne contient pas une seule balise `<img>` ;
  les produits recevront leur photographie lorsqu'elle existe, jamais une image de
  stock générique.

---

## 10. Animations et micro-interactions

| Durée | Usage |
| --- | --- |
| 120 ms | Survol, appui, focus, détails de ligne |
| 160 ms | Apparition de menu, de notification |
| 220 ms | Ouverture de modale, changement d'onglet |
| 320 ms | Entrée de tiroir latéral |

Courbe `cubic-bezier(0.16, 0.84, 0.44, 1)` en sortie. Interdits : animation
permanente, gradient décoratif, particule, rebouclage de graphique, faux
chargement, saut de mise en page.

`prefers-reduced-motion` est respecté : toutes les transitions tombent à 0,01 ms.
Exception assumée et documentée : l'**indicateur de chargement** garde une rotation
lente (1,4 s), car il porte l'information « le système travaille encore ».

---

## 11. Responsive et accessibilité

**Points de rupture** : 480 / 639 / 767 / 1023 / 1279 / 1535 px.

- **Desktop** : barre latérale persistante, réductible en mode icônes.
- **< 1024 px** : la barre latérale devient un panneau hors écran ouvert par un
  bouton ; la recherche globale se replie ; le fil d'Ariane occupe la place.
- **< 640 px** : les libellés longs de la barre supérieure sont masqués
  **visuellement seulement** — les noms accessibles sont conservés.
- Les tableaux défilent **dans leur conteneur**, jamais la page.

**Accessibilité vérifiée** : navigation complète au clavier, anneau de focus visible,
1 unique H1, libellés présents sur tous les champs, noms accessibles sur tous les
boutons et liens, gestion du focus dans les modales avec retour à l'élément d'origine,
information jamais portée par la seule couleur.

---

## 12. Arborescence frontend

```
public/
├── assets/
│   ├── css/
│   │   ├── tokens.css        Jetons (palette, typo, espacements, mouvement)
│   │   ├── base.css          Remise à zéro, typographie, accessibilité
│   │   ├── layout.css        Structure applicative et points de rupture
│   │   ├── components.css    Bibliothèque de composants
│   │   └── utilities.css     Utilitaires minimaux
│   ├── js/
│   │   ├── core/dom.js       Sélecteurs, délégation, piège de focus, échappement
│   │   ├── core/format.js    Nombres, montants, dates (fr-FR)
│   │   └── ui/               icons, menu, overlay (modale/tiroir), tabs, toast
│   └── icons/
│       ├── src/*.svg         90 icônes sources (Lucide, ISC)
│       ├── sprite.svg        Sprite généré
│       └── LICENSE-lucide.txt
├── dev/styleguide.html       Galerie de validation (page de développement)
└── index.php                 Contrôleur frontal de l'API
cli/build-icons.php           Génération du sprite
docs/INTERFACE.md             Ce document
```

Décision assumée : pas de fichier `responsive.css`. Les adaptations d'un composant
vivent à côté de ce composant, dans la même règle `@media`. Un fichier séparé
éloignerait chaque règle de l'élément qu'elle concerne.

---

## 13. Lancement

**Avec le serveur de développement PHP** (recommandé pour le frontend) :

```
php -S 127.0.0.1:8080 -t public cli/dev-server.php
```

Puis ouvrir `http://127.0.0.1:8080/dev/styleguide.html (avec DEV_DOCS_ENABLED=true)`.

Le script routeur est nécessaire : sans lui, le serveur intégré confie toute
requête au contrôleur frontal et renvoie 404 pour chaque feuille de style.

**Avec WAMP64** : `http://localhost/StockMind-AI/resources/dev/styleguide.html`
(Apache sert les fichiers existants via `.htaccess`).

**Régénérer les icônes** après ajout d'une source :

```
php cli/build-icons.php
```

---

## 14. Plan de validation

| Contrôle | Résultat |
| --- | --- |
| Contrastes — 52 sélecteurs mesurés dans le navigateur | **52/52 AA**, 4 correctifs appliqués |
| Éléments interactifs sans nom accessible | 0 |
| Champs sans libellé | 0 |
| Emoji détectés | 0 |
| Images sans texte alternatif | 0 |
| Menu — ouverture, flèches, Échap, retour du focus | conforme |
| Modale — ouverture, focus initial, piégeage (5 tabulations), Échap, retour du focus, verrouillage du défilement | conforme |
| Onglets — flèches, panneau, tabindex mobile | conforme |
| Notifications — création, rôle `alert`/`status`, `aria-live`, fermeture manuelle, auto-masquage, erreur permanente | conforme |
| Mouvement réduit — règles présentes et hiérarchisées | conforme |
| Responsive — absence de débordement à 390 / 1024 / 1440 px | conforme (2 correctifs) |
| Erreurs console et requêtes échouées | 0 |
| Écrans HTML — 63 pages | **63/63 ADMIN 200**, **63/63 anonyme 401**, 47 refus 403 par rôle |

**Tests manuels restant à faire sur un poste réel** : rendu des polices Windows,
comportement du sélecteur de date natif, vérification de l'annonce vocale des
notifications avec un lecteur d'écran, activation réelle de la préférence système
« réduire les animations » (non émulable dans cet environnement de test).

---

## 15. Limites connues et prochaines étapes

> **État au 24 octobre 2026.** Cette section décrivait l'étape de validation du
> système de design, avant construction des écrans. Elle est mise à jour : les
> 63 écrans existent, consomment l'API réelle et sont balayés par
> `cli/screens.php`.

1. **Écrans livrés et servis par le routeur** : tableau de bord, produits (liste et
   formulaire), fournisseurs, clients, catégories, marques, unités, stock, mouvements, tâches WMS, inventaires, entrepôts, achats,
   ventes, livraisons, analytique, **copilote IA conversationnel** (historique,
   sources documentaires, notation des réponses, mode du moteur affiché),
   recommandations et décisions IA, **prévisions de demande**, **simulation
   what-if**, **comparaison de scénarios**, **score fournisseur** (liste des
   fiches et fiche détaillée par critère), les **dix référentiels secondaires**
   (variantes, conversions d'unités, lots, numéros de série, contacts, contrats
   fournisseurs, sites, zones, racks, emplacements), **fiche d'anomalie**
   (contexte produit, historique, cycle d'investigation), documentation,
   calendrier d'événements, utilisateurs et paramètres (dont le changement de
   mot de passe). Ils sont couverts par `cli/e2e.php` et balayés par
   `cli/screens.php` (63 pages, 200 ADMIN, 401 anonyme, 403 par rôle).
   Les dix référentiels partagent une vue unique pilotée par une description de
   colonnes (`app/views/references/list.php`), servie par la même requête que
   l'API catalogue : une seule implémentation à corriger ou à faire évoluer.
   Ils sont **modifiables depuis l'écran** : un formulaire en modale construit à
   partir du descripteur de champs (`CatalogController::formFields()`, adossé à
   la liste blanche `fillable` de l'API) permet d'ajouter, de corriger et de
   supprimer un enregistrement ; les boutons n'apparaissent que si le rôle porte
   la permission, et l'API la revérifie.
2. **Écrans encore attendus** : aucun écran métier bloquant. Restent les
   rapports PDF par rôle (les exports CSV/Excel sont livrés) et la revue
   visuelle sur poste réel.
3. **L'accès aux données** (`public/assets/js/core/api.js`) existe et gère les cinq
   cas d'erreur du backend : session expirée (401), accès refusé (403), erreur métier
   (409), validation (422) et échec serveur (500), auxquels s'ajoutent le changement
   de mot de passe obligatoire (409 `PASSWORD_CHANGE_REQUIRED`) et le rejet CSRF
   (419). Il transmet le jeton CSRF en en-tête `X-CSRF-Token`.
4. **Le thème sombre** est exposé par le bouton de la barre supérieure ;
   `partials/theme.php` est inclus par toutes les vues et aucune copie inline
   du script ne subsiste.
5. **Chart.js** est intégré pour la valeur du stock (tableau de bord), le chiffre
   d'affaires (analytique) et la confrontation prévu / réel des prévisions ; les
   autres visualisations restent à produire au cas par cas, quand une question
   métier les justifie. La répartition par critère du score fournisseur utilise
   des barres CSS, suffisantes pour quatre valeurs.
