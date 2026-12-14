# Liste des bugs

**Date :** 13 décembre 2026
**Périmètre :** bugs trouvés pendant l'audit et les tests de la phase 4.

## Bugs corrigés

| ID | Bug | Gravité | État | Preuve |
| --- | --- | --- | --- | --- |
| BUG-01 | La liste des sessions exposait les sessions de tous les comptes. | Élevée | Corrigé | `cli/test-security.php` — sessions du compte courant |
| BUG-02 | Fermer une session ne la fermait pas : la session restait acceptée. | Élevée | Corrigé | `cli/test-security.php` — révocation |
| BUG-03 | Aucune route ADMIN pour fermer les sessions d'un compte. | Élevée | Corrigé | `DELETE /api/admin/users/{id}/sessions` |
| BUG-04 | L'IP d'audit et de connexion pouvait être falsifiée avec `X-Forwarded-For`. | Élevée | Corrigé | `ClientIpTest` |
| BUG-05 | Aucune limite de tentatives par adresse IP. | Élevée | Corrigé | Test anti force brute |
| BUG-06 | Les cellules CSV/Excel commençant par `=`, `+`, `-`, `@` étaient exécutables. | Élevée | Corrigé | `ExportServiceTest` |
| BUG-07 | Un changement de mot de passe laissait les autres sessions actives. | Élevée | Corrigé | Tests de politique de mot de passe |
| BUG-08 | L'identifiant de session était stocké en clair en base. | Moyenne | Corrigé | `Auth::sessionFingerprint()` |
| BUG-09 | L'en-tête HSTS n'était jamais émis. | Moyenne | Corrigé | `SecurityHeadersTest` |
| BUG-10 | La CSP était incomplète et `X-XSS-Protection` était obsolète. | Faible | Corrigé | Tests CSP |
| BUG-11 | Le test E2E choisissait un produit au stock trop faible après plusieurs exécutions. | Moyenne | Corrigé | `cli/e2e.php` — produit le mieux approvisionné |
| BUG-12 | Le test du cookie de session inspectait une réponse sans cookie. | Faible | Corrigé | `cli/test-security.php` — `Set-Cookie` réel |
| BUG-13 | Contrastes insuffisants dans le thème clair : barre supérieure, recherche, badge IA, télémétrie. | Moyenne | Corrigé | `12-staging-local-navigateur.md` — axe 0 violation |
| BUG-14 | Textes secondaires du thème sombre sous 4,5:1 (`--text-3`). | Moyenne | Corrigé | axe thème sombre, 0 violation |
| BUG-15 | Bouton principal blanc sur bleu à 3,97:1. | Moyenne | Corrigé | `--action-primary` `#2563EB`, axe 0 violation |
| BUG-16 | Pastilles info et danger sous 4,5:1 en thème sombre. | Faible | Corrigé | `--state-info`, `--state-danger`, axe 0 violation |
| BUG-17 | Zone de contenu défilante non accessible au clavier. | Faible | Corrigé | `tabindex="0"` sur `<main id="main">` |

## Bugs ouverts

Aucun bug fonctionnel reproductible n'est ouvert dans le périmètre testé.

## Anomalies non classées comme bugs

| ID | Sujet | État | Raison |
| --- | --- | --- | --- |
| LIM-01 | Rendu visuel vérifié par outil, pas par un utilisateur. | Partiel | 3 moteurs testés, revue humaine absente |
| LIM-02 | Accessibilité testée par axe, pas manuellement. | Partiel | Pas de lecteur d'écran |
| LIM-03 | E-mails réels non testés. | À faire | Pilote `log` en local |
| LIM-04 | Test de charge absent. | À faire | Pas de staging |
| LIM-05 | Test utilisateur absent. | À faire | Pas de participants |

## Conclusion

Les bugs bloquants et majeurs trouvés sont corrigés. Les limites restantes
concernent l'environnement réel, pas un défaut reproduit dans le code.
