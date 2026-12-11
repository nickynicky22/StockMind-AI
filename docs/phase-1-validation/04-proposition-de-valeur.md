# 4. Proposition de valeur et objectifs

## 4.1 Proposition de valeur

> **Pour les PME de négoce, distribution et e-commerce qui perdent de l'argent
> à cause d'un stock peu fiable, StockMind AI réunit le stock, l'entrepôt, les
> achats, les ventes et l'analyse dans une plateforme auto-hébergeable, sans
> licence par utilisateur. Elle rend chaque mouvement traçable et chaque
> recommandation explicable, et elle reste opérationnelle même sans IA.**

## 4.2 Promesses par partie prenante

| Partie prenante | Promesse | Preuve dans le produit |
| --- | --- | --- |
| Dirigeant | Voir les risques et décider vite, avec des rapports PDF | 4 tableaux de bord par rôle, `/risks`, rapports PDF |
| Responsable stock | Un stock fiable et des écarts tracés | `StockService` unique, mouvements avec motif, inventaires |
| Magasinier | Savoir quoi faire, sans casser le stock | Tâches WMS, FEFO, refus de stock négatif |
| Acheteur | Acheter au bon moment, au bon fournisseur | Demandes, commandes, réceptions, score fournisseur |
| Commercial | Promettre seulement ce qui est disponible | Disponibilité prélevable, réservation réelle |
| Analyste | Décider sur des données, pas sur un tableur | KPI, ABC/XYZ, prévisions, simulations |
| Administrateur | Maîtriser les accès et prouver les actions | 129 permissions, audit horodaté, indicateurs de sécurité |

## 4.3 Les quatre piliers

1. **Fiabilité.** Le stock ne peut pas devenir négatif. Toute écriture est
   motivée, datée, attribuée et reliée à un document.
2. **Traçabilité.** Produit, lot, série, emplacement source et destination,
   utilisateur, document et motif sont liés pour chaque mouvement.
3. **Décision assistée.** L'IA propose, justifie et estime son impact. Un humain
   valide toute action à fort impact.
4. **Sobriété.** Hébergement LAMP standard, pas de licence par siège, pas de
   dépendance obligatoire à un fournisseur d'IA.

## 4.4 Objectifs

### Objectifs produit (déjà atteints)

- Couvrir le cycle complet du stock et de la chaîne logistique.
- Servir 7 rôles avec un contrôle d'accès vérifié par le routeur.
- Fournir 63 écrans utilisables et 234 routes API documentées.
- Fonctionner sans clé Gemini.

### Objectifs business (à mesurer)

| Objectif | Indicateur | Cible 12 mois |
| --- | --- | --- |
| Premiers clients | Nombre de sites en production | 3 à 5 |
| Revenu récurrent | Abonnements ou maintenance | 30 000 à 60 000 € |
| Satisfaction | Recommandation (NPS) | ≥ 40 |
| Rétention | Renouvellement annuel | ≥ 90 % |
| Support | Tickets par site et par mois | ≤ 10 |
| Preuve d'usage | Utilisateurs actifs par site | ≥ 60 % des comptes |

### Objectifs d'usage (chez le client)

- 98 % de conformité du stock ;
- 100 % des mouvements avec motif et document ;
- 50 % de temps d'inventaire en moins ;
- 20 % de ruptures en moins sur les références A et B.

## 4.5 Ce que le produit ne promet pas

- Ce n'est pas un logiciel de comptabilité.
- Ce n'est pas un ERP de production industrielle (pas de nomenclature, pas de
  planning d'atelier).
- Ce n'est pas un TMS (pas de tournées ni de frais de transport).
- Ce n'est pas un outil de caisse ni de paiement en ligne.
- Ce n'est pas une IA autonome : aucune décision à fort impact sans validation.

Écrire ces limites évite les déceptions et les projets hors périmètre.
