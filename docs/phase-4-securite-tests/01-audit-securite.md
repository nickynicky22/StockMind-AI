# Rapport de sécurité

**Date :** 13 décembre 2026
**Type :** audit interne du code, de la configuration et des dépendances.
**Périmètre :** authentification, sessions, permissions, CSRF, entrées,
fichiers, exports, en-têtes HTTP et secrets.

## Méthode

1. Revue des dépendances : `composer audit` et `npm audit --omit=dev`.
2. Recherche de secrets suivis par Git (`.env`, clés privées, clés d'API).
3. Revue ciblée des contrôles d'accès, de la session et des entrées.
4. Tests dynamiques avec `php cli/test-security.php` et `php cli/e2e.php`.
5. Vérification des en-têtes HTTP, de la CSP et des cookies.
6. Contrôle de l'archive livrée avec `php cli/package.php --check`.

## Faiblesses trouvées et corrigées

| # | Faiblesse | Gravité | Correction | Preuve |
| --- | --- | --- | --- | --- |
| 1 | `GET /api/auth/sessions` listait les sessions de tous les comptes, avec identité, IP et agent. | Élevée | Requête limitée à `user_id` courant ; champ `courante` ; aucun nom d'autrui. | Test sécurité « Sessions limitées au compte courant » |
| 2 | Fermer une session ne la fermait pas : `Auth::user()` ne vérifiait pas `user_sessions`. | Élevée | Validation de l'empreinte de session et de l'expiration à chaque requête. | Test « Révocation administrative » |
| 3 | Aucune action administrative pour fermer les sessions d'un compte compromis. | Élevée | `DELETE /api/admin/users/{id}/sessions`, permission `users.update`, audit `SESSIONS_REVOKE`. | Test « Révocation administrative » |
| 4 | `X-Forwarded-For` et `X-Real-IP` étaient lus sans proxy déclaré : IP d'audit et limite de connexion falsifiables. | Élevée | `ClientIp` ne lit ces en-têtes que si `TRUST_PROXY_HEADERS=true` et si `REMOTE_ADDR` est dans `TRUSTED_PROXIES` ; adresse non fiable la plus à droite. | `ClientIpTest`, test sécurité |
| 5 | Aucune limite globale par IP : un attaquant pouvait essayer des milliers d'identifiants sans verrouiller un compte. | Élevée | Compteur `login_attempts` par IP sur `SECURITY_IP_WINDOW_MINUTES`, seuil `SECURITY_MAX_IP_ATTEMPTS`. | Test force brute |
| 6 | Injection de formules CSV/Excel : une valeur `=`, `+`, `-`, `@`, tabulation ou retour chariot pouvait être exécutée à l'ouverture. | Élevée | `ExportService::formulaSafe()` préfixe la cellule par `'` ; les nombres négatifs restent numériques. | `ExportServiceTest` |
| 7 | Le changement de mot de passe laissait les autres sessions et les anciens liens de réinitialisation actifs. | Élevée | Fermeture des autres sessions, invalidation des jetons, remise à zéro des échecs et du verrouillage. | Tests de politique de mot de passe |
| 8 | Identifiant de session stocké en clair dans `user_sessions`. | Moyenne | Stockage de `sha256(session_id)` ; le cookie brut ne figure plus en base. | `Auth::sessionFingerprint()` |
| 9 | HSTS était conditionné à `app()->environment()`, méthode inexistante : l'en-tête n'était jamais émis. | Moyenne | HSTS émis sur HTTPS réel ou proxy de confiance, dans `Application` et `public/.htaccess`. | `SecurityHeadersTest` |
| 10 | CSP incomplète, `X-XSS-Protection` obsolète, `Permissions-Policy` partielle, listing Apache possible. | Faible | `frame-ancestors`, `form-action`, `img-src`, `font-src`, `connect-src`, `media-src` ; `X-XSS-Protection: 0` ; `Options -Indexes`. | Tests CSP et en-têtes |

## Corrections de configuration

Variables ajoutées à `.env.example` :

- `SESSION_SECURE` : force le cookie en HTTPS.
- `TRUST_PROXY_HEADERS` et `TRUSTED_PROXIES` : lecture contrôlée des en-têtes de proxy.
- `SECURITY_MAX_IP_ATTEMPTS` et `SECURITY_IP_WINDOW_MINUTES` : limite par IP.

En production, `APP_ENV=production` force aussi le cookie `Secure`. Le site doit
donc être servi en HTTPS, sinon la connexion échoue volontairement.

## Contrôles sans faiblesse trouvée

- `composer audit` : aucune alerte.
- `npm audit --omit=dev` : 0 vulnérabilité.
- Aucun `.env`, fichier de clé privée ou clé d'API suivi par Git.
- Requêtes SQL paramétrées ; aucune injection trouvée sur 4 charges utiles.
- Recherche XSS échappée ; aucune balise brute reflétée.
- Routes protégées : 401 sans session, 403 sans permission.
- Fichiers joints hors de `public/`, servis avec contrôle de permission.
- Archive sans cookie, sans secret et sans fichier hors liste blanche.

## Risques résiduels acceptés

| Risque | Niveau | Raison | Mesure |
| --- | --- | --- | --- |
| Pas de second facteur (MFA) | Moyen | Hors périmètre de la phase 4. | À planifier avant production large. |
| Limite par IP stockée en base | Moyen | Un attaquant distribué peut répartir les essais. | Ajouter un limiteur au reverse proxy ou au WAF. |
| Pas de test d'intrusion externe | Moyen | Aucun prestataire ni staging disponible. | Audit externe avant mise en production. |
| Stockage local des fichiers | Moyen | Pas de stockage objet ni réplication. | Sauvegarde et contrôle d'accès ; externaliser si multi-serveurs. |
| CSP autorise `style-src 'unsafe-inline'` | Faible | Styles inline existants. | Réduire progressivement avec des nonces de style. |
| HSTS absent en HTTP local | Faible | Comportement voulu : jamais de HSTS sans TLS. | Activer TLS en staging et production. |
| E-mails réels non testés | Faible | Pilote `log` en local. | Tester le fournisseur en staging. |
| Sessions existantes invalidées | Faible | Le passage à l'empreinte SHA-256 change le format. | Prévenir les utilisateurs : reconnexion après déploiement. |

## Conclusion

Les faiblesses exploitables directement (fuite de sessions, révocation
inopérante, IP falsifiable, injection de formules) sont corrigées et couvertes
par des tests. Les risques restants demandent surtout une infrastructure réelle
(TLS, proxy, WAF, boîte e-mail) et un audit externe.
