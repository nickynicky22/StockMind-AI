# 9. Plan de validation de l'idée

**Statut : protocole prêt, exécution non commencée.**
Aucun entretien utilisateur n'a été mené pour ce dossier. Les étapes ci-dessous
sont la marche à suivre, avec des critères de décision explicites.

## 9.1 Objectif

Répondre à trois questions avant d'engager des dépenses de commercialisation :

1. Le problème (stock peu fiable, outils dispersés, ruptures) est-il réel et
   coûteux pour la cible ?
2. La solution proposée est-elle comprise et jugée utile ?
3. La cible est-elle prête à payer le prix prévu ?

## 9.2 Étape 1 — Entretiens (semaines 1 à 3)

- **Qui :** 8 à 12 personnes dans 4 à 6 entreprises de 10 à 250 salariés.
- **Profils :** direction, responsable stock, magasinier, acheteur, commercial,
  analyste. Au moins 2 profils opérationnels par entreprise.
- **Comment :** 30 à 40 minutes, sur site ou en visioconférence. Prendre des
  notes factuelles. Ne pas présenter le produit avant les 10 questions.
- **Guide :** `02-analyse-utilisateurs.md`, section 2.6.

**Livrable :** tableau de synthèse par entreprise (problèmes cités, outils,
temps perdu, budget, décideur, réaction à la démonstration).

## 9.3 Étape 2 — Démonstration (semaine 3)

Montrer quatre écrans seulement, dans cet ordre :

1. `/dashboard/stock` : alertes et KPI ;
2. `/tasks` : travail du magasinier ;
3. `/forecasts` : prévision de demande ;
4. `/ai/recommendations` : recommandation justifiée et décision.

Poser ensuite trois questions :
- Que feriez-vous de plus avec cet outil ?
- Qu'est-ce qui manque pour l'utiliser demain ?
- Qui devrait valider l'achat, et sur quel budget ?

**Ne pas** promettre une fonctionnalité absente. Noter chaque demande.

## 9.4 Étape 3 — Proposition de pilote (semaine 4)

Proposer un pilote de 4 semaines à 900 € HT, déduit de la première facture, avec :

- installation sur un serveur du client ou hébergé ;
- import de 500 références maximum ;
- formation de 2 heures par profil ;
- mesure avant/après sur 4 indicateurs : conformité du stock, ruptures,
  temps d'inventaire, erreurs de réception.

**Critère de succès du pilote :** au moins 2 indicateurs améliorés de 20 % ou
plus, et un utilisateur par profil capable de faire son parcours sans aide.

## 9.5 Étape 4 — Décision (semaine 8)

| Résultat | Interprétation | Décision |
| --- | --- | --- |
| ≥ 2 pilotes signés sur 5 propositions | Besoin et prix confirmés | Commercialiser, viser 3 clients en 6 mois |
| 1 pilote signé | Signal faible | Refaire 5 entretiens, ajuster prix ou cible |
| 0 pilote, mais besoin confirmé | Problème de prix ou de confiance | Tester une offre plus petite ou un modèle hébergé |
| 0 pilote, besoin non confirmé | Idée non validée | Ne pas commercialiser ; garder en interne ou ouvrir le code |

## 9.6 Indicateurs à collecter

| Indicateur | Seuil de validation |
| --- | --- |
| Personnes citant le stock faux ou les ruptures parmi leurs 3 problèmes principaux | ≥ 6 sur 10 |
| Entreprises utilisant 3 outils ou plus pour un même flux | ≥ 5 sur 10 |
| Budget logiciel annuel > 3 000 € | ≥ 4 sur 10 |
| Acceptation du pilote à 900 € HT | ≥ 2 sur 5 |
| Compréhension de la proposition de valeur sans explication | ≥ 7 sur 10 |
| Note d'utilité (1 à 10) | moyenne ≥ 7 |

## 9.7 Ce qui existe déjà pour la démonstration

| Élément | État |
| --- | --- |
| Application fonctionnelle | Oui, 12/12 au diagnostic |
| Jeu de démonstration | Oui, 7 comptes, 66 produits |
| 63 écrans | Oui, vérifiés |
| Rapports PDF | Oui, 4 tableaux de bord |
| Guide d'installation | Oui, `docs/INSTALLATION-CLIENT.md` |
| Guide utilisateur | Oui, `docs/GUIDE.md` |
| Archive livrable | Oui, `dist/stockmind-ai.zip` |
| Page vitrine | Non |
| Plaquette commerciale | Non |
| Contrat type | Non |

## 9.8 Risques de la validation

| Risque | Probabilité | Réduction |
| --- | --- | --- |
| Les entreprises ne répondent pas | Moyenne | Passer par un réseau local, une fédération, des connaissances |
| Les personnes interrogées ne sont pas décideuses | Élevée | Demander dès le premier contact qui décide |
| Compliments sans achat | Élevée | Ne compter que les pilotes signés |
| Le prix est testé trop tôt | Moyenne | Finir les entretiens avant de parler prix |
| Le pilote révèle un manque bloquant | Moyenne | Prévoir 2 à 3 semaines de corrections après le pilote |

## 9.9 Prochaine action concrète

1. Lister 15 entreprises cibles avec nom, taille, secteur et contact.
2. Envoyer un message court demandant 30 minutes d'entretien, sans vendre.
3. Planifier 10 entretiens sur 3 semaines.
4. Tenir le tableau de synthèse et appliquer les seuils ci-dessus.

Cette action ne peut pas être réalisée par l'agent : elle demande des contacts
réels et l'accord des entreprises.
