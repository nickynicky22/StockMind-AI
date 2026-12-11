# 2. Analyse des utilisateurs

## 2.1 Méthode et limite

Les profils ci-dessous sont déduits des **rôles réellement implémentés** dans
la plateforme (7 rôles, 129 permissions) et des parcours couverts par les tests
de bout en bout. **Aucun entretien utilisateur n'a encore été mené.** Les
besoins listés sont donc des hypothèses à confirmer, pas des faits observés.

## 2.2 Cartographie des utilisateurs

| Profil | Rôle dans l'entreprise | Ce qu'il fait dans l'outil | Permission clé | Fréquence |
| --- | --- | --- | --- | --- |
| Direction | Gérant, directeur des opérations | KPI, risques, décisions IA, rapports PDF | `dashboard.view`, `analytics.view` | Quotidienne |
| Responsable stock | Gestionnaire des stocks | Ajustements, transferts, inventaires, alertes | `stock.view`, `inventory.manage` | Quotidienne |
| Magasinier | Opérateur d'entrepôt | Réception, rangement, prélèvement, expédition | `wms.pick`, `wms.assign` | Continue |
| Acheteur | Achats et approvisionnement | Demandes, commandes, réceptions, score fournisseur | `purchases.manage` | Quotidienne |
| Commercial | Ventes et ADV | Commandes clients, réservations, retours | `sales.manage` | Quotidienne |
| Analyste | Contrôle de gestion, supply chain | KPI, ABC/XYZ, prévisions, simulations | `analytics.view` | Hebdomadaire |
| Administrateur | DSI ou référent interne | Comptes, rôles, paramètres, audit | `users.manage`, `roles.manage` | Occasionnelle |

## 2.3 Besoins par profil (hypothèses)

### Direction
- Voir en une page les alertes graves, la valeur du stock, le taux de service.
- Comprendre **pourquoi** une recommandation est faite, pas seulement le chiffre.
- Télécharger un rapport lisible sans passer par un analyste.

### Responsable stock
- Être alerté avant la rupture, pas après.
- Corriger un écart avec un motif traçable.
- Lancer un inventaire tournant sans bloquer l'entrepôt.

### Magasinier
- Savoir quoi faire maintenant, dans quel ordre, à quel emplacement.
- Travailler vite, avec le moins de saisie possible.
- Ne pas pouvoir casser le stock par erreur.

### Acheteur
- Savoir quoi commander, quand, et chez quel fournisseur.
- Comparer un fournisseur sur des faits (ponctualité, qualité, service).
- Recevoir avec contrôle et gérer les écarts.

### Commercial
- Promettre une quantité **réellement disponible**, pas le stock théorique.
- Suivre la commande jusqu'à la livraison et gérer les retours.

### Analyste
- Sortir les KPI sans refaire les calculs dans un tableur.
- Tester un scénario (« +20 % de demande ») avant de décider.

### Administrateur
- Créer un compte, donner le bon rôle, révoquer un accès.
- Prouver qui a fait quoi et quand.

## 2.4 Difficultés actuelles supposées

| Difficulté | Preuve interne disponible | À confirmer par entretien |
| --- | --- | --- |
| Stock système faux | Écarts d'inventaire prévus par le module | Fréquence et coût réel des écarts |
| Ruptures non anticipées | Module de risque et prévisions | Taux de rupture actuel |
| Surstock | Analyse du capital immobilisé | Montant immobilisé réel |
| Ressaisies multiples | Import produits, exports CSV | Nombre d'outils utilisés |
| Traçabilité incomplète | Lots, séries, audit | Exigence client ou réglementaire |
| Coût des WMS | Aucun (hors périmètre) | Budget actuel consacré aux outils |

## 2.5 Parcours utilisateur prioritaires

1. **Réception → mise en stock** (magasinier + acheteur) : la commande arrive,
   elle est contrôlée, les écarts sont enregistrés, le stock augmente avec lot et
   emplacement.
2. **Commande client → livraison** (commercial + magasinier) : la disponibilité
   est vérifiée, le stock est réservé, une tâche de prélèvement est créée,
   l'expédition génère les mouvements, la livraison est confirmée.
3. **Inventaire → régularisation** (responsable stock) : une campagne est
   ouverte, les comptages sont saisis, les écarts sont validés et régularisés
   avec motif.
4. **Alerte → décision** (direction + responsable stock) : une anomalie ou une
   recommandation apparaît, elle est lue, justifiée, acceptée ou rejetée avec
   commentaire.
5. **Pilotage** (direction + analyste) : lecture des KPI, export PDF, test d'un
   scénario.

## 2.6 Guide d'entretien (à exécuter)

**Cible :** 8 à 12 personnes, dont au moins 2 par profil opérationnel, dans
4 à 6 entreprises de 10 à 250 salariés.

**Durée :** 30 à 40 minutes, en visioconférence ou sur site.

**Règles :** ne pas présenter le produit avant la fin. Poser des questions sur
le passé et les faits, pas sur des intentions.

**Questions :**

1. Décrivez votre dernier inventaire : combien de temps, combien d'écarts,
   combien de personnes ?
2. Montrez-moi comment vous savez, aujourd'hui, ce que vous avez en stock.
3. Racontez la dernière fois où vous avez promis un produit indisponible.
4. Comment décidez-vous de recommander une référence ? Quelles données
   utilisez-vous ?
5. Quels outils utilisez-vous pour les achats, les ventes et le stock ?
   Combien de fois ressaisissez-vous la même information ?
6. Comment retrouvez-vous un lot ou un numéro de série précis ?
7. Combien coûte, selon vous, une journée de rupture sur votre référence la
   plus vendue ?
8. Quel budget annuel consacrez-vous aux logiciels de gestion ?
9. Qui décide d'un achat logiciel ? Qui l'installe ? Qui le maintient ?
10. Qu'est-ce qui vous ferait changer d'outil ? Qu'est-ce qui vous en empêche ?

**À la fin seulement :** montrer les écrans `/dashboard/stock`, `/tasks`,
`/forecasts`, `/ai/recommendations`. Noter les réactions, pas les compliments.

## 2.7 Critères de confirmation du besoin

Le besoin est confirmé si, sur 10 entretiens :

- au moins 6 personnes citent spontanément le stock faux ou les ruptures dans
  leurs trois principales difficultés ;
- au moins 5 personnes utilisent 3 outils ou plus pour le même flux ;
- au moins 4 personnes déclarent un budget logiciel annuel supérieur à
  3 000 € ;
- au moins 5 personnes acceptent un pilote de 4 semaines.

Sinon, le positionnement doit être revu avant toute commercialisation.
