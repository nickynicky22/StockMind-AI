# Rapport de tests

**Projet :** StockMind AI
**Date :** 13 décembre 2026
**Environnement :** PHP 8.3.28, MySQL 8.4.7, base `stockmind_ai`,
serveur local `http://127.0.0.1:8080`, staging local `http://127.0.0.1:8081`
pour les tests navigateur.

## Synthèse

| Suite | Résultat | État |
| --- | --- | --- |
| Tests unitaires PHPUnit | 64 tests, 191 assertions | Réussi |
| Tests d'intégration PHPUnit | 40 tests, 59 assertions | Réussi |
| Suite PHPUnit complète | 104 tests, 250 assertions | Réussi |
| Bout en bout API | 141/141 | Réussi |
| Écrans HTML | 63/63 en 200, 63/63 en 401, 47 refus 403 | Réussi |
| Sécurité | 39/39 | Réussi |
| Services métier | 36/36 | Réussi |
| Performance | 12/12 | Réussi |
| Diagnostic du socle | 12/12 | Réussi |
| Analyse statique PHPStan | 0 erreur | Réussi |
| ESLint et Prettier | conformes | Réussi |
| Audit des dépendances | 0 vulnérabilité | Réussi |
| Navigateur, 3 moteurs | 8/8 écrans, 0 erreur | Réussi |
| Responsive 390 × 844 | 8/8 écrans, 0 débordement | Réussi |
| Accessibilité axe, thème clair et sombre | 0 violation | Réussi |
| Smoke staging local | 12/12 | Réussi |

## Périmètre couvert

- Authentification, sessions, rôles et permissions.
- Parcours achats, ventes, stock, WMS et inventaire.
- Référentiels, fichiers joints, exports et administration.
- IA locale, analytique, alertes et simulations.
- CSRF, origine, injections SQL, XSS, force brute et entrées malformées.
- En-têtes HTTP, CSP, cookies et archive livrée.

## Commandes exécutées

```bash
./vendor/bin/phpunit
./vendor/bin/phpstan analyse --no-progress
php cli/e2e.php
php cli/screens.php
php cli/test-security.php
php cli/test-services.php
php cli/test-perf.php
php cli/smoke-test.php
php cli/package.php --check
composer audit
npm audit --omit=dev
```

## Non couvert

- Accessibilité manuelle avec lecteur d'écran.
- Test de charge avec plusieurs utilisateurs simultanés.
- HTTPS, cookie `Secure` réel et HSTS derrière proxy.
- Envoi réel d'e-mails.
- Appels réels au fournisseur d'IA.
- Tests utilisateurs avec des personnes.

## Conclusion

Les tests automatisés et techniques passent. La validation fonctionnelle avec
des utilisateurs et la validation de préproduction restent nécessaires avant
un lancement.

Détails : `02-tests-fonctionnels.md`, `03-tests-techniques.md` et
`12-staging-local-navigateur.md`.
