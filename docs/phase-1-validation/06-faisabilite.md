# 6. Analyse de faisabilité

## 6.1 Faisabilité technique — démontrée

| Point | Preuve |
| --- | --- |
| Le socle démarre et se connecte | `php cli/smoke-test.php` : 12/12 le 11/12/2026 |
| Les services métier fonctionnent | `php cli/test-services.php` : 36/36 (documenté) |
| Les parcours complets passent | `php cli/e2e.php` : 141 contrôles (documenté) |
| La sécurité tient | `php cli/test-security.php` : 37 vérifications |
| La performance est correcte | `php cli/test-perf.php` : 12 vérifications, endpoints < 400 ms |
| Les 63 écrans répondent | `php cli/screens.php` : 63/63 en 200 pour ADMIN, 63/63 en 401 sans session |
| Les tests unitaires passent | PHPUnit : 87 tests, 220 assertions, OK le 11/12/2026 |
| L'archive est livrable | `dist/stockmind-ai.zip`, `php cli/package.php --check` |

**Conclusion :** rien ne bloque techniquement. Le produit est exécutable sur un
serveur LAMP standard et sur le poste de développement.

## 6.2 Faisabilité économique — favorable, sous conditions

**Coûts d'infrastructure pour un client :**

| Poste | Estimation mensuelle |
| --- | --- |
| VPS Linux (2 vCPU, 4 Go, 80 Go SSD) | 10 à 25 € |
| Nom de domaine | ~1 € |
| Certificat HTTPS | 0 € (Let's Encrypt) |
| Sauvegarde externalisée | 3 à 10 € |
| Clé Gemini (optionnelle) | 0 à 30 € selon usage |
| **Total** | **15 à 65 € par mois** |

**Coûts d'exploitation pour l'éditeur :** hébergement de démonstration,
sauvegardes, temps de support et de maintenance.

**Condition de rentabilité :** chaque site doit générer un revenu supérieur au
coût de support. Avec 10 tickets par mois à 15 minutes, le support consomme
environ 2,5 heures par site et par mois : il doit être facturé ou inclus dans un
abonnement d'au moins 150 à 250 € par mois.

## 6.3 Faisabilité opérationnelle — le point faible

| Sujet | Situation | Risque |
| --- | --- | --- |
| Maintenance | Une seule personne | **Élevé** : indisponibilité, bus factor = 1 |
| Support | Non outillé (pas de helpdesk) | Moyen |
| Documentation | Bonne (`README`, `docs/`) | Faible |
| Installation | `php cli/install.php`, script unique | Faible |
| Sauvegarde | `cli/backup.php` fourni | Faible |
| Mise à jour | Pas de mécanisme automatisé | Moyen |
| Formation | Aucun support de formation client | Moyen |
| Conformité RGPD | Audit, rôles, chiffrement HTTPS | Faible à moyen (registre et DPA à rédiger) |

**Mesures à prendre avant le premier client :**
1. écrire une procédure de mise à jour et de retour arrière ;
2. tester une restauration de sauvegarde sur une base vierge ;
3. rédiger un contrat de maintenance avec délai d'intervention ;
4. désigner une personne de secours ou un prestataire de deuxième niveau ;
5. tenir un registre des traitements RGPD.

## 6.4 Faisabilité réglementaire

- **RGPD :** données de contact, historiques d'actions, adresses IP dans
  l'audit. Base légale : intérêt légitime ou contrat. Il faut un registre, une
  politique de conservation et, si l'éditeur héberge, un accord de sous-traitance
  (DPA).
- **Facturation électronique :** non couverte. À traiter avec un partenaire
  (PDP) si le marché français l'exige.
- **Traçabilité alimentaire ou pharmaceutique :** partiellement couverte (lots,
  péremptions, séries). Une validation métier spécifique reste nécessaire avant
  de viser ces secteurs.

## 6.5 Faisabilité commerciale — non démontrée

Aucun entretien utilisateur, aucun pilote, aucune lettre d'intention. C'est le
seul vrai inconnu du dossier. Le plan de validation (`09-plan-de-validation.md`)
doit être exécuté avant d'engager des dépenses de marketing ou de recrutement.

## 6.6 Verdict

| Axe | Verdict |
| --- | --- |
| Technique | **Faisable et fait** |
| Économique | **Faisable** si le support est facturé et le nombre de sites maîtrisé |
| Opérationnel | **Fragile** : dépendance à une personne |
| Réglementaire | **Faisable** avec registre RGPD et DPA |
| Commercial | **Inconnu** : à valider sur le terrain |

**Décision recommandée :** lancer un pilote payant de 4 semaines chez 2 à 3
clients, sans nouvelle fonctionnalité majeure, avant toute commercialisation de
masse.
