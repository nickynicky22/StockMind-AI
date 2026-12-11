# 5. Fonctionnalités, MVP et priorités

## 5.1 Méthode de priorisation

Chaque fonctionnalité est notée :

- **Valeur** : 1 (faible) à 3 (forte) pour l'utilisateur cible ;
- **Complexité** : 1 (simple) à 3 (lourde) ;
- **Statut** : livré, partiel, à venir.

Le MVP retient toute fonctionnalité de valeur 3 dont la complexité est
compatible avec un premier déploiement, plus les fondations techniques.

## 5.2 Liste des fonctionnalités

| # | Fonctionnalité | Valeur | Complexité | Statut |
| --- | --- | --- | --- | --- |
| F1 | Authentification, sessions, CSRF, anti-force brute | 3 | 2 | Livré |
| F2 | RBAC : 7 rôles, 129 permissions, matrice éditable | 3 | 2 | Livré |
| F3 | Référentiels produits, variantes, catégories, marques, unités | 3 | 2 | Livré |
| F4 | Tiers : fournisseurs, clients, contacts, contrats | 3 | 2 | Livré |
| F5 | Réseau : entrepôts, sites, zones, racks, emplacements | 3 | 2 | Livré |
| F6 | Traçabilité : lots, péremptions, numéros de série | 3 | 2 | Livré |
| F7 | Stock consolidé, valorisation, disponibilité prélevable | 3 | 2 | Livré |
| F8 | Mouvements tracés, ajustements motivés, transferts | 3 | 2 | Livré |
| F9 | Réservations et blocages qualité | 3 | 2 | Livré |
| F10 | Réception, rangement, allocation FEFO | 3 | 3 | Livré |
| F11 | Tâches d'entrepôt : file, assignation, exécution | 3 | 3 | Livré |
| F12 | Prélèvement, colisage, expédition | 3 | 3 | Livré |
| F13 | Réapprovisionnement de la zone de picking, cross-docking | 2 | 3 | Livré |
| F14 | Demandes d'achat et circuit d'approbation | 3 | 2 | Livré |
| F15 | Commandes fournisseurs et réceptions avec écarts | 3 | 2 | Livré |
| F16 | Score fournisseur explicable | 2 | 2 | Livré |
| F17 | Commandes clients, réservation réelle, reliquats | 3 | 3 | Livré |
| F18 | Livraisons et retours clients | 3 | 2 | Livré |
| F19 | Inventaires complet, tournant, ABC, à l'aveugle | 3 | 2 | Livré |
| F20 | KPI, tendances, ABC/XYZ, risque de rupture, surstock | 3 | 3 | Livré |
| F21 | Alertes métier et catalogue d'événements | 3 | 2 | Livré |
| F22 | Prévisions de demande (modèle local, Gemini optionnel) | 3 | 3 | Livré |
| F23 | Détection d'anomalies et cycle d'investigation | 2 | 3 | Livré |
| F24 | Recommandations explicables et décisions validées | 3 | 3 | Livré |
| F25 | Simulations *what-if* et comparaison de scénarios | 2 | 3 | Livré |
| F26 | Copilote conversationnel avec RAG documentaire | 2 | 3 | Livré |
| F27 | Tableaux de bord par rôle et rapports PDF | 3 | 2 | Livré |
| F28 | Audit, santé applicative, indicateurs de sécurité | 3 | 1 | Livré |
| F29 | Exports CSV/Excel | 2 | 1 | Livré |
| F30 | Import produits | 2 | 2 | Livré |
| F31 | Application mobile native | 2 | 3 | À venir |
| F32 | EDI transporteurs et facturation électronique | 2 | 3 | À venir |
| F33 | Connecteurs e-commerce (Shopify, WooCommerce) | 3 | 2 | À venir |
| F34 | Modèles d'IA propriétaires en Python | 2 | 3 | À venir (phase 6) |
| F35 | Multilingue de l'interface | 2 | 2 | À venir |
| F36 | Gestion multi-sociétés | 2 | 3 | À venir |

## 5.3 Définition du MVP

Le MVP est le plus petit ensemble qui permet à une PME de **remplacer un
tableur et un logiciel de facturation pour la partie stock**, sans perdre en
fiabilité :

1. **Socle** : F1, F2, F28.
2. **Référentiels** : F3, F4, F5, F6.
3. **Stock** : F7, F8, F9.
4. **Entrepôt** : F10, F11, F12.
5. **Achats** : F14, F15.
6. **Ventes** : F17, F18.
7. **Inventaire** : F19.
8. **Pilotage** : F20, F21, F27.

Soit **23 fonctionnalités**. F13, F16, F22 à F26 sont des différenciateurs
forts, mais ils ne bloquent pas un premier pilote. Ils sont livrés et inclus
dans l'offre, sans conditionner la mise en service.

**Hors MVP :** F31 à F36.

## 5.4 Priorisation de la suite (valeur / complexité)

| Rang | Fonctionnalité | Pourquoi maintenant |
| --- | --- | --- |
| 1 | F33 — connecteurs e-commerce | Le segment e-commerce est le plus demandeur de disponibilité fiable |
| 2 | Pilote client et support | Transforme un produit en usage réel |
| 3 | F35 — multilingue | Ouvre l'Europe sans refonte |
| 4 | F31 — mobile/scan | Le magasinier travaille debout, pas devant un écran |
| 5 | F34 — modèles Python | Améliore la prévision, mais le moteur local suffit déjà |
| 6 | F32 — EDI et facturation électronique | Obligations à venir en France, mais dépend d'un partenaire |
| 7 | F36 — multi-sociétés | Nécessaire seulement pour les groupes |

## 5.5 Règles de priorisation pour la suite

1. Une fonctionnalité qui n'est pas demandée par au moins 3 clients ne se
   développe pas.
2. Toute nouvelle fonctionnalité doit passer les 7 suites de tests.
3. Aucune fonctionnalité ne doit rendre la clé Gemini obligatoire.
4. Toute écriture de stock passe par `StockService`, sans exception.
5. Un bouton masqué ne remplace jamais un contrôle de permission côté serveur.
