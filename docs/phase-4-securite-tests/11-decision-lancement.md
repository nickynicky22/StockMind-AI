# Décision de lancement

**Date :** 14 décembre 2026
**Décision :** **NO-GO — lancement non autorisé**
**Périmètre :** mise en production générale de StockMind AI.

## Décision

Le lancement en production est **refusé en l'état**.

Le logiciel passe les tests locaux, mais deux conditions obligatoires ne sont
pas remplies : la validation de préproduction et les tests utilisateurs.

## Base de la décision

| Élément | État | Effet |
| --- | --- | --- |
| Audit de sécurité | Faiblesses élevées corrigées | Favorable |
| Tests automatisés | 104/104 | Favorable |
| E2E | 141/141 | Favorable |
| Sécurité | 39/39 | Favorable |
| Performance locale | 12/12 | Favorable, mais non représentatif |
| Navigateurs | 3 moteurs, 0 violation axe | Favorable |
| Staging local | 8/8 écrans, smoke 12/12 | Favorable, sans TLS ni recette |
| Validation préproduction | Non validée | Bloquant |
| Tests utilisateurs | 0 participant | Bloquant |
| Audit externe | Non réalisé | Risque non couvert |
| TLS, proxy, e-mails réels | Non testés | Bloquant |

## Motifs du refus

1. Aucun staging réel n'a été déployé ni validé ; seul un staging local
   sans TLS existe.
2. Aucun utilisateur réel n'a testé les parcours.
3. Le comportement HTTPS, proxy, cookies et e-mails n'est pas vérifié.
4. La sauvegarde et la restauration ne sont pas testées sur une base réelle.
5. Le test de charge et la supervision ne sont pas réalisés.
6. L'audit de sécurité est interne, sans test d'intrusion externe.

## Ce qui est prêt

- Corrections de sécurité et tests de non-régression.
- Archive livrable conforme.
- Documentation de recette et scénarios pilotes.
- Plan de retour arrière.
- Journal d'audit et contrôle des permissions.

## Conditions pour passer à GO

- [ ] Staging disponible avec HTTPS valide.
- [ ] Préproduction validée et signée (`10-validation-preproduction.md`).
- [ ] 8 participants minimum au test utilisateur.
- [ ] Aucun bug bloquant ou majeur ouvert.
- [ ] Sauvegarde restaurée avec succès.
- [ ] E-mails réels reçus et liens testés.
- [ ] Test de charge conforme.
- [ ] Audit externe réalisé, ou risque accepté par écrit.
- [ ] Plan de retour arrière testé.
- [ ] Responsable technique, sécurité et produit donnent leur accord.

## Risque en cas de lancement forcé

Le risque est **élevé** : perte de confiance, fuite de données, sessions non
révoquées, e-mails non délivrés ou indisponibilité sous charge. Un lancement
forcé contourne les critères de la phase 4 et n'est pas recommandé.

## Prochaine étape

Déployer le staging, exécuter `04-mise-en-situation.md`, puis réunir les
signatures. La décision sera réévaluée après ces preuves.

## Approbation

| Rôle | Nom | Date | Décision |
| --- | --- | --- | --- |
| Responsable technique | — | — | NO-GO |
| Responsable sécurité | — | — | NO-GO |
| Responsable produit | — | — | NO-GO |
