# 8. Coûts et délais

**Nature des chiffres :** estimations de cadrage, établies le 11/12/2026. Elles
ne remplacent pas des devis. Les tarifs journaliers sont des hypothèses de
marché français pour un développeur indépendant confirmé.

## 8.1 Hypothèses

- Un développeur senior, 450 à 600 € HT par jour.
- Le produit existe déjà : les coûts de construction sont donc un **coût de
  reproduction**, utiles pour valoriser l'actif, pas une dépense à venir.
- Les coûts restants concernent la phase 6 (modèles Python, déploiement), la
  validation commerciale et le premier client.

## 8.2 Coût de reproduction du produit livré

| Lot | Charge estimée (jours) | Commentaire |
| --- | --- | --- |
| Cadrage et conception | 8 à 12 | Ce dossier, spécifications, modèle de données |
| Base de données (63 tables, 3 vues) | 10 à 15 | Schéma, contraintes, index, seeders |
| Socle (routeur, RBAC, audit, événements) | 15 à 20 | `app/Core` |
| Services métier (stock, WMS, achats, ventes, analytique) | 35 à 45 | Le cœur du système |
| IA (fournisseur, copilote, moteur local, PDF, exports) | 20 à 25 | Gemini optionnel, repli local |
| Frontend (63 écrans, thème, graphiques) | 30 à 40 | Vanilla JS, Chart.js |
| Tests et qualité (7 suites, CI, archive) | 15 à 20 | Automatisation |
| Documentation | 6 à 8 | `README`, `docs/`, guides |
| **Total** | **139 à 185 jours** | Soit 6 à 9 mois à temps plein |

**Valorisation à 450–600 €/jour : 62 500 à 111 000 € HT.**

## 8.3 Coûts restants avant commercialisation

| Poste | Charge | Coût estimé |
| --- | --- | --- |
| Phase 6 : modèles Python (prévision, anomalies) | 20 à 30 j | 9 000 à 18 000 € |
| Déploiement production (Linux, HTTPS, CI, sauvegardes) | 5 à 8 j | 2 250 à 4 800 € |
| Validation utilisateurs (entretiens, analyse) | 5 à 7 j | 2 250 à 4 200 € |
| Pilote chez 2 à 3 clients (installation, formation, suivi) | 10 à 15 j | 4 500 à 9 000 € |
| Juridique (CGV, licence, DPA, registre RGPD) | forfait | 1 500 à 3 500 € |
| Communication minimale (site vitrine, plaquette) | 4 à 6 j | 1 800 à 3 600 € |
| **Total restant** | **44 à 66 j** | **21 300 à 43 100 €** |

## 8.4 Coûts récurrents annuels

| Poste | Estimation annuelle |
| --- | --- |
| Hébergement démonstration et sauvegardes | 300 à 600 € |
| Nom de domaine et certificats | 20 à 50 € |
| Outils (suivi de tickets, messagerie) | 0 à 600 € |
| Maintenance et support (1 à 2 j/mois) | 5 400 à 14 400 € |
| **Total** | **5 700 à 15 650 €** |

## 8.5 Délais

### Réalisé

| Phase | Durée estimée | État |
| --- | --- | --- |
| Cadrage | 2 à 3 semaines | Livré (ce dossier) |
| Base de données | 3 à 4 semaines | Terminé |
| Backend et services | 10 à 12 semaines | Terminé |
| Frontend | 8 à 10 semaines | Terminé |
| Tests, sécurité, documentation | 4 à 5 semaines | Terminé |

### Restant

| Étape | Durée | Dépendance |
| --- | --- | --- |
| Entretiens utilisateurs | 2 à 3 semaines | Accès aux entreprises |
| Déploiement production | 1 à 2 semaines | Serveur et nom de domaine |
| Phase 6 (modèles Python) | 4 à 6 semaines | Aucune |
| Pilote client | 4 semaines | Client volontaire |
| Corrections issues du pilote | 2 à 3 semaines | Retours du pilote |
| **Total avant première vente** | **9 à 13 semaines** | |

## 8.6 Chemin critique

1. **Trouver 2 à 3 clients pilotes.** Sans cela, tout le reste est spéculatif.
2. Réaliser les entretiens et confirmer le besoin.
3. Déployer sur un serveur de production avec sauvegarde testée.
4. Corriger uniquement ce que le pilote révèle.
5. Signer le premier contrat de maintenance.

La phase 6 (modèles Python) n'est pas sur le chemin critique : le moteur local
suffit pour un pilote.

## 8.7 Seuils de décision

| Situation | Décision |
| --- | --- |
| 2 pilotes acceptés sur 5 propositions | Continuer et viser 3 clients en 6 mois |
| 1 pilote seulement | Refaire 5 entretiens, revoir le prix ou la cible |
| 0 pilote | Arrêter la commercialisation, garder le produit en interne ou en open source |
| Support > 5 h/mois/site | Augmenter le prix ou réduire le périmètre |
