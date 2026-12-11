# 2. User Stories

## 2.1 Convention

- **ID :** US-<épic>-<numéro>.
- **Format :** En tant que <rôle>, je veux <action>, afin de <bénéfice>.
- **Critères d'acceptation :** comportements vérifiables.
- **État :** Livré / Partiel / À venir.
- Les routes citées existent dans `app/routes.php`.

## Épic A — Authentification et accès

### US-A-01 — Se connecter
**En tant que** utilisateur, **je veux** me connecter avec identifiant et mot de
passe, **afin de** accéder à mon périmètre.
**Critères :** session HttpOnly + SameSite=Lax ; refus 401 sans information sur
le compte ; verrouillage temporaire après échecs répétés ; audit de connexion.
**État :** Livré. `POST /api/auth/login`.

### US-A-02 — Changer un mot de passe provisoire
**En tant que** nouvel utilisateur, **je veux** changer mon mot de passe
provisoire, **afin de** pouvoir travailler.
**Critères :** tout accès renvoie 409 `PASSWORD_CHANGE_REQUIRED` avant le
changement ; politique de complexité ; refus si le mot de passe contient
l'identifiant.
**État :** Livré. `/settings/password`.

### US-A-03 — Se déconnecter et révoquer une session
**En tant qu'** utilisateur, **je veux** fermer ma session, **afin de** protéger
mon compte.
**Critères :** session invalidée côté serveur ; cookie supprimé.
**État :** Livré. `POST /api/auth/logout`, `/api/auth/sessions`.

### US-A-04 — Voir ses permissions
**En tant qu'** utilisateur, **je veux** connaître mes droits, **afin de**
comprendre mon menu.
**Critères :** `/api/auth/me` renvoie rôles et permissions ; le menu est filtré.
**État :** Livré.

## Épic B — Référentiels

### US-B-01 — Consulter et rechercher les produits
**En tant que** responsable stock, **je veux** lister, filtrer et rechercher les
produits, **afin de** trouver une référence.
**Critères :** recherche libre, filtres, pagination ; export CSV.
**État :** Livré. `/products`, `GET /api/catalog/products`.

### US-B-02 — Créer ou modifier un produit
**En tant qu'** acheteur, **je veux** créer ou modifier un produit, **afin de**
tenir le catalogue à jour.
**Critères :** validation 422 champ par champ ; permission `products.create` ou
`products.update` ; audit.
**État :** Livré. `/products/form`, `POST/PUT /api/catalog/products`.

### US-B-03 — Gérer les variantes et codes-barres
**En tant que** responsable stock, **je veux** gérer les déclinaisons et leurs
codes-barres, **afin de** préparer les commandes.
**État :** Livré. `/product-variants`.

### US-B-04 — Gérer les tiers
**En tant qu'** acheteur ou commercial, **je veux** gérer fournisseurs, clients,
contacts et contrats, **afin de** disposer d'un référentiel unique.
**État :** Livré. `/suppliers`, `/customers`, `/contacts`, `/supplier-contracts`.

### US-B-05 — Gérer le réseau d'entrepôts
**En tant que** responsable stock, **je veux** gérer sites, entrepôts, zones,
racks et emplacements, **afin de** localiser chaque article.
**État :** Livré. `/sites`, `/warehouses`, `/zones`, `/racks`, `/locations`.

### US-B-06 — Consulter les lots et numéros de série
**En tant que** magasinier, **je veux** retrouver un lot ou une série, **afin
de** tracer un produit.
**Critères :** lot, péremption, produit, emplacement, statut.
**État :** Livré. `/lots`, `/serial-numbers`.

## Épic C — Stock

### US-C-01 — Voir le stock consolidé
**En tant que** responsable stock, **je veux** voir le stock par produit et
entrepôt, **afin de** savoir ce qui est réellement disponible.
**Critères :** physique, réservé, disponible, prélevable, bloqué.
**État :** Livré. `/stock`, `GET /api/stock/items`.

### US-C-02 — Vérifier la disponibilité d'un produit
**En tant que** commercial, **je veux** voir la disponibilité détaillée, **afin
de** promettre une quantité fiable.
**Critères :** par entrepôt et emplacement ; exclut quarantaine et transit.
**État :** Livré. `GET /api/stock/availability/{productId}`.

### US-C-03 — Ajuster le stock avec un motif
**En tant que** responsable stock, **je veux** ajuster une quantité avec un
motif, **afin de** corriger un écart de façon traçable.
**Critères :** motif obligatoire (422 sinon) ; quantité avant/après ; audit.
**État :** Livré. `POST /api/stock/adjust`.

### US-C-04 — Transférer du stock
**En tant que** responsable stock, **je veux** transférer une quantité entre
emplacements, **afin de** rééquilibrer le stock.
**État :** Livré. `POST /api/stock/transfer`.

### US-C-05 — Bloquer du stock pour contrôle qualité
**En tant que** responsable stock, **je veux** bloquer et débloquer une
quantité, **afin de** l'empêcher d'être vendue.
**État :** Livré. `POST /api/stock/block`, `/unblock`.

### US-C-06 — Tracer un mouvement
**En tant qu'** analyste, **je veux** consulter l'historique d'un mouvement,
**afin de** comprendre une variation.
**Critères :** produit, quantité, source, destination, date, utilisateur,
document, motif.
**État :** Livré. `/movements`.

## Épic D — Entrepôt

### US-D-01 — Réceptionner une commande fournisseur
**En tant que** magasinier, **je veux** réceptionner une commande, **afin de**
mettre la marchandise en stock.
**Critères :** quantités reçues, écart, rejet, contrôle qualité ; stock mis à
jour avec lot et emplacement.
**État :** Livré. `POST /api/purchasing/orders/{id}/receive`.

### US-D-02 — Ranger les articles
**En tant que** magasinier, **je veux** connaître l'emplacement cible, **afin
de** ranger sans erreur.
**État :** Livré. Rangement dans la réception et `wms.putaway`.

### US-D-03 — Voir mes tâches
**En tant que** magasinier, **je veux** voir la file de tâches triée par
priorité, **afin de** savoir quoi faire.
**Critères :** type, entrepôt, priorité, échéance, avancement, lignes.
**État :** Livré. `/tasks`, `GET /api/wms/tasks`.

### US-D-04 — Assigner une tâche
**En tant que** chef d'équipe, **je veux** assigner une tâche, **afin de**
répartir le travail.
**Critères :** permission `wms.assign` ; un magasinier ne peut pas s'auto-assigner.
**État :** Livré. `POST /api/wms/tasks/{id}/assign`.

### US-D-05 — Prélever une ligne
**En tant que** magasinier, **je veux** valider une ligne prélevée, **afin de**
sortir le stock réel.
**Critères :** mouvement réel ; quantité manquante possible ; stock négatif
refusé.
**État :** Livré. `POST /api/wms/lines/{lineId}/complete`.

### US-D-06 — Expédier
**En tant que** magasinier, **je veux** clôturer la tâche et expédier, **afin
de** livrer le client.
**État :** Livré. `POST /api/sales/orders/{id}/ship`.

### US-D-07 — Réapprovisionner le picking
**En tant que** responsable stock, **je veux** voir les besoins de
réapprovisionnement, **afin d'** éviter les ruptures de picking.
**État :** Livré. `/api/wms/replenishment`.

### US-D-08 — Détecter le cross-docking
**En tant que** responsable stock, **je veux** voir les opportunités de
cross-docking, **afin de** éviter un rangement inutile.
**État :** Livré. `/api/wms/crossdock`.

## Épic E — Achats

### US-E-01 — Créer une demande d'achat
**En tant qu'** acheteur, **je veux** créer une demande, **afin de** lancer
l'approvisionnement.
**État :** Livré. `POST /api/purchasing/requests`.

### US-E-02 — Approuver une demande
**En tant que** direction, **je veux** approuver ou rejeter une demande, **afin
de** contrôler les dépenses.
**Critères :** permission `purchases.approve` ; motif de rejet ; audit.
**État :** Livré. `POST /api/purchasing/requests/{id}/decide`.

### US-E-03 — Émettre une commande fournisseur
**En tant qu'** acheteur, **je veux** transformer une demande approuvée en
commande, **afin de** commander.
**État :** Livré. `POST /api/purchasing/orders`.

### US-E-04 — Réceptionner avec écarts
**En tant que** magasinier, **je veux** déclarer un écart de quantité ou de
qualité, **afin de** ne mettre en stock que le conforme.
**État :** Livré. Réception et lignes de réception.

### US-E-05 — Évaluer un fournisseur
**En tant qu'** acheteur, **je veux** voir un score expliqué, **afin de**
comparer les fournisseurs.
**Critères :** ponctualité, qualité, service, fiabilité, risque ; historique.
**État :** Livré. `/suppliers/scorecards`, `POST /api/purchasing/suppliers/{id}/score`.

## Épic F — Ventes

### US-F-01 — Créer une commande client
**En tant que** commercial, **je veux** créer une commande, **afin de** vendre.
**Critères :** disponibilité vérifiée ; réservation réelle et idempotente ;
reliquat si stock insuffisant.
**État :** Livré. `POST /api/sales/orders`.

### US-F-02 — Réserver le stock
**En tant que** commercial, **je veux** réserver la quantité, **afin de**
garantir la vente.
**Critères :** second appel sans erreur ; libération possible.
**État :** Livré. `POST /api/sales/orders/{id}/reserve`.

### US-F-03 — Préparer et expédier
**En tant que** magasinier, **je veux** préparer puis expédier, **afin de**
livrer.
**État :** Livré. Tâche générée, prélèvement, expédition.

### US-F-04 — Confirmer la livraison
**En tant que** commercial, **je veux** confirmer la livraison, **afin de**
clôturer la commande.
**État :** Livré. `POST /api/sales/deliveries/{id}/confirm`.

### US-F-05 — Traiter un retour
**En tant que** commercial, **je veux** enregistrer un retour, **afin de**
remettre ou rebuter la marchandise.
**Critères :** réception, inspection, traitement ligne par ligne ; remise en
stock réelle.
**État :** Livré. `/returns`, `POST /api/sales/returns`.

## Épic G — Inventaire

### US-G-01 — Ouvrir une campagne
**En tant que** responsable stock, **je veux** ouvrir un inventaire, **afin
d'** compter le stock.
**Critères :** type complet, tournant, ponctuel, ABC ou à l'aveugle ; snapshot du
stock théorique.
**État :** Livré. `POST /api/inventories`.

### US-G-02 — Saisir un comptage
**En tant que** magasinier, **je veux** saisir une quantité comptée, **afin
d'** enregistrer le réel.
**État :** Livré. `POST /api/inventories/{id}/count`.

### US-G-03 — Valider et régulariser
**En tant que** responsable stock, **je veux** valider les écarts, **afin de**
corriger le stock.
**Critères :** motif, mouvements tracés, audit.
**État :** Livré. `POST /api/inventories/{id}/validate`.

## Épic H — Analytique et IA

### US-H-01 — Lire les KPI
**En tant que** direction, **je veux** voir les KPI, **afin de** piloter.
**État :** Livré. `/dashboard`, `/analytics`, `/api/analytics/kpis`.

### US-H-02 — Identifier les risques
**En tant que** direction, **je veux** voir les risques de rupture et de
surstock, **afin d'** agir.
**État :** Livré. `/risks`, `/api/analytics/risks`.

### US-H-03 — Classer en ABC/XYZ
**En tant qu'** analyste, **je veux** classer les références, **afin de**
prioriser les actions.
**État :** Livré. `POST /api/analytics/abc-xyz`.

### US-H-04 — Prévoir la demande
**En tant qu'** analyste, **je veux** générer des prévisions, **afin de**
planifier les achats.
**Critères :** horizon, intervalle, confiance, méthode, écart réel.
**État :** Livré. `/forecasts`, `POST /api/ai/forecasts/generate`.

### US-H-05 — Détecter et investiguer une anomalie
**En tant qu'** analyste, **je veux** suivre une anomalie de la détection à la
résolution, **afin de** corriger la cause.
**Critères :** transitions contrôlées ; commentaire obligatoire ; 409 sur
anomalie close ; historique.
**État :** Livré. `/anomalies/{id}`, `POST /api/ai/anomalies/{id}/status`.

### US-H-06 — Recevoir une recommandation justifiée
**En tant que** responsable stock, **je veux** une recommandation avec sa
justification et sa confiance, **afin de** décider.
**État :** Livré. `/ai/recommendations`.

### US-H-07 — Valider une décision à fort impact
**En tant que** direction, **je veux** approuver ou rejeter une décision,
**afin de** garder le contrôle.
**État :** Livré. `/ai/decisions`, `ai.decision_approve`.

### US-H-08 — Simuler un scénario
**En tant qu'** analyste, **je veux** simuler une hausse de demande ou un retard
fournisseur, **afin d'** anticiper.
**État :** Livré. `/ai/simulations`, `POST /api/ai/simulate`.

### US-H-09 — Comparer des scénarios
**En tant que** direction, **je veux** comparer 2 à 4 scénarios, **afin de**
choisir.
**Critères :** bornes 2 à 4 ; refus 422 hors bornes ; 403 sans permission.
**État :** Livré. `/ai/simulations/compare`.

### US-H-10 — Interroger le copilote
**En tant qu'** utilisateur, **je veux** poser une question en langage naturel,
**afin d'** obtenir une réponse sourcée.
**Critères :** réponse locale sans clé ; sources documentaires ; mode du moteur
affiché.
**État :** Livré. `/ai/copilot`, `POST /api/ai/copilot/ask`.

## Épic I — Administration

### US-I-01 — Gérer les utilisateurs
**En tant qu'** administrateur, **je veux** créer, modifier, désactiver un
compte, **afin de** gérer les accès.
**État :** Livré. `/users`.

### US-I-02 — Modifier les permissions d'un rôle
**En tant qu'** administrateur, **je veux** cocher les permissions d'un rôle,
**afin d'** ajuster les droits.
**Critères :** ADMIN immuable (409) ; enregistrement par rôle ; audit.
**État :** Livré. `/roles`, `PUT /api/admin/roles/{id}/permissions`.

### US-I-03 — Consulter l'audit
**En tant qu'** administrateur, **je veux** voir qui a fait quoi, **afin de**
prouver une action.
**État :** Livré. `/audit`, `/api/admin/audit`.

### US-I-04 — Vérifier la santé
**En tant qu'** administrateur, **je veux** voir l'état des composants, **afin
de** détecter une panne.
**État :** Livré. `/health`, `/api/health`.

### US-I-05 — Télécharger un rapport PDF
**En tant que** direction, **je veux** télécharger un tableau de bord en PDF,
**afin de** le partager.
**État :** Livré. `/dashboard/{stock,purchases,sales,analytics}/pdf`.

## 2.2 Couverture

| Épic | Stories | Livrées |
| --- | --- | --- |
| A — Authentification | 4 | 4 |
| B — Référentiels | 6 | 6 |
| C — Stock | 6 | 6 |
| D — Entrepôt | 8 | 8 |
| E — Achats | 5 | 5 |
| F — Ventes | 5 | 5 |
| G — Inventaire | 3 | 3 |
| H — Analytique et IA | 10 | 10 |
| I — Administration | 5 | 5 |
| **Total** | **52** | **52** |

## 2.3 Stories à venir

| ID | Story | Priorité |
| --- | --- | --- |
| US-J-01 | Connecter une boutique e-commerce pour synchroniser les commandes | Haute |
| US-J-02 | Scanner un code-barres avec le téléphone | Haute |
| US-J-03 | Choisir la langue de l'interface | Moyenne |
| US-J-04 | Gérer plusieurs sociétés dans une instance | Basse |
| US-J-05 | Envoyer et recevoir des documents EDI | Basse |
