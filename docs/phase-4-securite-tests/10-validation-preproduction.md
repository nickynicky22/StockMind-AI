# Validation de préproduction

**Date :** 14 décembre 2026
**Environnement :** staging local `http://127.0.0.1:8081`, sans TLS.
**Décision :** **NON VALIDÉE**

## Objet

Ce document est le procès-verbal de validation de préproduction. Il liste ce
qui a été vérifié localement et ce qui reste impossible à valider sans
infrastructure réelle.

## Contrôles locaux

| Contrôle | Résultat | Preuve |
| --- | --- | --- |
| Migrations à jour | 3 appliquées, 0 en attente | `php cli/migrate.php --status` |
| Base installée | 66 tables, 3 vues | `php cli/smoke-test.php` |
| Tests automatisés | 104/104 | `phpunit` |
| E2E | 141/141 | `php cli/e2e.php` |
| Sécurité | 39/39 | `php cli/test-security.php` |
| Écrans | 63/63, 47 refus 403 | `php cli/screens.php` |
| Performance locale | 12/12 | `php cli/test-perf.php` |
| Archive | conforme | `php cli/package.php --check` |
| Dépendances | 0 vulnérabilité | `composer audit`, `npm audit` |
| Staging local isolé | installé, 66 tables | `stockmind_ai_staging` |
| Smoke staging | 12/12 | `php cli/smoke-test.php` |
| Navigateurs | 3 moteurs, 8/8 écrans | Playwright |
| Accessibilité axe | 0 violation | WCAG A/AA, 2 thèmes |
| Responsive 390 × 844 | 0 débordement | Playwright |

## Contrôles de préproduction non réalisés

| Contrôle | État | Raison |
| --- | --- | --- |
| Domaine et certificat TLS | Non vérifié | Staging local sans TLS |
| Redirection HTTP vers HTTPS | Non vérifié | Aucun staging |
| Cookie `Secure` réel | Non vérifié | Pas de TLS |
| Proxy et `TRUSTED_PROXIES` | Non vérifié | Pas de reverse proxy |
| HSTS derrière proxy | Non vérifié | Pas de proxy |
| Envoi réel d'e-mails | Non vérifié | Pas de fournisseur |
| Sauvegarde et restauration | Non vérifié | Pas de base de staging |
| Test de charge | Non vérifié | Pas d'outil ni de staging |
| Surveillance et alertes | Non vérifié | Pas de supervision |
| Test utilisateur | Non réalisé | Pas de participants |
| Audit externe | Non réalisé | Pas de prestataire |

## Critères d'acceptation

- [ ] Aucune vulnérabilité critique ou élevée ouverte.
- [ ] Tous les parcours pilotes réussis sur le staging.
- [ ] Aucun 500 sur les parcours critiques.
- [ ] Sauvegarde restaurée avec succès.
- [ ] E-mails reçus et liens valides.
- [ ] Sessions révoquées réellement fermées.
- [ ] Fichiers joints inaccessibles sans permission.
- [ ] Test de charge conforme.
- [ ] Test utilisateur terminé.
- [ ] Journal d'audit complet.

Aucune case n'est cochée : le staging local ne permet pas de vérifier TLS,
les e-mails réels, la restauration ni la charge.

## Décision

**La préproduction n'est pas validée.** Le logiciel peut rester en recette
locale, mais il ne doit pas être promu en préproduction ni en production en
l'état.

## Conditions pour valider

1. Fournir un staging avec HTTPS et base dédiée.
2. Déployer l'archive et appliquer les migrations.
3. Tester les parcours `04-mise-en-situation.md`.
4. Tester les e-mails et la restauration.
5. Exécuter le test de charge.
6. Corriger les anomalies bloquantes.
7. Signer ce document avec la date et le responsable.

## Signatures

| Rôle | Nom | Date | Décision |
| --- | --- | --- | --- |
| Responsable technique | — | — | En attente |
| Responsable sécurité | — | — | En attente |
| Responsable produit | — | — | En attente |
