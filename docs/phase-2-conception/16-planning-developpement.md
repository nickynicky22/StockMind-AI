# 16. Planning de développement

## 16.1 Méthode

Le projet est découpé en lots livrables. Chaque lot a un objectif, un périmètre,
des critères d'acceptation et une estimation. Les lots déjà terminés sont
marqués **LIVRÉ**.

L'unité d'estimation est le jour-homme (j/h) pour un développeur confirmé.

## 16.2 Lots terminés

| Lot | Contenu | Charge estimée | État |
| --- | --- | --- | --- |
| L0 | Cadrage, idée et validation | 8 à 12 j | Livré |
| L1 | Base de données : 63 tables, 3 vues, contraintes, index | 10 à 15 j | Livré |
| L2 | Socle : routeur, auth, RBAC, audit, événements, erreurs | 15 à 20 j | Livré |
| L3 | Référentiels : produits, tiers, réseau, lots, séries | 12 à 16 j | Livré |
| L4 | Stock : disponibilité, mouvements, réservations, blocages | 12 à 15 j | Livré |
| L5 | WMS : FEFO, tâches, prélèvement, expédition, réappro | 15 à 18 j | Livré |
| L6 | Achats : demandes, commandes, réceptions, score | 10 à 12 j | Livré |
| L7 | Ventes : commandes, réservations, livraisons, retours | 12 à 15 j | Livré |
| L8 | Inventaires : campagnes, comptages, écarts, validation | 6 à 8 j | Livré |
| L9 | Analytique : KPI, ABC/XYZ, risques, surstock | 10 à 12 j | Livré |
| L10 | IA : prévisions, anomalies, recommandations, simulations, copilote | 20 à 25 j | Livré |
| L11 | Frontend : 63 écrans, thème, graphiques, responsive | 30 à 40 j | Livré |
| L12 | Sécurité : CSRF, en-têtes, verrouillage, politique de mot de passe | 6 à 8 j | Livré |
| L13 | Tests : 7 suites, CI, archive | 15 à 20 j | Livré |
| L14 | Documentation : README, guide, API, déploiement | 6 à 8 j | Livré |
| **Total** | | **187 à 244 j** | |

L'écart avec l'estimation de `docs/phase-1-validation/08-couts-et-delais.md`
(139 à 185 j) vient de l'élargissement du périmètre : quatre tableaux de bord
par rôle, PDF, comparaison de scénarios, référentiels modifiables, thème
partagé.

## 16.3 Lots restants

| Lot | Contenu | Charge | Priorité | Dépendance |
| --- | --- | --- | --- | --- |
| L15 | Revue visuelle sur poste réel | 2 à 3 j | Haute | Poste Windows |
| L16 | Entretiens utilisateurs et analyse | 5 à 7 j | Haute | Contacts clients |
| L17 | Déploiement production : Linux, HTTPS, sauvegardes, CI | 5 à 8 j | Haute | Serveur |
| L18 | Pilote chez 2 à 3 clients | 10 à 15 j | Haute | L15, L17 |
| L19 | Corrections issues du pilote | 8 à 12 j | Haute | L18 |
| L20 | Page vitrine et plaquette | 4 à 6 j | Moyenne | Positionnement |
| L21 | 2FA pour ADMIN | 4 à 6 j | Moyenne | — |
| L22 | Rate limit par IP | 2 à 3 j | Moyenne | — |
| L23 | Connecteurs e-commerce | 10 à 15 j | Moyenne | API |
| L24 | Application mobile ou PWA avec scan | 15 à 20 j | Moyenne | API token |
| L25 | Multilingue FR/EN | 8 à 12 j | Basse | Extraction des libellés |
| L26 | Modèles Python (prévision, anomalies) | 20 à 30 j | Basse | Données réelles |
| L27 | EDI et facturation électronique | 20 à 30 j | Basse | Partenaire |
| L28 | Multi-sociétés | 15 à 20 j | Basse | Étude de schéma |
| **Total restant** | | **103 à 150 j** | | |

## 16.4 Jalons

| Jalon | Contenu | Date cible |
| --- | --- | --- |
| J1 | Phase 2 terminée, documentation prête | 11/12/2026 |
| J2 | Revue visuelle et corrections | 31/12/2026 |
| J3 | Environnement de production prêt | 15/01/2027 |
| J4 | Premier client pilote en service | 31/01/2027 |
| J5 | Bilan du pilote et décision | 28/02/2027 |
| J6 | Première version commerciale | 31/03/2027 |
| J7 | Trois clients en production | 30/06/2027 |

Les dates sont des cibles, pas des engagements. Elles dépendent de l'accès aux
clients et de la disponibilité d'un serveur.

## 16.5 Séquencement

```
Phase 1 (cadrage) ──► Phase 2 (conception) ──► Développement ──► Qualité
                                                                    │
                                                                    ▼
                                                        Revue visuelle
                                                                    │
                                                                    ▼
                                                     Déploiement production
                                                                    │
                                                                    ▼
                                                            Pilote client
                                                                    │
                                                                    ▼
                                                     Corrections et décision
                                                                    │
                                                                    ▼
                                                        Commercialisation
```

La phase 6 (modèles Python) n'est pas sur le chemin critique. Le moteur local
suffit pour un pilote.

## 16.6 Définition de « terminé »

Pour un lot :

1. le code est écrit et revu ;
2. les 7 suites passent ;
3. la documentation est mise à jour ;
4. `php cli/package.php --check` passe ;
5. le comportement est vérifié à l'écran ou par un test HTTP ;
6. aucune régression connue n'est laissée ouverte.

## 16.7 Risques et réponses

| Risque | Probabilité | Impact | Réponse |
| --- | --- | --- | --- |
| Pas de client pilote | Moyenne | Élevé | Prospecter dès maintenant, 15 cibles |
| Un seul mainteneur | Élevée | Élevé | Documenter, former un second |
| Stock de démonstration épuisé | Élevée | Faible | `install.php --reset` |
| Dérive du périmètre | Moyenne | Moyen | Une fonctionnalité = 3 clients demandeurs |
| Coût de support | Moyenne | Moyen | Facturer la maintenance |
| Faille de sécurité | Faible | Élevé | Audit externe avant commercialisation |
| Dépendance Gemini | Faible | Faible | Repli local déjà livré |
| Retard de déploiement | Moyenne | Moyen | Serveur de test dès maintenant |

## 16.8 Charge par rôle

| Rôle | Charge restante |
| --- | --- |
| Développement | 60 à 90 j |
| Tests et qualité | 15 à 20 j |
| Déploiement et exploitation | 5 à 8 j |
| Commercial et support | 15 à 25 j |
| Juridique | 3 à 5 j |

## 16.9 Prochaine action

1. Ouvrir les wireframes et la galerie de style dans un navigateur.
2. Faire la revue visuelle sur un poste Windows.
3. Choisir un serveur de production et un nom de domaine.
4. Tester une sauvegarde et une restauration.
5. Contacter 15 entreprises cibles pour les entretiens.
