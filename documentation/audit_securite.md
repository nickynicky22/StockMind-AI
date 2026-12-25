# Audit de sécurité — StockMind AI

Date : 25 décembre 2026. Périmètre : application PHP 8.3, base MySQL `stockmind_ai`, dépôt public `nickynicky22/StockMind-AI`, branche `main`, commit de départ `ccc5f13`.

Méthode : lecture du code (routes, contrôleurs, services, vues, JavaScript), requêtes HTTP reproductibles sur le serveur local, revue des dépendances (`composer audit`, `npm audit --omit=dev`), recherche de secrets dans le dépôt et les journaux, puis correction et tests de non-régression.

## Synthèse

| # | Faille | Gravité | Statut |
|---|--------|---------|--------|
| 1 | Injection HTML stockée dans le rapport IA (`/reports/ai`) | Moyenne | Corrigée |
| 2 | Injection HTML stockée dans la modale d'audit (`/audit`) | Moyenne | Corrigée |
| 3 | CSRF absent sur les routes publiques (connexion, inscription, mot de passe) | Moyenne | Corrigée |
| 4 | Limitation de débit IA absente sur le copilote et le rapport | Moyenne | Corrigée |
| 5 | Confirmation d'import CSV acceptant les lignes du client et jeton non lié à l'utilisateur | Moyenne | Corrigée |
| 6 | Session active jamais mise à jour en base (`session_id()` brut au lieu de l'empreinte) | Faible | Corrigée |
| 7 | Catalogue des routes `/api/docs` accessible à tout compte authentifié | Faible | Corrigée |
| 8 | Valeurs des filtres d'audit non échappées dans les `<option>` | Faible | Corrigée |
| 9 | Fichier local obsolète `public/tmp-preview.pdf` exposé statiquement | Faible | Supprimé |

Aucune injection SQL, aucun IDOR, aucune fuite de secret et aucune faille d'upload n'ont été confirmés (détail plus bas).

## Failles corrigées

### 1. Injection HTML stockée dans le rapport IA — moyenne

- **Preuve** : `app/views/ai/report.php` construisait le HTML du rapport avec `innerHTML = renderMarkdown(rawMarkdown)`. Le markdown local contient des noms de produits et de fournisseurs saisis en base, tronqués à 30 caractères. Un nom de produit court comme `<img src=x onerror=alert(1)>` était donc réinjecté tel quel dans le DOM, et le JSON inline n'utilisait pas les drapeaux `JSON_HEX_*`. La CSP `script-src 'self' 'nonce-…'` bloque l'exécution des gestionnaires en ligne dans les navigateurs actuels, mais l'injection de balises (défiguration, hameçonnage, redirection) reste possible. Sans CSP, la faille devient une XSS exécutable.
- **Correction** : nouveau module pur `public/assets/js/ui/markdown.js` qui échappe le HTML avec `escapeHtml()` avant toute transformation Markdown. Le rapport importe ce module. Le JSON inline utilise `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT`.
- **Vérification** : `tests/Unit/AssetSecurityTest.php` exécute le rendu sous Node avec `<img onerror>` et `</script><script>` ; aucune balise brute ne ressort. `cli/screens.php` rend `/reports/ai` en 200 pour ADMIN.

### 2. Injection HTML stockée dans la modale d'audit — moyenne

- **Preuve** : `app/views/admin/audit.php` injectait via `innerHTML` les champs `date`, `user`, `ip`, `entity`, `key`, les valeurs `avant`/`apres` et le contexte JSON. Ces valeurs viennent des journaux d'audit, qui recopient les noms de produits et autres saisies. Une mise à jour de produit avec un nom malveillant plaçait la charge dans `data-before`/`data-after`, puis dans le DOM à l'ouverture de « Voir le diff ». La CSP bloque les scripts en ligne, mais pas l'injection de balises.
- **Correction** : nouveau module pur `public/assets/js/ui/audit-diff.js` (`renderAuditMeta`, `renderAuditDiff`, `renderAuditContext`) qui échappe toutes les valeurs via `escapeHtml()`. La vue l'importe. Les valeurs des filtres `action` et `module` sont aussi échappées.
- **Vérification** : test Node dans `tests/Unit/AssetSecurityTest.php` (balises `<img>`, `<script>`, `<svg>`, `<b>`, `<i>`, `<u>` neutralisées). Les lignes d'audit créées pendant la démonstration ont été supprimées de la base locale.

### 3. CSRF sur les routes publiques — moyenne

- **Preuve** : `app/Core/Router.php` ne contrôlait origine, jeton CSRF et en-tête `X-Requested-With` que si `Auth::check()` était vrai. `POST /api/auth/login`, `/register`, `/forgot-password` et `/reset-password` acceptaient donc un formulaire tiers sans en-tête ni jeton (CSRF de connexion possible). Un `POST /api/auth/login` sans `X-Requested-With` et sans jeton renvoyait 200.
- **Correction** : le contrôle s'applique à toutes les requêtes mutantes, publiques comprises : même origine obligatoire, puis jeton CSRF valide ou, pour l'API, en-tête `X-Requested-With` (déjà envoyé par le formulaire de connexion et le client `api.js`).
- **Vérification** : `cli/test-security.php` vérifie qu'une connexion sans en-tête ni jeton renvoie 419 et qu'une origine étrangère renvoie 403. Les connexions des tests par rôle envoient désormais l'en-tête attendu.

### 4. Limitation de débit IA incomplète — moyenne

- **Preuve** : seuls `explainChart` et `briefing` appelaient `AiGuard::attempt()`. `/api/ai/copilot/ask`, `/api/ai/report` (GET et POST) et la page `/reports/ai` permettaient des appels Gemini illimités, donc un épuisement de quota ou de coût par un compte disposant des permissions IA.
- **Correction** : `AiGuard::attempt()` est ajouté au copilote (portée `copilot`) et aux trois points d'entrée du rapport (portée `report`), avec réponse 429 `AI_RATE_LIMITED`, avant tout appel au fournisseur. `AiGuard::cleanup()` est appelé après acceptation.
- **Vérification** : `cli/test-security.php` préremplit les compteurs de la fenêtre courante et vérifie que `/api/ai/report`, `/reports/ai` et `/api/ai/copilot/ask` renvoient 429 sans appel Gemini. Test manuel : 429 confirmé avec message d'attente.

### 5. Intégrité de la confirmation d'import CSV — moyenne

- **Preuve** : `ProductImportService::confirm()` utilisait le jeton pour lire un cache dans `sys_get_temp_dir()`, puis acceptait en repli un tableau `rows` fourni par le client. Le jeton n'était ni vérifié (format), ni expiré, ni lié à l'utilisateur qui avait lancé l'aperçu. Un utilisateur avec `products.create` pouvait donc confirmer des lignes non validées par le serveur, ou réutiliser le jeton d'un autre utilisateur.
- **Correction** : le cache est stocké dans `storage/tmp/` (hors web), le jeton est validé (`^[a-f0-9]{32}$`), lié à `Auth::id()`, expire après 15 minutes et est à usage unique. Les routes ne transmettent plus `rows` ; seules les lignes validées lors de l'aperçu sont relues et revérifiées avant insertion. Les aperçus abandonnés de plus d'une heure sont nettoyés.
- **Vérification** : `cli/test-security.php` vérifie qu'une confirmation avec `token` vide et `rows` client renvoie 422 sans créer de produit, et qu'un jeton créé par ADMIN est refusé (422) pour un compte PURCHASING. Le parcours normal reste utilisé par la vue produits (envoi du seul jeton).

### 6. Session active non actualisée en base — faible

- **Preuve** : `Auth::user()` mettait à jour `user_sessions.last_activity` et `expires_at` avec `id = session_id()` brut, alors que la table stocke l'empreinte SHA-256 (`sessionFingerprint()`). L'UPDATE touchait 0 ligne : la dernière activité et l'expiration en base restaient figées.
- **Correction** : utilisation de `$sessionKey` (empreinte) dans l'UPDATE.
- **Vérification** : `cli/test-security.php` force `last_activity` à une date ancienne, remet `last_db_touch` à zéro dans le fichier de session, appelle `/api/auth/me` et vérifie que la ligne correspondante est mise à jour.

### 7. Catalogue des routes `/api/docs` — faible

- **Preuve** : la route exigeait une session mais aucune permission ; tout rôle connecté pouvait lister toutes les routes, méthodes et permissions de l'API.
- **Correction** : permission `settings.view` requise (ADMIN sur le jeu de démonstration).
- **Vérification** : `cli/test-security.php` vérifie qu'ANALYST reçoit 403 sur `/api/docs`.

### 8. Filtres d'audit non échappés — faible

- **Preuve** : les options `action` et `module` de `/audit` étaient écrites sans `htmlspecialchars()` dans la valeur et le libellé des `<option>`. Les valeurs viennent de la base ; le risque est limité mais la règle d'échappement doit être systématique.
- **Correction** : échappement ajouté.

### 9. Fichier local exposé — faible

- **Preuve** : `public/tmp-preview.pdf` (artefact local ignoré par Git) était servi directement par le serveur de développement à l'URL `/tmp-preview.pdf` sans authentification.
- **Correction** : fichier supprimé. Les fichiers temporaires restent hors de `public/`.

## Points vérifiés sans faille confirmée

- **Injections SQL** : requêtes préparées ou constructeurs de requêtes dans les contrôleurs et services revus ; les recherches injectées de `cli/test-security.php` ne produisent ni 500 ni fuite de hash. Aucune interpolation de paramètre utilisateur dans les appels `Database::*` relevés.
- **Secrets** : clé Gemini absente du dépôt et de l'historique Git, `.env` ignoré, aucun secret dans les journaux `storage/logs`, aucune clé dans les réponses API ou les pages. `APP_DEBUG=true` n'existe que dans le `.env` local non versionné ; `.env.production.example` et `.env.example` fixent `APP_DEBUG=false` et `SECURITY_FORCE_PASSWORD_CHANGE=true`.
- **Authentification et sessions** : mots de passe hachés (`password_hash`/`password_verify`), régénération d'identifiant à la connexion, empreinte SHA-256 en base, révocation administrative testée, blocage après échecs, cookie `HttpOnly` + `SameSite=Lax` + `Secure` en HTTPS, politique de mot de passe et changement obligatoire pour les comptes créés.
- **Contrôle d'accès / IDOR** : permissions portées par les routes et revérifiées dans les services ; conversations, notifications et sessions limitées au compte courant ; fichiers et documents protégés par `documents.view`/`documents.update` (pas de cloisonnement multi-tenant dans l'application, le contrôle est par rôle).
- **Uploads** : stockage hors `public/`, type MIME vérifié, taille bornée, chemin sans traversée, téléchargement en pièce jointe avec `nosniff` et `X-Download-Options: noopen`. Import CSV limité aux champs attendus.
- **En-têtes et CORS** : `nosniff`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, CSP avec nonce par réponse et `object-src 'none'`. Aucun en-tête CORS permissif. Le nonce est posé après rendu sur les balises `<script>` de la page ; les injections DOM côté client ne peuvent pas en profiter.
- **Dépendances** : `composer audit` et `npm audit --omit=dev` sans vulnérabilité signalée.
- **Module IA** : outils de données en lecture seule, filtrés par permission utilisateur, requêtes préparées, pas de SQL libre ; sorties du copilote rendues via `textContent`. La limitation de débit couvre désormais copilote, rapport, explications et briefing.

## Points non corrigés (raisons)

- **Injection de prompt** : risque inhérent aux modèles de langage. Les données envoyées sont limitées aux permissions de l'utilisateur, les outils n'écrivent pas en base et les réponses ne sont pas interprétées comme du HTML ou des ordres. Une validation humaine reste nécessaire pour les décisions proposées par l'IA.
- **Identifiants de démonstration publics** : le README et le seeder fournissent des comptes de démonstration pour l'installation locale. En production, les modèles `.env` imposent `SECURITY_FORCE_PASSWORD_CHANGE=true` et le routeur bloque l'accès tant que le mot de passe n'est pas changé. La base locale de démonstration conserve `must_change_pwd=0` pour permettre les tests ; ce point ne doit pas être repris tel quel sur un serveur exposé.
- **`/dev` et `/openapi.json` publics** : pages de style et spécification d'API sans donnée métier ni secret, volontairement publiées. `/api/docs` dynamique est désormais réservé à `settings.view`.
- **`APP_DEBUG=true` local** : réglage du `.env` local non versionné pour le développement. Les fichiers d'exemple de production le désactivent.

## Vérifications exécutées après correction

| Contrôle | Résultat |
|----------|----------|
| PHPStan niveau 5 | OK, aucune erreur |
| ESLint (`npm run lint:js`) | 0 erreur (7 avertissements existants) |
| Prettier (`npm run format:check`) | conforme |
| PHPUnit | 121 tests, 305 assertions, OK |
| Smoke test (`php cli/smoke-test.php`) | 12/12 OK |
| Écrans (`php cli/screens.php`) | 401 anonyme 66/66, 200 ADMIN 66/66, 403 par rôle 50, OK |
| Sécurité (`php cli/test-security.php`) | 48/48 vérifications OK |
| Spécification OpenAPI (`cli/openapi.php --check`) | cohérente (176 chemins, 247 opérations) |

## Fichiers modifiés

- `app/Core/Router.php` : CSRF et même origine sur toutes les mutations, routes publiques comprises.
- `app/Core/Auth.php` : mise à jour de session avec l'empreinte SHA-256.
- `app/Modules/IntelligenceController.php` : limitation de débit du copilote.
- `app/routes.php` : limitation de débit du rapport, permission de `/api/docs`, confirmation d'import sans lignes client.
- `app/Services/ProductImportService.php` : jeton validé, lié à l'utilisateur, expirant, cache hors web, lignes relues et revérifiées.
- `app/views/ai/report.php` : rendu Markdown sûr importé, drapeaux JSON `JSON_HEX_*`.
- `app/views/admin/audit.php` : modale de diff via module échappé, options de filtres échappées.
- `public/assets/js/ui/markdown.js`, `public/assets/js/ui/audit-diff.js` : rendus purs échappés.
- `tests/Unit/AssetSecurityTest.php` : tests de non-régression XSS des rendus JavaScript.
- `cli/test-security.php` : nouveaux tests CSRF public, session, import CSV, `/api/docs`, débit IA.
