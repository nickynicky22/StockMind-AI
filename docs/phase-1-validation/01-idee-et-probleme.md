# 1. Présentation de l'idée

## 1.1 Le problème

Une PME qui vend, stocke ou distribue des produits physiques perd de l'argent
pour cinq raisons principales :

1. **Le stock affiché n'est pas le stock réel.** Les quantités divergent entre
   le logiciel, le terrain et les emplacements. Les écarts ne sont découverts
   qu'à l'inventaire.
2. **Les ruptures et le surstock coexistent.** Certaines références manquent
   alors que d'autres immobilisent du capital pendant des mois, faute de
   prévision utilisable.
3. **Les outils sont dispersés.** Tableur pour le stock, logiciel de facturation
   pour les ventes, messagerie pour les achats. Chaque ressaisie crée une erreur.
4. **La traçabilité est incomplète.** Lot, péremption, numéro de série,
   emplacement et document d'origine ne sont pas reliés. Un rappel produit ou un
   contrôle qualité devient une enquête manuelle.
5. **Les outils du marché sont soit trop chers, soit trop pauvres.** Un WMS
   spécialisé coûte cher et demande un projet lourd. Un tableur ou un logiciel
   de facturation ne gère ni FEFO, ni tâches d'entrepôt, ni inventaire tournant.

Le problème central retenu est donc :

> **Une PME de négoce, distribution ou e-commerce ne peut pas relier ses
> stocks, ses flux et ses décisions dans un outil fiable, traçable et
> abordable, sans projet d'intégration lourd.**

## 1.2 La solution proposée

**StockMind AI** est une plateforme web de gestion des stocks et de la chaîne
logistique. Elle couvre le cycle complet :

- référentiels (produits, variantes, lots, numéros de série, tiers, entrepôts,
  emplacements) ;
- stock et mouvements tracés, valorisation, réservations, blocages qualité ;
- entrepôt : réception, rangement, allocation **FEFO**, tâches, prélèvement,
  expédition, réapprovisionnement, cross-docking ;
- achats : demande, approbation, commande, réception avec contrôle qualité,
  score fournisseur ;
- ventes : commande, réservation réelle du stock, expédition, livraison,
  retours ;
- inventaires complets, tournants, ABC ou à l'aveugle ;
- analytique : KPI, ABC/XYZ, risque de rupture, surstock, capital immobilisé ;
- intelligence : prévisions de demande, anomalies, recommandations explicables,
  simulations *what-if*, copilote conversationnel, décisions validées par un
  humain ;
- administration : utilisateurs, rôles, 129 permissions, audit, santé.

## 1.3 Ce qui distingue l'offre

- **Un seul socle, sans licence par utilisateur.** PHP + MySQL, hébergement
  LAMP standard, pas de framework imposé.
- **Le stock est un invariant, pas un affichage.** Un seul service modifie les
  quantités. Chaque mouvement écrit la quantité avant/après, l'utilisateur, le
  document d'origine et le motif. Une sortie qui rendrait le stock négatif est
  refusée, pas corrigée.
- **L'IA n'est jamais obligatoire.** Sans clé Gemini, toutes les fonctions
  métier et analytiques restent actives grâce au moteur local. Aucune décision
  à fort impact n'est automatique : elle passe par une validation humaine.
- **Le coût d'exploitation reste faible.** Pas de dépendance à un éditeur, pas
  de coût par siège, sauvegarde et restauration simples.

## 1.4 Cible

| Segment | Description | Priorité |
| --- | --- | --- |
| PME de négoce et distribution | 10 à 250 salariés, 1 à 3 entrepôts, 500 à 20 000 références | **Cible principale** |
| E-commerce multi-canal | Forte rotation, besoin de réservation et de disponibilité fiable | Cible secondaire |
| Industriels légers avec lots/séries | Traçabilité et péremption critiques | Cible secondaire |
| Prestataires logistiques (3PL) | Multi-clients, exigences fortes | Hors MVP |
| Grands comptes | Déjà équipés SAP/Oracle/Generix | Hors cible |

## 1.5 Objectifs du produit

Objectifs mesurables proposés (cibles, pas résultats constatés) :

| Objectif | Indicateur | Cible à 6 mois après mise en service |
| --- | --- | --- |
| Fiabiliser le stock | Taux de conformité stock physique / stock système | ≥ 98 % |
| Réduire les ruptures | Nombre de ruptures sur références A et B | −20 % |
| Réduire le surstock | Capital immobilisé sur références lentes | −15 % |
| Accélérer l'inventaire | Durée d'une campagne complète | −50 % |
| Tracer les flux | Mouvements avec document d'origine et motif | 100 % |
| Réduire les erreurs de saisie | Écarts de réception détectés avant mise en stock | 100 % des réceptions |

## 1.6 Contraintes connues

- **Techniques :** PHP 8.1 minimum, MySQL 8.4 (MariaDB 11.4 vérifié lors d'une
  campagne antérieure), pas d'application mobile native.
- **Réglementaires :** données personnelles (RGPD), journal d'audit, contrôle
  d'accès ; facturation électronique non couverte.
- **Ressources :** développement et maintenance assurés par une seule personne
  à ce jour. C'est le risque opérationnel principal.
- **Périmètre :** pas de comptabilité, pas de paie, pas d'EDI transporteur, pas
  de paiement en ligne.

## 1.7 Faisabilité en une phrase

La faisabilité technique est **démontrée** : la plateforme tourne, ses suites de
tests passent. La faisabilité commerciale reste **à prouver** par des entretiens
et un pilote (voir `09-plan-de-validation.md`).
