# 4. Parcours utilisateurs

## 4.1 Convention

Chaque parcours indique : acteurs, écrans, appels API, erreurs attendues et
critère de réussite. Les parcours sont couverts par `cli/e2e.php` sauf mention
contraire.

## P1 — Connexion et premier accès

**Acteurs :** tous.

1. Le visiteur ouvre `/login`.
2. Il saisit identifiant et mot de passe. `POST /api/auth/login`.
3. Si le mot de passe est provisoire, l'accès est bloqué en 409
   `PASSWORD_CHANGE_REQUIRED`.
4. Il ouvre `/settings/password` et choisit un mot de passe conforme.
5. Il accède à `/dashboard`.

**Erreurs :** 401 identifiants invalides ; 401 compte verrouillé ; 422 mot de
passe trop faible ou contenant l'identifiant ; 409 avant changement.
**Réussite :** session active, menu filtré selon le rôle.

## P2 — Réception d'une commande fournisseur

**Acteurs :** acheteur, magasinier.

1. L'acheteur consulte `/purchases` et ouvre la commande attendue.
2. Le magasinier ouvre la réception et saisit les quantités reçues.
3. Il déclare un écart de quantité ou un rejet qualité.
4. Il choisit l'emplacement de rangement et le lot.
5. `POST /api/purchasing/orders/{id}/receive`.
6. Le stock augmente. Un mouvement est écrit avec document et motif.
7. Une anomalie ou une alerte peut être créée en cas d'écart.

**Erreurs :** 422 quantité invalide ; 409 commande déjà reçue ; 403 sans
permission `purchases.receive`.
**Réussite :** stock disponible à jour, traçabilité complète, écart visible.

## P3 — Commande client et livraison

**Acteurs :** commercial, magasinier.

1. Le commercial vérifie la disponibilité : `GET /api/stock/availability/{id}`.
2. Il crée la commande : `POST /api/sales/orders`.
3. Le serveur réserve le stock réel. L'appel est idempotent.
4. Une tâche de prélèvement est générée.
5. Le chef d'équipe assigne la tâche (403 pour le magasinier seul).
6. Le magasinier démarre la tâche et valide chaque ligne.
7. Il clôture la tâche, puis expédie : `POST /api/sales/orders/{id}/ship`.
8. Une livraison est créée. Le commercial confirme :
   `POST /api/sales/deliveries/{id}/confirm`.

**Erreurs :** 409 stock insuffisant ; 403 hors périmètre ; 422 ligne
incomplète.
**Réussite :** commande livrée, stock décrémenté, mouvements tracés.

## P4 — Ajustement de stock

**Acteurs :** responsable stock.

1. Il ouvre `/stock` et sélectionne un produit.
2. Il choisit « Ajuster » et saisit la nouvelle quantité.
3. Il saisit un motif obligatoire.
4. `POST /api/stock/adjust`.
5. Le mouvement est écrit avec quantité avant/après, utilisateur et motif.

**Erreurs :** 422 motif absent ; 409 quantité négative ; 403 sans
`stock.adjust`.
**Réussite :** stock corrigé, mouvement consultable dans `/movements`.

## P5 — Inventaire tournant

**Acteurs :** responsable stock, magasinier.

1. Le responsable ouvre `/inventories` et crée une campagne.
2. `POST /api/inventories` fige le stock théorique.
3. Le magasinier saisit les comptages : `POST /api/inventories/{id}/count`.
4. Le responsable consulte les écarts.
5. Il valide : `POST /api/inventories/{id}/validate`.
6. Les mouvements de régularisation sont écrits.

**Erreurs :** 409 campagne close ; 422 quantité invalide ; 403 sans
`inventory.validate`.
**Réussite :** écarts régularisés et traçables.

## P6 — Analyse des risques et décision

**Acteurs :** direction, analyste, responsable stock.

1. La direction ouvre `/risks` ou `/dashboard/analytics`.
2. Elle consulte les références à risque, avec les facteurs explicatifs.
3. Elle ouvre `/ai/recommendations` et lit la justification, la confiance et
   l'impact.
4. Elle ouvre `/ai/decisions` et approuve ou rejette.
5. La décision est auditée et un événement est émis.

**Erreurs :** 403 hors permission ; 409 décision déjà traitée.
**Réussite :** décision historisée, responsable identifié.

## P7 — Investigation d'anomalie

**Acteurs :** analyste, responsable stock.

1. `/anomalies` liste les détections.
2. « Consulter » ouvre `/anomalies/{id}` : mesures, produit, disponibilité,
   mouvements, journal.
3. L'analyste fait passer l'anomalie de `NEW` à `CONFIRMED`, puis
   `INVESTIGATING`, puis `RESOLVED` ou `FALSE_POSITIVE`.
4. Chaque transition exige un commentaire de 5 caractères minimum.
5. `POST /api/ai/anomalies/{id}/status`.

**Erreurs :** 422 commentaire manquant ; 422 saut d'étape ; 409 anomalie close ;
403 sans `ai.anomaly_investigate`.
**Réussite :** historique d'au moins 3 entrées, statut final cohérent.

## P8 — Simulation et comparaison

**Acteurs :** analyste, direction.

1. `/ai/simulations` propose six types de scénario.
2. L'utilisateur choisit le type, l'ampleur et le périmètre.
3. Il lance : `POST /api/ai/simulate`.
4. Il lit les indicateurs avant/après, l'écart, les produits exposés et le
   conseil du moteur.
5. Il enregistre le scénario.
6. Il sélectionne 2 à 4 scénarios et ouvre `/ai/simulations/compare?ids=…`.

**Erreurs :** 422 sélection hors bornes ; 404 moins de deux scénarios complets ;
403 sans `ai.simulation_run`.
**Réussite :** comparaison côte à côte, écart calculé.

## P9 — Gestion des accès

**Acteurs :** administrateur.

1. `/users` : création d'un compte avec rôle.
2. Le compte reçoit un mot de passe provisoire.
3. `/roles` : l'administrateur coche les permissions d'un rôle.
4. `PUT /api/admin/roles/{id}/permissions`.
5. Le journal d'audit enregistre le changement.

**Erreurs :** 409 rôle ADMIN ; 422 permission inconnue ; 403 non administrateur.
**Réussite :** droits appliqués au prochain chargement, audit à jour.

## P10 — Consultation mobile (magasinier)

**Acteurs :** magasinier.

1. Il ouvre l'application sur un écran de 390 px.
2. La barre latérale devient un panneau.
3. Il ouvre `/tasks`, consulte une tâche, valide une ligne.
4. Les tableaux défilent dans leur conteneur, jamais la page.

**Réussite :** aucune page ne déborde horizontalement. Vérifié par les tests
d'interface documentés dans `docs/INTERFACE.md`.
