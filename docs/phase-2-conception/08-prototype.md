# 8. Prototype

## 8.1 Principe

Le prototype n'est pas une maquette cliquable séparée : **l'application livrée
est le prototype fonctionnel**. Elle utilise la vraie base, les vrais services
et les vraies permissions. Un prototype statique serait moins fidèle et
pourrirait.

Le prototype sert à trois choses :

1. vérifier la navigation et les interactions avant une démonstration ;
2. former un utilisateur sur un parcours complet ;
3. valider le besoin avec un client sans écrire de code.

## 8.2 Lancer le prototype

```bash
# 1. Base et jeu de démonstration
php cli/install.php

# 2. Diagnostic
php cli/smoke-test.php

# 3. Serveur local
php -S 127.0.0.1:8080 -t public cli/dev-server.php
```

Ouvrir `http://127.0.0.1:8080`.

Comptes de démonstration : voir `README.md`. Le mot de passe provisoire est
affiché par `cli/install.php`.

Galerie de composants : `http://127.0.0.1:8080/dev/styleguide.html`.

## 8.3 Scénario 1 — Parcours achats (10 minutes)

| Étape | Écran | Action |
| --- | --- | --- |
| 1 | `/purchases` | Ouvrir une demande d'achat |
| 2 | `/purchases` | Approuver avec le compte `direction` |
| 3 | `/purchases` | Émettre la commande fournisseur |
| 4 | `/purchases` | Réceptionner avec le compte `magasinier` |
| 5 | `/stock` | Vérifier la hausse de stock |
| 6 | `/movements` | Vérifier le mouvement et son document |

## 8.4 Scénario 2 — Parcours ventes (10 minutes)

| Étape | Écran | Action |
| --- | --- | --- |
| 1 | `/stock` | Vérifier la disponibilité prélevable |
| 2 | `/sales` | Créer une commande client |
| 3 | `/tasks` | Voir la tâche générée |
| 4 | `/tasks` | Assigner, démarrer, prélever, clôturer |
| 5 | `/deliveries` | Confirmer la livraison |
| 6 | `/movements` | Vérifier la sortie de stock |

## 8.5 Scénario 3 — Décision assistée (8 minutes)

| Étape | Écran | Action |
| --- | --- | --- |
| 1 | `/dashboard/stock` | Lire les alertes et les KPI |
| 2 | `/risks` | Ouvrir une référence à risque |
| 3 | `/ai/recommendations` | Lire la justification et la confiance |
| 4 | `/ai/decisions` | Approuver ou rejeter |
| 5 | `/audit` | Vérifier la trace de la décision |

## 8.6 Scénario 4 — Anomalie (5 minutes)

| Étape | Écran | Action |
| --- | --- | --- |
| 1 | `/anomalies` | Choisir une anomalie |
| 2 | `/anomalies/{id}` | Lire le contexte et l'historique |
| 3 | Fiche | Passer de `NEW` à `CONFIRMED` avec commentaire |
| 4 | Fiche | Poursuivre jusqu'à `RESOLVED` |
| 5 | Fiche | Vérifier l'historique et l'audit |

## 8.7 Ce que le prototype prouve

- La navigation réelle, filtrée par permission.
- Les erreurs réelles : 401, 403, 409, 422.
- Le stock réellement modifié, avec traçabilité.
- Le rendu responsive et le thème clair/sombre.

## 8.8 Ce que le prototype ne prouve pas

- La charge de production (au-delà des tests de performance légers).
- Le comportement sur un poste client réel.
- L'adéquation au besoin métier d'une entreprise donnée.
- La disposition à payer.

## 8.9 Remise à zéro

Le parcours ventes consomme du stock de démonstration. Après plusieurs
exécutions, une référence peut tomber sous la quantité demandée.

```bash
php cli/install.php --reset
```

## 8.10 Maquettes statiques

Les 127 écrans maquettés dans
`stitch_stockmind_ai_design_system/stitch_stockmind_ai_design_system/` sont des
fichiers HTML autonomes. Ils servent de référence visuelle, pas de prototype :
ils n'appellent aucune API.

Les wireframes de `wireframes/` servent de référence de structure.
