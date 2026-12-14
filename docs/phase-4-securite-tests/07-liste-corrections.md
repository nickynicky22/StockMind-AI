# Liste des corrections

**Date :** 14 décembre 2026
**État :** corrections appliquées dans le dossier de travail, **non commitées**.

## Corrections de code

| Correction | Fichiers | Vérification |
| --- | --- | --- |
| Sessions limitées au compte courant et champ `courante` | `app/Modules/AuthController.php` | Test sécurité |
| Validation de la session à chaque requête | `app/Core/Auth.php` | Test révocation |
| Révocation ADMIN des sessions | `app/Modules/AdminController.php`, `app/routes.php` | Test révocation |
| Empreinte SHA-256 de la session en base | `app/Core/Auth.php`, `app/Modules/AuthController.php` | Tests E2E et sécurité |
| IP fiable derrière proxy déclaré | `app/Core/ClientIp.php`, `app/Core/Request.php`, `app/Core/Audit.php` | `ClientIpTest` |
| Limite des échecs par IP | `app/Core/Auth.php`, `app/Core/Config.php` | Test force brute |
| Fermeture des sessions après changement de mot de passe | `app/Core/Auth.php` | Tests mot de passe |
| Neutralisation des formules CSV/Excel | `app/Services/ExportService.php` | `ExportServiceTest` |
| HSTS conditionné à HTTPS réel ou proxy de confiance | `app/Core/Application.php`, `app/Middleware/SecurityHeaders.php` | `SecurityHeadersTest` |
| CSP complète et `X-XSS-Protection: 0` | `app/Middleware/SecurityHeaders.php` | Tests CSP |
| `Permissions-Policy` et `X-Download-Options` | `public/.htaccess`, `app/Modules/FileController.php` | Contrôle des en-têtes |
| Listing Apache désactivé | `public/.htaccess` | Configuration |
| Cookie de session supprimé avec `SameSite=Lax` | `app/Core/Auth.php` | Test cookie |
| Test E2E stable après plusieurs exécutions | `cli/e2e.php` | 141/141 |
| Test du cookie corrigé | `cli/test-security.php` | 39/39 |
| Jetons de texte du chrome (barre latérale, barre supérieure) | `public/assets/css/layout.css`, `app/views/partials/sidebar.php`, `app/views/partials/topbar.php` | axe, thèmes clair et sombre |
| Recherche globale et pastilles lisibles | `app/views/partials/topbar.php`, `public/assets/css/tokens.css`, `public/assets/css/components.css` | axe 0 violation |
| Zone de contenu focalisable au clavier | 39 vues `app/views/**`, `<main id="main" tabindex="0">` | axe 0 violation |
| Staging local isolé | `cli/install.php` (`STOCKMIND_ENV_FILE`), `.env.staging.local` non versionné | smoke 12/12 |

## Corrections de configuration

- `.env.example` documente `SESSION_SECURE`, `TRUST_PROXY_HEADERS`,
  `TRUSTED_PROXIES`, `SECURITY_MAX_IP_ATTEMPTS` et
  `SECURITY_IP_WINDOW_MINUTES`.
- En production, le cookie de session est forcé en HTTPS.
- L'archive livrée inclut le dossier `docs/phase-4-securite-tests`.

## Effet de bord accepté

Le format de l'identifiant de session en base change. Les sessions existantes
deviennent invalides après le déploiement. Les utilisateurs doivent se
reconnecter. C'est le comportement voulu pour retirer les anciens identifiants
stockés en clair.

## Vérification

- PHPUnit : 104 tests, 250 assertions.
- PHPStan : 0 erreur.
- E2E : 141/141.
- Sécurité : 39/39.
- Écrans : 63/63.
- Navigateur : 3 moteurs, 8/8 écrans, 0 erreur console.
- Accessibilité axe : 0 violation, thème clair et sombre.
- Responsive : 0 débordement à 390 × 844.
- Archive : conforme.

## Suivi

Les corrections sont commitées sur la branche `main`. Elles restent à déployer
sur un staging réel avec HTTPS avant la décision de lancement.
