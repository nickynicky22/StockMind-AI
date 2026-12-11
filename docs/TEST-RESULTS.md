# Résultats des tests - StockMind AI
Date : 2026-10-17
Environnement : Windows (WAMP) - PHP 8.3, MySQL 8.4


## 1. SMOKE-TEST (cli/smoke-test.php)

╔══════════════════════════════════════════════════════════════╗
║   STOCKMIND AI — DIAGNOSTIC DU SOCLE APPLICATIF              ║
╚══════════════════════════════════════════════════════════════╝

  [OK]   Version de PHP >= 8.1                      PHP 8.3.28
  [OK]   Extensions PHP requises                    pdo, pdo_mysql, json, mbstring, curl, openssl
  [OK]   Configuration chargée (.env)              Application : StockMind AI
  [OK]   Connexion MySQL                            MySQL 8.4.7 — base « stockmind_ai »
  [OK]   Schéma de base de données                63 tables
  [OK]   Vues analytiques                           3 vues
  [OK]   Référentiel des permissions              129 permissions
  [OK]   Comptes utilisateurs                       7 utilisateurs
  [OK]   Moteur RBAC                                7 rôles, 26 modules de permissions
  [OK]   Catalogue événementiel                   72 types d'événements
  [OK]   Couche IA                                  Clé Gemini absente — copilote en mode dégradé (fonctions analytiques locales actives)
  [OK]   Dossier de journalisation accessible en écriture storage/logs

✔ Tous les contrôles réussis (12/12).
  La plateforme est prête : ouvrez http://localhost/StockMind-AI/public


## 2. TEST-SERVICES (cli/test-services.php)

══════════════════════════════════════════════════════════════════════════════
  STOCKMIND AI — TEST D'INTÉGRATION DES SERVICES MÉTIER
══════════════════════════════════════════════════════════════════════════════

Contexte : produit #48 (362,6 disponibles), entrepôt #4, emplacement #221, lot aucun

── STOCK ─────────────────────────────────────────────────────────────
  Lecture de la disponibilité consolidée·········· [OK] 2 entrepôt(s), 2 emplacement(s), 0 lot(s) (105 ms)
  Mouvement d'entrée et d'équilibre des quantités····· [OK] transaction annulée, aucune donnée altérée (88 ms)
  Refus d'une sortie supérieure au stock disponible····· [OK] Protection active (69 ms)
  Ajustement sans motif refusé···············� [OK] Motif obligatoire appliqué (422) (0 ms)
  Réservation puis libération de stock··········· [OK] transaction annulée, aucune donnée altérée (31 ms)
  Blocage puis déblocage qualité·············· [OK] transaction annulée, aucune donnée altérée (24 ms)
  Transaction atomique : échec sans impact sur le stock··· [OK] Rollback correct (16 ms)
  Traçabilité complète d'un mouvement généré······ [OK] Mouvement MV-261017-C7FDFB08 entièrement traçable (18 ms)

── WMS ───────────────────────────────────────────────────────────────
  Allocation FEFO respectant les dates d'expiration·····� [OK] Aucun stock allouable (comportement valide) (31 ms)
  File de tâches d'entrepôt et indicateurs········· [OK] 0 tâche(s), 0 en attente, 0 en cours (63 ms)
  Besoins de réapprovisionnement de la zone de prélèvement� [OK] 23 référence(s) à réapprovisionner (8 ms)
  Détection des opportunités de cross-docking·······� [OK] 0 opportunité(s) détectée(s) (4 ms)

── ACHATS ────────────────────────────────────────────────────────────
  Cycle commande fournisseur : création puis approbation··� [OK] transaction annulée, aucune donnée altérée (129 ms)
  Réception avec écart qualité et mise en stock······ [OK] transaction annulée, aucune donnée altérée (41 ms)
  Scoring fournisseur et explication············· [OK] Score 85.38/100, risque LOW (23 ms)

── VENTES ────────────────────────────────────────────────────────────
  Commande client avec vérification de disponibilité···· [OK] transaction annulée, aucune donnée altérée (71 ms)
  Réservation effective puis expédition générant les mouvements [OK] transaction annulée, aucune donnée altérée (103 ms)
  Retour client : réception puis traitement avec remise en stock [OK] transaction annulée, aucune donnée altérée (33 ms)

── ANALYTIQUE & IA ───────────────────────────────────────────────────
  Indicateurs clés de performance·············· [OK] valeur 752 097,52 € · CA 30j 478 985,55 € · service 88,7 % (139 ms)
  Classification ABC / XYZ et stratégies··········� [OK] 66 références, 6 combinaisons ABC/XYZ (116 ms)
  Analyse du risque de rupture avec justification······� [OK] 10 référence(s) analysée(s) (23 ms)
  Analyse du surstock et du capital immobilisé·······� [OK] 10 référence(s), 186 779,78 € immobilisés (19 ms)
  Prévision de demande (modèle local)···········� [OK] 4 projection(s), confiance 30,0 % (83 ms)
  Détection d'anomalies statistiques············� [OK] 2 anomalie(s) détectée(s) (32 ms)
  Génération de recommandations explicables········� [OK] 39 recommandation(s) (REORDER:15, DISCOUNT_SLOW_MOVER:10, TRANSFER_STOCK:8) (100 ms)
  Simulation what-if : hausse de la demande de 20 %·····� [OK] ruptures 4 → 4, risque 8.1% (24 ms)
  Simulation what-if : retard fournisseur de 50 %······� [OK] ruptures 4 → 4 (28 ms)
  Recherche documentaire (RAG)················ [OK] 1 document(s) : Procédure de réception des marchandises (197 ms)
  Détection d'intention du copilote············· [OK] 5 question(s) correctement classée(s) (0 ms)
  Copilote : réponse complète en mode local (sans clé API)� [OK] transaction annulée, aucune donnée altérée (164 ms)
  Moteur d'alertes : analyse complète············ [OK] 356 alerte(s) sur 9 règles (1,912 ms)
  Bus d'événements : catalogue et persistance·······� [OK] transaction annulée, aucune donnée altérée (10 ms)
  Sécurité RBAC : permissions du rôle ADMIN········ [OK] 129/129 permissions (3 ms)
  Sécurité RBAC : cloisonnement des rôles········· [OK] Aucune permission d'administration accordée au magasinier (2 ms)
  Audit : journalisation d'une action············� [OK] transaction annulée, aucune donnée altérée (8 ms)
  Vues analytiques SQL opérationnelles···········� [OK] 139 lignes de disponibilité, 38 lots suivis, 12 fournisseurs (23 ms)

══════════════════════════════════════════════════════════════════════════════
  ✔ TOUS LES TESTS RÉUSSIS (36/36)
  La base de démonstration est restée intacte : chaque test transactionnel a été annulé.


## 3. TEST-SECURITE (cli/test-security.php)

══════════════════════════════════════════════════════════════════════════════
  STOCKMIND AI — TESTS DE SÉCURITÉ ET DE ROBUSTESSE
  Cible : http://127.0.0.1:8080
══════════════════════════════════════════════════════════════════════════════

[1m── Authentification ────────────────────────────────────────────[0m
  [32m[OK][0m API accessible                                           HTTP 200
  [32m[OK][0m Routes protégées refusent les visiteurs (401)          8 route(s)
  [32m[OK][0m Connexion refusée avec un mot de passe erroné          HTTP 401
  [32m[OK][0m Aucune information sur le compte dans le refus           
  [32m[OK][0m Session administrative établie                          

[1m── Permissions RBAC ────────────────────────────────────────────[0m
  [32m[OK][0m ANALYST refusé sur GET /api/admin/users                 HTTP 403
  [32m[OK][0m SALES refusé sur GET /api/admin/settings                HTTP 403
  [32m[OK][0m ANALYST refusé sur POST /api/stock/adjust               HTTP 403
  [32m[OK][0m SALES refusé sur PUT /api/catalog/products/1            HTTP 403
  [32m[OK][0m SALES refusé sur DELETE /api/catalog/products/1         HTTP 403

[1m── Anti force brute ────────────────────────────────────────────[0m
  [32m[OK][0m Tentatives répétées refusées (au moins une réponse de verrouillage) séquence : 401
  [32m[OK][0m Compte verrouillé même avec le bon mot de passe        HTTP 401 — Compte temporairement verrouillé. Réessayez dans 15 minute
  [32m[OK][0m Compte de test supprimé après le test                  HTTP 404

[1m── CSRF et origine des requêtes ────────────────────────────────[0m
  [32m[OK][0m Mutation avec origine étrangère refusée (403)         HTTP 403
  [32m[OK][0m Écriture stock avec origine étrangère refusée (403)  HTTP 403

[1m── Injections SQL ──────────────────────────────────────────────[0m
  [32m[OK][0m Recherches injectées : aucun 500 ni fuite               4 payloads
  [32m[OK][0m Table utilisateurs intacte après injections             HTTP 200

[1m── Cross-site scripting (XSS) ──────────────────────────────────[0m
  [32m[OK][0m Recherche XSS échappée dans la page produits           HTTP 200 — chaîne échappée détectée
  [32m[OK][0m Balise XSS non reflétée brute                          HTTP 200

[1m── Fuites de données ───────────────────────────────────────────[0m
  [32m[OK][0m Aucun hash ni clé API dans les réponses admin          5 route(s)

[1m── En-têtes de sécurité ────────────────────────────────────────[0m
  [32m[OK][0m En-têtes de sécurité présents sur l'API              5 en-tête(s)
  [32m[OK][0m CSP : les scripts de la page portent un nonce            nonce de 22 caractères
  [32m[OK][0m CSP : script-src limite à 'self' + nonce, object-src interdit aucun 'unsafe-inline' sur script-src
  [32m[OK][0m Cookie de session HttpOnly et SameSite=Lax               vérifié à la connexion
  [32m[OK][0m Page de connexion : en-têtes de sécurité présents    HTTP 200

[1m── CSRF sur les mutations d'API ────────────────────────────────[0m
  [32m[OK][0m Mutation d'API sans en-tête ni jeton refusée (419)     HTTP 419 — CSRF_INVALID
  [32m[OK][0m Mutation d'API avec en-tête X-Requested-With acceptée  HTTP 422

[1m── Politique de mot de passe et changement obligatoire ─────────[0m
  [32m[OK][0m Mot de passe trop faible refusé (422)                   HTTP 422 — Les données fournies sont invalides.
  [32m[OK][0m Mot de passe contenant l'identifiant refusé (422)       HTTP 422
  [32m[OK][0m Mot de passe inchangé après les refus                  HTTP 200
  [32m[OK][0m Compte créé : connexion acceptée                      HTTP 200
  [32m[OK][0m Accès bloqué tant que le mot de passe provisoire n'est pas changé (409) HTTP 409 — PASSWORD_CHANGE_REQUIRED
  [32m[OK][0m Changement de mot de passe autorisé pendant le blocage  HTTP 200
  [32m[OK][0m Accès rétabli après le changement de mot de passe     HTTP 200

[1m── Robustesse (entrées malformées) ─────────────────────────────[0m
  [32m[OK][0m Aucune erreur serveur (500) sur 15 entrées malformées  toutes en 4xx ou 2xx
  [32m[OK][0m Pagination bornée (per_page ≤ 200)                    per_page=200

[1m── Traçabilité ─────────────────────────────────────────────────[0m
  [32m[OK][0m Journal d'audit alimenté par les connexions             10 entrée(s) login sur 50

══════════════════════════════════════════════════════════════════════════════
  [32m✔ SÉCURITÉ ET ROBUSTESSE CONFORMES (37 vérifications)[0m


## 4. TEST-PERF (cli/test-perf.php)

══════════════════════════════════════════════════════════════════════════════
  STOCKMIND AI — TESTS DE PERFORMANCE
  Cible : http://127.0.0.1:8080
══════════════════════════════════════════════════════════════════════════════
  [32m[OK][0m API accessible                                           HTTP 200

[1m── Temps de réponse (endpoints critiques) ──────────────────────[0m
  [32m[OK][0m GET /api/dashboard                                       HTTP 200 - 352ms (max 1000ms)
  [32m[OK][0m GET /api/catalog/products?per_page=25                    HTTP 200 - 73ms (max 1000ms)
  [32m[OK][0m GET /api/stock/items?per_page=25                         HTTP 200 - 40ms (max 1000ms)
  [32m[OK][0m GET /api/stock/movements?per_page=25                     HTTP 200 - 44ms (max 1000ms)
  [32m[OK][0m GET /api/sales/orders?per_page=25                        HTTP 200 - 66ms (max 1000ms)
  [32m[OK][0m GET /api/purchasing/orders?per_page=25                   HTTP 200 - 35ms (max 1000ms)
  [32m[OK][0m GET /api/alerts?per_page=25                              HTTP 200 - 31ms (max 1000ms)
  [32m[OK][0m GET /api/admin/users?per_page=25                         HTTP 200 - 25ms (max 1000ms)
  [32m[OK][0m GET /api/analytics/kpis                                  HTTP 200 - 185ms (max 1500ms)

[1m── Stabilité (requêtes consécutives) ───────────────────────────[0m
  [32m[OK][0m 10 requêtes consécutives /api/catalog/products         toutes HTTP 200

[1m── Pagination bornée ───────────────────────────────────────────[0m
  [32m[OK][0m per_page borné (≤ 200)                                per_page=200

══════════════════════════════════════════════════════════════════════════════
  [32m✔ TESTS DE PERFORMANCE CONFORMES (12 vérifications)[0m


## 5. E2E (cli/e2e.php)

══════════════════════════════════════════════════════════════════════════════
  STOCKMIND AI — TEST DE BOUT EN BOUT PAR L'API HTTP
  Cible : http://127.0.0.1:8080
══════════════════════════════════════════════════════════════════════════════

[1m── Santé & authentification ────────────────────────────────────────[0m
  [32m[OK][0m Service disponible                                         v1.0.0
  [32m[OK][0m Connexion ADMIN                                            129 permission(s)
  [32m[OK][0m Connexion DIRECTION                                        31 permission(s)
  [32m[OK][0m Connexion STOCK_MANAGER                                    50 permission(s)
  [32m[OK][0m Connexion WAREHOUSE_OPERATOR                               23 permission(s)
  [32m[OK][0m Connexion PURCHASING                                       36 permission(s)
  [32m[OK][0m Connexion SALES                                            33 permission(s)
  [32m[OK][0m Connexion ANALYST                                          37 permission(s)
  [32m[OK][0m Mot de passe erroné refusé                               HTTP 401
  [32m[OK][0m Accès anonyme refusé                                     HTTP 401
  [32m[OK][0m Cookie de session falsifié refusé                        HTTP 401
  [32m[OK][0m Le magasinier a moins de droits que l'administrateur       23 < 129
  [32m[OK][0m Magasinier privé de la gestion des comptes                HTTP 403
  [32m[OK][0m Commercial privé des achats                               HTTP 403
  [32m[OK][0m Analyste en lecture seule sur les ajustements              HTTP 403

[1m── Balayage des points de lecture (rôle ADMIN) ─────────────────────[0m
  [32m[OK][0m Tous les points de lecture répondent                      65 point(s) en HTTP 200

[1m── Parcours achats (de la demande à la mise en stock) ──────────────[0m
  [32m[OK][0m Création d'une demande d'achat                            #5
  [32m[OK][0m Approbation de la demande par la direction                 HTTP 200
  [32m[OK][0m Émission du bon de commande                               #207
  [32m[OK][0m Réception de la commande et mise en stock                 réf. GR-2026-000197

[1m── Parcours ventes (de la commande à la livraison) ─────────────────[0m
  [32m[OK][0m Disponibilité commercialisable vérifiée                 produit #26
  [32m[OK][0m Création d'une commande client                            réf. SO-2026-000887889
  [32m[OK][0m Réservation réelle du stock à la création              2 unité(s) réservée(s)
  [32m[OK][0m Réservation idempotente (second appel sans erreur)        HTTP 200
  [32m[OK][0m Tâche de prélèvement générée                         tâche #5
  [32m[OK][0m Assignation de la tâche au magasinier                     HTTP 200
  [32m[OK][0m Magasinier non autorisé à s'auto-assigner une tâche     HTTP 403
  [32m[OK][0m Démarrage de la tâche                                    HTTP 200
  [32m[OK][0m Prélèvement des lignes de la commande                    1 ligne(s) prélevée(s)
  [32m[OK][0m Clôture de la tâche d'entrepôt                          HTTP 200
  [32m[OK][0m Expédition de la commande                                 HTTP 200
  [32m[OK][0m Livraison créée                                          réf. DL-2026-000873
  [32m[OK][0m Confirmation de la livraison au client                     HTTP 200

[1m── Opérations de stock et d'entrepôt ───────────────────────────────[0m
  [32m[OK][0m Ajustement de stock justifié                              HTTP 201
  [32m[OK][0m Ajustement sans motif refusé                              HTTP 422
  [32m[OK][0m Blocage qualité                                           HTTP 200
  [32m[OK][0m Déblocage qualité                                        HTTP 200
  [32m[OK][0m Sortie supérieure au stock refusée en 409 (jamais 500)   HTTP 409
  [32m[OK][0m Ressource inexistante renvoyée en 404                     HTTP 404
  [32m[OK][0m Besoins de réapprovisionnement calculés                  HTTP 200
  [32m[OK][0m Opportunités de cross-docking détectées                 HTTP 200

[1m── Inventaire physique ─────────────────────────────────────────────[0m
  [32m[OK][0m Ouverture d'une session d'inventaire                       #11
  [32m[OK][0m Lignes de comptage générées                             27 ligne(s)
  [32m[OK][0m Saisie des comptages                                       comptage enregistré
  [32m[OK][0m Validation et régularisation de l'inventaire              HTTP 200

[1m── Intelligence artificielle et copilote ───────────────────────────[0m
  [32m[OK][0m Question au copilote et réponse exploitable               Analyse du risque de rupture à partir des stocks, des prévis…
  [32m[OK][0m Génération des prévisions de demande                    HTTP 201
  [32m[OK][0m Détection d'anomalies statistiques                        HTTP 201
  [32m[OK][0m Génération de recommandations explicables                2 recommandation(s)
  [32m[OK][0m Classification ABC / XYZ                                   HTTP 200
  [32m[OK][0m Simulation what-if (variation de la demande)               indicateurs avant / après + recommandation
  [32m[OK][0m Recalcul du score fournisseur refusé au rôle Ventes      HTTP 403
  [32m[OK][0m Recalcul et historisation du score fournisseur             score 98.44/100 — risque LOW
  [32m[OK][0m Recherche documentaire assistée (RAG)                     HTTP 200
  [32m[OK][0m Analyse du moteur d'alertes                                HTTP 200

[1m── Administration, sécurité et audit ───────────────────────────────[0m
  [32m[OK][0m Rôles et permissions consultables                         7 rôle(s)
  [32m[OK][0m Tableau de bord sécurité                                 HTTP 200
  [32m[OK][0m Journal d'audit alimenté par les opérations              20 entrée(s) consultée(s)
  [32m[OK][0m Historique d'audit d'une entité                           HTTP 200
  [32m[OK][0m Paramètres système consultables                          30 paramètre(s)
  [32m[OK][0m Mise à jour des paramètres système                      HTTP 200
  [32m[OK][0m Protection contre l'auto-désactivation du compte administrateur HTTP 409
  [32m[OK][0m Déconnexion acceptée                                     HTTP 200
  [32m[OK][0m Session invalidée après déconnexion                     HTTP 401

[1m── Pages HTML du frontend ──────────────────────────────────────────[0m
  [32m[OK][0m Accueil redirigé vers la connexion                        HTTP 302 → /login
  [32m[OK][0m Page de connexion servie en HTML                           text/html + login-card
  [32m[OK][0m Tableau de bord refusé aux visiteurs                      HTTP 401 + redirection /login
  [32m[OK][0m Tableau de bord rendu avec KPI, série et graphique        text/html + KPI + série trend + Chart.js
  [32m[OK][0m Page des alertes rendue                                    text/html + tableau des alertes
  [32m[OK][0m Détail d'une alerte rendu                                 HTTP 200 + fiche détail
  [32m[OK][0m Balayage de la navigation : aucune page en échec          38 page(s) servies en HTML
  [32m[OK][0m Page achats refusée au rôle Ventes                       HTTP 403
  [32m[OK][0m Page prévisions rendue avec graphique et génération     text/html + série prévu/réel + Chart.js
  [32m[OK][0m Page prévisions refusée au rôle Magasinier              HTTP 403
  [32m[OK][0m Fiche de score fournisseur rendue                          text/html + répartition par critère
  [32m[OK][0m Page simulation what-if rendue                             text/html + formulaire de scénario
  [32m[OK][0m Page simulation refusée au rôle Ventes                   HTTP 403
  [32m[OK][0m Page emplacements rendue avec recherche et pagination      text/html + recherche + pagination + lien API
  [32m[OK][0m Recherche d'un terme absent : état vide explicite         état vide, aucune pagination
  [32m[OK][0m Page contacts refusée au rôle Magasinier                 HTTP 403
  [32m[OK][0m Page contrats fournisseurs refusée au rôle Ventes        HTTP 403

[1m── Jeu de démonstration : contacts, variantes, numéros de série ────[0m
  [32m[OK][0m Contacts : référentiel alimenté                         67 enregistrement(s)
  [32m[OK][0m Variantes produits : référentiel alimenté               21 enregistrement(s)
  [32m[OK][0m Numéros de série : référentiel alimenté               223 enregistrement(s)
  [32m[OK][0m Page contacts : nom du tiers et email affichés            text/html + organisation + adresse
  [32m[OK][0m Page contacts : recherche par nom de tiers                 résultats filtrés
  [32m[OK][0m Page variantes : déclinaisons rattachées au produit parent text/html + SKU de variante + produit parent
  [32m[OK][0m Numéros de série : unités en stock et unités expédiées 223 unité(s) dont 35 expédiée(s)
  [32m[OK][0m Numéros de série en stock : emplacement renseigné       142 unité(s) contrôlée(s)
  [32m[OK][0m Page numéros de série : recherche d'un produit tracé    unités du produit trouvées

[1m── Référentiels : écriture depuis l'écran ──────────────────────────[0m
  [32m[OK][0m Écran contacts : formulaire et actions exposés au rôle qui écrit formulaire complet + client de saisie
  [32m[OK][0m Écran contacts : aucun contrôle d'écriture pour un rôle en lecture seule consultation seule annoncée
  [32m[OK][0m Écran emplacements : formulaire d'écriture pour le responsable stock sélections de relation et cases à cocher
  [32m[OK][0m Client de saisie des référentiels servi en JavaScript    application/javascript
  [32m[OK][0m Création d'une conversion d'unités                       #6
  [32m[OK][0m Écran des conversions : la ligne créée est listée avec ses actions ligne #6 présente
  [32m[OK][0m Modification de la conversion                              facteur 3,5 en base
  [32m[OK][0m Écriture de référentiel refusée au rôle en lecture seule HTTP 403
  [32m[OK][0m Suppression de la conversion                               HTTP 200 puis 404

══════════════════════════════════════════════════════════════════════════════
  [32m✔ TOUS LES TESTS DE BOUT EN BOUT ONT RÉUSSI (99)[0m
  La plateforme répond correctement à travers l'API HTTP.


## 6. OPENAPI (cli/openapi.php --check)

La spécification est générée depuis le routeur réel : 160 chemins,
230 opérations, 18 catégories. Dix opérations n'exigent pas de permission
(authentification, santé, documentation).

```
php cli/openapi.php --check
Contrôle : spécification non vide et cohérente.
code de sortie : 0
```

La sortie JSON complète n'est pas recopiée ici : elle est régénérable à la
demande avec `php cli/openapi.php`.

## 7. PHPUNIT (vendor/bin/phpunit)
PHPUnit 10.5.66 by Sebastian Bergmann and contributors.

Runtime:       PHP 8.3.28
Configuration: C:\wamp64\www\StockMind-AI\phpunit.xml

................................................................. 65 / 87 ( 74%)
......................                                            87 / 87 (100%)

Time: 00:06.556, Memory: 10.00 MB

OK (87 tests, 219 assertions)

## 8. VERIFICATION DES JOURNAUX (storage/logs/application-2026-10-17.log)
Aucune erreur « Class not found », SQL ou variable non définie.
Seules erreurs présentes (tolérées) : 2 x « Écouteur d'événement en échec » (test d'isolation du bus d'événements, type ORDER_CREATED).

--- Sortie brute : grep ERROR/FATAL/CRITICAL ---
{"ts":"2026-10-17 14:12:15","level":"ERROR","message":"Écouteur d'événement en échec","context":{"type":"ORDER_CREATED","error":"Écouteur défaillant simulé"}}
{"ts":"2026-10-17 14:12:15","level":"ERROR","message":"Écouteur d'événement en échec","context":{"type":"ORDER_CREATED","error":"Écouteur défaillant simulé"}}

## 9. REINSTALLATION (cli/install.php --reset)
Base réinitialisée puis re-ensemencée à partir de zéro avant l'exécution des suites.
Schéma : 63 tables, 3 vues analytiques, 129 permissions, 7 rôles, 7 comptes utilisateurs.
Toutes les suites ci-dessus ont été exécutées sur cette base fraîche.

══════════════════════════════════════════════════════════════════
  BILAN : 12/12 smoke-test · 36/36 services · 37 sécurité · 12 perf
          · 99 e2e · openapi OK · 87 tests PHPUnit (219 assertions, 0 ignoré)
          TOUTES LES SUITES SONT VERTES — 2026-10-17
══════════════════════════════════════════════════════════════════

## 10. SCRIPTS SQL LIVRABLES (lot 4) — 2026-10-17

### Génération
Commande : `php cli/export-sql.php`
Sortie :
  Nettoyage effectué : comptes de test, audit orphelin, sécurité, une seule génération.
  2 transferts + lignes d'exemple insérés.
  2 simulations d'exemple insérées.
  5 codes-barres d'exemple insérés.
  Écrit : database/stockmind_ai_demo.sql
  Écrit : database/stockmind_ai_production.sql
  ✔ Aucun artefact de test résiduel dans les deux scripts.

### Import sur un MySQL 8 vide (8.4.7) — sortie mysql, code retour 0
```
$ mysql -u root -e "CREATE DATABASE sm_demo_check ..."
$ mysql -u root sm_demo_check < database/stockmind_ai_demo.sql
EXIT:0
$ mysql -u root -e "CREATE DATABASE sm_prod_check ..."
$ mysql -u root sm_prod_check < database/stockmind_ai_production.sql
EXIT:0
```

### Contenu vérifié
```
sm_demo_check : users=7  products=66  transfers=2  transfer_lines=3  simulations=2
                product_barcodes=5  demand_forecasts=117  user_roles=8  events=558
sm_prod_check : users=1  products=0  transfers=0  simulations=0  product_barcodes=0
                demand_forecasts=0  settings=30  roles=7  permissions=129
PROD_ADMIN : id=1 admin admin@stockmind.local must_change_pwd=1
FK : 133 contraintes par base, vérification intacte (SET FOREIGN_KEY_CHECKS=1)
```

### smoke-test sur chaque base importée (`php tmp-run-smoke.php <base>`)
```
base « sm_demo_check » : ✔ Tous les contrôles réussis (12/12).   [17/10/2026]
base « sm_prod_check »  : ✔ Tous les contrôles réussis (12/12).   [17/10/2026]
```

### e2e sur l'état démonstration (base identique au script livré)
```
✔ TOUS LES TESTS DE BOUT EN BOUT ONT RÉUSSI (99)
transfers=2  transfer_lines=3  simulations=2  product_barcodes=5  users=7
```

## 11. ÉCRANS RETOURS CLIENTS ET WMS DÉTAILLÉ (lot 3) — 2026-10-18

Nouveaux écrans : `GET /returns` (returns.view) et `GET /tasks` (wms.view).
Les actions sont des POST API (CSRF + RBAC) déclenchés par
`public/assets/js/ui/returns.js` et `public/assets/js/ui/wms-tasks.js`.

### Suites complètes (après livraison des écrans)
```
php cli/smoke-test.php     : ✔ 12/12
php cli/test-services.php  : ✔ 36/36 (base de démonstration intacte)
php cli/test-security.php  : ✔ 37 vérifications
php cli/test-perf.php      : ✔ 12 vérifications
php cli/openapi.php --check: ✔ spécification non vide et cohérente
vendor/bin/phpunit         : ✔ 87 tests, 219 assertions
php cli/e2e.php            : ✔ 105/105
```

### Contrôles E2E ajoutés (section « Écrans retours clients et tâches WMS détaillées »)
```
[OK] Page retours clients rendue (liste + modale de détail)   text/html + liste + modale + jeton CSRF
[OK] API détail retour : en-tête et lignes exposés à la modale en-tête + lignes
[OK] Page retours : transitions conditionnées par le rôle     réception affichée, traitement masqué
[OK] Page retours refusée au rôle Achats                      HTTP 403
[OK] Page tâches WMS détaillée rendue (blocs + actions)       text/html + blocs de tâches + actions + jeton CSRF
[OK] Page tâches WMS refusée au rôle Achats                   HTTP 403
```

### Rendu navigateur / HTTP vérifié manuellement (admin, 17/10 démo)
```
/returns : HTTP 200 — 25 lignes, indicateurs (en attente / reçus / traités / valeur déclarée),
           modale #modal-retour, jeton CSRF, filtres statut + motif + recherche.
/tasks   : HTTP 200 — 4 blocs de tâches (2 PUTAWAY PENDING avec bouton « Démarrer »,
           2 PICK COMPLETED), lignes affichées avec quantités et emplacements, jeton CSRF.
Note : le wrapper temporaire `tmp-run-smoke.php` utilisé pour la preuve du lot 4 a été supprimé
après enregistrement des résultats ci-dessus (§ 10).
```

## 12. TABLEAUX DE BORD PAR RÔLE, MATRICE ET SOCLE (lot 5) — 2026-10-21

### Suites complètes (après livraison)
```
php cli/smoke-test.php      : ✔ 12/12
php cli/test-services.php   : ✔ 36/36 (base de démonstration intacte)
php cli/test-security.php   : ✔ 37 vérifications
php cli/test-perf.php       : ✔ 12 vérifications
php cli/openapi.php --check : ✔ spécification non vide et cohérente
vendor/bin/phpunit          : ✔ 87 tests, 219 assertions
php cli/e2e.php             : ✔ 118/118
```

### Contrôles E2E ajoutés (section « Tableaux de bord par rôle et matrice des permissions »)
```
[OK] Tableau de bord rendu : /dashboard/stock                text/html + KPI + alertes prioritaires
[OK] Tableau de bord rendu : /dashboard/purchases            text/html + KPI + alertes prioritaires
[OK] Tableau de bord rendu : /dashboard/sales                text/html + KPI + alertes prioritaires
[OK] Tableau de bord rendu : /dashboard/analytics            text/html + KPI + alertes prioritaires
[OK] Tableau de bord stocks refusé aux visiteurs             HTTP 401
[OK] Tableau de bord achats refusé au rôle Ventes            HTTP 403
[OK] Tableau de bord ventes refusé au rôle Achats            HTTP 403
[OK] Tableau de bord analytique refusé au rôle Magasinier    HTTP 403
[OK] Matrice des rôles rendue                                text/html + matrice + jeton CSRF
[OK] Matrice des rôles refusée au rôle Ventes                HTTP 403
[OK] API matrice : rôles, arbre et liens exposés             7 rôle(s) et arbre de permissions
[OK] Permissions du rôle ADMIN non modifiables               HTTP 409
[OK] API matrice refusée au rôle Ventes                      HTTP 403
[OK] Balayage de la navigation : aucune page en échec        43 page(s) servies en HTML
```

### Rendu et données réelles (jeu de démonstration, admin)
```
/dashboard/stock     HTTP 200 — Valeur du stock 711 988,08 € · 4 réf. sous seuil · 3 ruptures ·
                     23 surstocks · 4 tâches WMS en attente ; 5 alertes ; 6 références à risque ;
                     2 types de tâches WMS.
/dashboard/purchases HTTP 200 — 211 commandes ouvertes · 2 928 492,48 € engagés · 40 en retard ;
                     4 alertes ; 8 commandes en retard ; 10 fournisseurs scorés.
/dashboard/sales     HTTP 200 — CA 30 j 397 757,31 € · marge 123 297,34 € · panier 3 260,31 € ;
                     5 alertes ; 10 clients ; 6 statuts.
/dashboard/analytics HTTP 200 — rotation 0,56× · couverture 160 j · taux de rupture 10,0 % ;
                     5 alertes ; 8 anomalies ; 8 recommandations.
/roles               HTTP 200 — 129 permissions × 7 rôles (905 cases), 27 modules,
                     6 boutons d'enregistrement (ADMIN exclu).
```
Les valeurs sont celles du jeu de démonstration au moment du contrôle (elles
évoluent avec les exécutions de tests).

### Enregistrement des permissions (écriture réelle, non destructive)
```
Connexion admin                                   : HTTP 200
GET /roles                                        : HTTP 200, jeton CSRF présent
GET /api/admin/roles/matrix                        : 7 rôles, ANALYST = 37 permissions
PUT /api/admin/roles/7/permissions (mêmes codes)   : HTTP 200 — « Permissions du rôle mises à jour. »
GET /api/admin/roles/matrix après enregistrement   : 37 permissions (aucune dérive)
```

### Préparation production (cli/prepare_production.php)
```
php cli/prepare_production.php                    : simulation, aucune écriture
php cli/prepare_production.php --force            : appliqué
  admin : must_change_pwd=1, rôle unique ADMIN, email admin@example.com
  comptes de démonstration actifs : 0 (6 désactivés)
  audit_log « PRODUCTION_PREPARE » : 1 entrée
  connexion avec le mot de passe provisoire : HTTP 200
php cli/install.php --reset                       : base de démonstration restaurée pour les tests
```

### Installateur sur base vierge
```
Base absente (SHOW DATABASES : information_schema, mysql, performance_schema, sys, test)
php cli/install.php --reset : ✔ base créée (utf8mb4_unicode_ci), schéma appliqué,
                              seeders exécutés — 7 utilisateurs, 129 permissions,
                              230 numéros de série, 14 anomalies.
```

### Livrable
```
php cli/package.php          : 262 fichiers, 1,1 Mo → dist/stockmind-ai.zip
php cli/package.php --check  : 262 entrées · entrées interdites : 0 · fichiers obligatoires absents : 0
Contenu vérifié : .env absent, vendor/ absent, dist/ absent, storage/logs vide,
                  .env.example et .env.production.example présents,
                  database/schema.sql + dumps demo/production présents.
```

## 13. CAMPAGNE DE VÉRIFICATION FINALE — 2026-10-22

> Campagne conservée pour l’historique (MariaDB). L’état final, les scripts SQL
> et la campagne MySQL 8 sont consignés au § 14.

Environnement : PHP 8.3.28, MariaDB 11.4.9 (port 3307), serveur PHP intégré
`php -S 127.0.0.1:8080 -t public cli/dev-server.php`. Base `stockmind_ai`
recréée par `php cli/install.php --reset` (63 tables, 129 permissions,
7 utilisateurs).

```
php cli/smoke-test.php        ✔ 12/12 — 63 tables, 3 vues, 129 permissions, 7 comptes
php cli/test-services.php     ✔ 36/36 — écritures annulées, base intacte
php cli/test-security.php     ✔ 37 vérifications
php cli/test-perf.php         ✔ 12 vérifications
php cli/openapi.php --check   ✔ 160 chemins, 230 opérations, spécification cohérente
vendor/bin/phpunit            ✔ 87 tests, 219 assertions
php cli/e2e.php               ✔ 118/118
```

### Installation sur base absente

`DROP DATABASE stockmind_ai` puis `php cli/install.php --reset` :

```
▸ Création de la base « stockmind_ai »            [OK] OK (52 ms)
▸ Application du schéma (database/schema.sql)     [OK] 63 (743 ms)
INSTALLATION TERMINÉE
```

La connexion de création n'exige plus la base, et la base est créée en
`utf8mb4_unicode_ci` puis les tables en `utf8mb4_0900_ai_ci` (acceptée par
MariaDB 11.4.9).

### Préparation production

```
php cli/prepare_production.php          → simulation, aucune écriture
php cli/prepare_production.php --force  → admin réinitialisé, 6 comptes démo désactivés
```

Contrôles HTTP après application : connexion `admin` → 200 ; `GET /api/dashboard`
→ 409 `PASSWORD_CHANGE_REQUIRED` ; `GET /dashboard` → 302 vers
`/settings/password`. Jeu de démonstration restauré ensuite par
`php cli/install.php --reset`.

### Cloisonnement RBAC (échantillon)

```
commercial  /dashboard/purchases   403      achats     /dashboard/purchases 200
achats      /dashboard/sales       403      commercial /dashboard/sales     200
magasinier  /dashboard/analytics   403      analyste   /dashboard/analytics 200
commercial  /roles                 403      admin      /roles               200
achats      /tasks                 403      magasinier /tasks               200
achats      /returns               403      analyste   /forecasts           200
commercial  /ai/simulations        403      analyste   /ai/simulations      200
magasinier  /anomalies             403      admin      /anomalies           200
```

Les 34 écrans principaux (tableaux de bord, administration, flux, référentiels,
IA, documents, calendrier) répondent 200 pour ADMIN ; sans session, ils
répondent 401.

### Livrable

```
php cli/package.php          → 262 fichiers, 1,1 Mo → dist/stockmind-ai.zip
php cli/package.php --check  → 264 entrées · entrées interdites : 0
                               fichiers obligatoires absents : 0
```

Correctif : `--check` signalait `storage/logs/` et `storage/backups/` comme
entrées interdites, alors que l'archive les ajoute volontairement vides. Les
motifs d'exclusion exigent désormais du contenu (`^storage/logs/.+`) et ne
confondent plus le répertoire avec ses fichiers.

### Interface

`app/views/ai/simulations.php` utilisait une copie inline du script de thème ;
elle est remplacée par `partials/theme.php`, comme `/dashboard/*` et
`/anomalies`. Les vues historiques conservent leur script inline équivalent.

## 14. CAMPAGNE FINALE SUR MySQL 8 — 24/10/2026

Environnement : PHP 8.3.28 · **MySQL 8.4.7** (instance isolée, port 3310) ·
serveur PHP intégré `http://127.0.0.1:8081` (`php -S … cli/dev-server.php`).
Aucune base MariaDB n'est utilisée dans cette campagne : les deux scripts
livrables ont été importés dans des bases **vides** créées pour l'occasion.

### Import des scripts sur bases vides

```text
$ mysql -h 127.0.0.1 -P 3310 -u root -e "SELECT VERSION()"
8.4.7

$ mysql -e "DROP DATABASE ...; CREATE DATABASE ..."
CREATE_EXIT=0

$ mysql sm_final_demo < database/stockmind_ai_demo.sql
DEMO_IMPORT_EXIT=0

$ mysql sm_final_prod < database/stockmind_ai_production.sql
PROD_IMPORT_EXIT=0
```

Les deux imports se terminent par `EXIT=0`. Le script de production ne contient
aucune marque ni catégorie (`brands=0`, `categories=0`), un seul compte
administrateur générique et aucun produit, client, transfert ou simulation.

### Contenu après import

```text
--- Contenu demo
+-------+----------+--------+------------+-----------+-------------+----------+-----------+--------+
| users | products | brands | categories | transfers | simulations | barcodes | forecasts | events |
+-------+----------+--------+------------+-----------+-------------+----------+-----------+--------+
|     7 |       66 |     12 |         19 |         2 |           3 |        5 |       184 |    865 |
+-------+----------+--------+------------+-----------+-------------+----------+-----------+--------+
--- Contenu production
+-------+----------+--------+------------+-----------+-------------+----------+-------+-------+
| users | products | brands | categories | transfers | simulations | settings | roles | perms |
+-------+----------+--------+------------+-----------+-------------+----------+-------+-------+
|     1 |        0 |      0 |          0 |         0 |           0 |       30 |     7 |   129 |
+-------+----------+--------+------------+-----------+-------------+----------+-------+-------+
+----+----------+----------------+----------------+------------------------------+-----------------+-----------+
| id | username | first_name     | last_name      | email                        | must_change_pwd | is_active |
+----+----------+----------------+----------------+------------------------------+-----------------+-----------+
|  1 | admin    | Administrateur | Administrateur | a-renseigner@example.invalid |               1 |         1 |
+----+----------+----------------+----------------+------------------------------+-----------------+-----------+
```

### Smoke-test sur chaque base importée

```text
$ STOCKMIND_ENV_FILE=…/env.final_demo php cli/smoke-test.php

╔══════════════════════════════════════════════════════════════╗
║   STOCKMIND AI — DIAGNOSTIC DU SOCLE APPLICATIF              ║
╚══════════════════════════════════════════════════════════════╝

  [OK]   Version de PHP >= 8.1                      PHP 8.3.28
  [OK]   Extensions PHP requises                    pdo, pdo_mysql, json, mbstring, curl, openssl
  [OK]   Configuration chargée (.env)              Application : StockMind AI
  [OK]   Connexion MySQL                            MySQL 8.4.7 — base « sm_final_demo »
  [OK]   Schéma de base de données                63 tables
  [OK]   Vues analytiques                           3 vues
  [OK]   Référentiel des permissions              129 permissions
  [OK]   Comptes utilisateurs                       7 utilisateurs
  [OK]   Moteur RBAC                                7 rôles, 26 modules de permissions
  [OK]   Catalogue événementiel                   73 types d'événements
  [OK]   Couche IA                                  Clé Gemini absente — copilote en mode dégradé (fonctions analytiques locales actives)
  [OK]   Dossier de journalisation accessible en écriture storage/logs

✔ Tous les contrôles réussis (12/12).
  La plateforme est prête : ouvrez http://127.0.0.1:8081

DEMO_SMOKE_EXIT=0

$ STOCKMIND_ENV_FILE=…/env.final_prod php cli/smoke-test.php

╔══════════════════════════════════════════════════════════════╗
║   STOCKMIND AI — DIAGNOSTIC DU SOCLE APPLICATIF              ║
╚══════════════════════════════════════════════════════════════╝

  [OK]   Version de PHP >= 8.1                      PHP 8.3.28
  [OK]   Extensions PHP requises                    pdo, pdo_mysql, json, mbstring, curl, openssl
  [OK]   Configuration chargée (.env)              Application : StockMind AI
  [OK]   Connexion MySQL                            MySQL 8.4.7 — base « sm_final_prod »
  [OK]   Schéma de base de données                63 tables
  [OK]   Vues analytiques                           3 vues
  [OK]   Référentiel des permissions              129 permissions
  [OK]   Comptes utilisateurs                       1 utilisateurs
  [OK]   Moteur RBAC                                7 rôles, 26 modules de permissions
  [OK]   Catalogue événementiel                   73 types d'événements
  [OK]   Couche IA                                  Clé Gemini absente — copilote en mode dégradé (fonctions analytiques locales actives)
  [OK]   Dossier de journalisation accessible en écriture storage/logs

✔ Tous les contrôles réussis (12/12).
  La plateforme est prête : ouvrez http://127.0.0.1:8082

PROD_SMOKE_EXIT=0
```

### Suites complètes sur la base de démonstration importée

Base `sm_final_demo` recréée par import du script livré, puis suites exécutées
sans autre seed :

```text
php cli/test-services.php

══════════════════════════════════════════════════════════════════════════════
  ✔ TOUS LES TESTS RÉUSSIS (36/36)
  La base de démonstration est restée intacte : chaque test transactionnel a été annulé.

vendor/bin/phpunit
......................                                            87 / 87 (100%)

Time: 00:00.717, Memory: 10.00 MB

OK (87 tests, 220 assertions)

php cli/e2e.php http://127.0.0.1:8081

══════════════════════════════════════════════════════════════════════════════
  [32m✔ TOUS LES TESTS DE BOUT EN BOUT ONT RÉUSSI (136)[0m
  La plateforme répond correctement à travers l'API HTTP.

php cli/test-security.php http://127.0.0.1:8081

══════════════════════════════════════════════════════════════════════════════
  [32m✔ SÉCURITÉ ET ROBUSTESSE CONFORMES (37 vérifications)[0m

php cli/test-perf.php http://127.0.0.1:8081

══════════════════════════════════════════════════════════════════════════════
  [32m✔ TESTS DE PERFORMANCE CONFORMES (12 vérifications)[0m

php cli/screens.php http://127.0.0.1:8081
Écrans balayés            : 63
Visiteurs anonymes en 401 : 63/63
Rendu ADMIN en 200        : 63/63
Refus 403 par rôle        : 47
✔ Tous les écrans respectent le contrat d'accès et de rendu.

php cli/openapi.php --check
}
Contrôle : spécification non vide et cohérente.
```

Le tableau final des 63 écrans (route, permission, rôles testés, vérifié) est
dans [STATE.md](STATE.md) ; il est produit par `php cli/screens.php <url> --table`.

### Archive livrable

```text
Archive créée : C:\wamp64\www\StockMind-AI\dist\stockmind-ai.zip
  259 fichier(s), 1.2 Mo
  Vérification : php cli/package.php --check
PACKAGE_EXIT=0
Archive : C:\wamp64\www\StockMind-AI\dist\stockmind-ai.zip
  261 entrée(s), 1.2 Mo
  Entrées interdites : 0
  Fichiers racine hors liste autorisée (archive) : 0
  Dossiers scratch/ ou tmp/ (archive) : 0
  Fichiers racine hors liste autorisée (projet) : 0
  Dossiers scratch/ ou tmp/ (projet) : 0
  Fichiers obligatoires absents : 0
CHECK_EXIT=0
```

### Conclusion SGBD

- **MySQL 8.4.7** : import des deux scripts, smoke-test 12/12 sur chaque base,
  puis toutes les suites vertes sur la base de démonstration importée.
- **MariaDB 11.4.9** : campagne antérieure (voir § 13) ; le schéma et les scripts
  restent compatibles, les collations utilisées existent sur les deux serveurs.
- Aucun écart entre les deux SGBD n'a été observé sur les contrôles fonctionnels.

---

## 15. CAMPAGNE DE LIVRAISON FINALE — 11 NOVEMBRE 2026

Campagne finale d'acceptation et de remise au client sur **MySQL 8.4.7** (port 3306) et **PHP 8.3.28**.

### 15.1 Importation des deux scripts SQL sur bases vierges

```text
DROP DATABASE IF EXISTS sm_prod_check;
CREATE DATABASE sm_prod_check CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
mysql -h 127.0.0.1 -P 3306 -u root sm_prod_check < database/stockmind_ai_production.sql
-> Import terminé sans erreur (code 0).

DROP DATABASE IF EXISTS sm_demo_check;
CREATE DATABASE sm_demo_check CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
mysql -h 127.0.0.1 -P 3306 -u root sm_demo_check < database/stockmind_ai_demo.sql
-> Import terminé sans erreur (code 0).
```

### 15.2 Smoke test sur la base de production (sm_prod_check)

```text
$ STOCKMIND_ENV_FILE=…/stockmind_env_prod.env php cli/smoke-test.php

╔══════════════════════════════════════════════════════════════╗
║   STOCKMIND AI — DIAGNOSTIC DU SOCLE APPLICATIF              ║
╚══════════════════════════════════════════════════════════════╝

  [OK]   Version de PHP >= 8.1                      PHP 8.3.28
  [OK]   Extensions PHP requises                    pdo, pdo_mysql, json, mbstring, curl, openssl
  [OK]   Configuration chargée (.env)              Application : StockMind AI
  [OK]   Connexion MySQL                            MySQL 8.4.7 — base « sm_prod_check »
  [OK]   Schéma de base de données                63 tables
  [OK]   Vues analytiques                           3 vues
  [OK]   Référentiel des permissions              129 permissions
  [OK]   Comptes utilisateurs                       1 utilisateurs
  [OK]   Moteur RBAC                                7 rôles, 26 modules de permissions
  [OK]   Catalogue événementiel                   73 types d'événements
  [OK]   Couche IA                                  Clé Gemini absente — copilote en mode dégradé (fonctions analytiques locales actives)
  [OK]   Dossier de journalisation accessible en écriture storage/logs

✔ Tous les contrôles réussis (12/12).
```

### 15.3 Smoke test sur la base de démonstration (sm_demo_check)

```text
$ STOCKMIND_ENV_FILE=…/stockmind_env_demo.env php cli/smoke-test.php

╔══════════════════════════════════════════════════════════════╗
║   STOCKMIND AI — DIAGNOSTIC DU SOCLE APPLICATIF              ║
╚══════════════════════════════════════════════════════════════╝

  [OK]   Version de PHP >= 8.1                      PHP 8.3.28
  [OK]   Extensions PHP requises                    pdo, pdo_mysql, json, mbstring, curl, openssl
  [OK]   Configuration chargée (.env)              Application : StockMind AI
  [OK]   Connexion MySQL                            MySQL 8.4.7 — base « sm_demo_check »
  [OK]   Schéma de base de données                63 tables
  [OK]   Vues analytiques                           3 vues
  [OK]   Référentiel des permissions              129 permissions
  [OK]   Comptes utilisateurs                       7 utilisateurs
  [OK]   Moteur RBAC                                7 rôles, 26 modules de permissions
  [OK]   Catalogue événementiel                   73 types d'événements
  [OK]   Couche IA                                  Clé Gemini absente — copilote en mode dégradé (fonctions analytiques locales actives)
  [OK]   Dossier de journalisation accessible en écriture storage/logs

✔ Tous les contrôles réussis (12/12).
```

### 15.4 Services métier (cli/test-services.php)

```text
$ php cli/test-services.php

══════════════════════════════════════════════════════════════════════════════
  STOCKMIND AI — TEST D'INTÉGRATION DES SERVICES MÉTIER
══════════════════════════════════════════════════════════════════════════════

Contexte : produit #46 (357,7 disponibles), entrepôt #3, emplacement #333, lot aucun

── STOCK ─────────────────────────────────────────────────────────────
  Lecture de la disponibilité consolidée·········· [OK] 3 entrepôt(s), 3 emplacement(s), 0 lot(s) (45 ms)
  Mouvement d'entrée et d'équilibre des quantités····· [OK] transaction annulée, aucune donnée altérée (55 ms)
  Refus d'une sortie supérieure au stock disponible····· [OK] Protection active (6 ms)
  Ajustement sans motif refusé··············· [OK] Motif obligatoire appliqué (422) (0 ms)
  Réservation puis libération de stock··········· [OK] transaction annulée, aucune donnée altérée (16 ms)
  Blocage puis déblocage qualité·············· [OK] transaction annulée, aucune donnée altérée (13 ms)
  Transaction atomique : échec sans impact sur le stock··· [OK] Rollback correct (9 ms)
  Traçabilité complète d'un mouvement généré······ [OK] Mouvement MV-261111-00C29648 entièrement traçable (8 ms)

── WMS ───────────────────────────────────────────────────────────────
  Allocation FEFO respectant les dates d'expiration····· [OK] Aucun stock allouable (comportement valide) (27 ms)
  File de tâches d'entrepôt et indicateurs········· [OK] 0 tâche(s), 0 en attente, 0 en cours (44 ms)
  Besoins de réapprovisionnement de la zone de prélèvement [OK] 25 référence(s) à réapprovisionner (3 ms)
  Détection des opportunités de cross-docking······· [OK] 0 opportunité(s) détectée(s) (6 ms)

── ACHATS ────────────────────────────────────────────────────────────
  Cycle commande fournisseur : création puis approbation·· [OK] transaction annulée, aucune donnée altérée (69 ms)
  Réception avec écart qualité et mise en stock······ [OK] transaction annulée, aucune donnée altérée (43 ms)
  Scoring fournisseur et explication············· [OK] Score 88.87/100, risque LOW (23 ms)

── VENTES ────────────────────────────────────────────────────────────
  Commande client avec vérification de disponibilité···· [OK] transaction annulée, aucune donnée altérée (60 ms)
  Réservation effective puis expédition générant les mouvements [OK] transaction annulée, aucune donnée altérée (62 ms)
  Retour client : réception puis traitement avec remise en stock [OK] transaction annulée, aucune donnée altérée (24 ms)

── ANALYTIQUE & IA ───────────────────────────────────────────────────
  Indicateurs clés de performance·············· [OK] valeur 768 358,65 € · CA 30j 439 884,88 € · service 89,4 % (105 ms)
  Classification ABC / XYZ et stratégies·········· [OK] 66 références, 6 combinaisons ABC/XYZ (86 ms)
  Analyse du risque de rupture avec justification······ [OK] 10 référence(s) analysée(s) (12 ms)
  Analyse du surstock et du capital immobilisé······· [OK] 10 référence(s), 176 121,71 € immobilisés (12 ms)
  Prévision de demande (modèle local)··········· [OK] 4 projection(s), confiance 30,0 % (55 ms)
  Détection d'anomalies statistiques············ [OK] 2 anomalie(s) détectée(s) (9 ms)
  Génération de recommandations explicables········ [OK] 33 recommandation(s) (REORDER:15, DISCOUNT_SLOW_MOVER:10, TRANSFER_STOCK:4) (37 ms)
  Simulation what-if : hausse de la demande de 20 %····· [OK] ruptures 3 → 3, risque 6.3% (10 ms)
  Simulation what-if : retard fournisseur de 50 %······ [OK] ruptures 3 → 3 (14 ms)
  Recherche documentaire (RAG)················ [OK] 1 document(s) (80 ms)
  Détection d'intention du copilote············· [OK] 5 question(s) correctement classée(s) (0 ms)
  Copilote : réponse complète en mode local (sans clé API) [OK] transaction annulée, aucune donnée altérée (76 ms)
  Moteur d'alertes : analyse complète············ [OK] 325 alerte(s) sur 9 règles (613 ms)
  Bus d'événements : catalogue et persistance······· [OK] transaction annulée, aucune donnée altérée (5 ms)
  Sécurité RBAC : permissions du rôle ADMIN········ [OK] 129/129 permissions (2 ms)
  Sécurité RBAC : cloisonnement des rôles········· [OK] Aucune permission d'administration accordée au magasinier (1 ms)
  Audit : journalisation d'une action············ [OK] transaction annulée, aucune donnée altérée (3 ms)
  Vues analytiques SQL opérationnelles··········· [OK] 136 lignes de disponibilité, 32 lots suivis, 12 fournisseurs (10 ms)

══════════════════════════════════════════════════════════════════════════════
  ✔ TOUS LES TESTS RÉUSSIS (36/36)
  La base de démonstration est restée intacte : chaque test transactionnel a été annulé.
```

### 15.5 Tests unitaires et d'intégration (PHPUnit)

```text
$ php vendor/phpunit/phpunit/phpunit

PHPUnit 10.5.66 by Sebastian Bergmann and contributors.

Runtime:       PHP 8.3.28
Configuration: C:\wamp64\www\StockMind-AI\phpunit.xml

................................................................. 65 / 87 ( 74%)
......................                                            87 / 87 (100%)

Time: 00:13.907, Memory: 10.00 MB

OK (87 tests, 220 assertions)
```

### 15.6 Tests de bout en bout (cli/e2e.php)

```text
$ php cli/e2e.php http://localhost/StockMind-AI/public

══════════════════════════════════════════════════════════════════════════════
  ✔ TOUS LES TESTS DE BOUT EN BOUT ONT RÉUSSI (141)
  La plateforme répond correctement à travers l'API HTTP.
```

### 15.7 Tests de sécurité et de robustesse (cli/test-security.php)

```text
$ php cli/test-security.php http://127.0.0.1:8081

══════════════════════════════════════════════════════════════════════════════
  STOCKMIND AI — TESTS DE SÉCURITÉ ET DE ROBUSTESSE
  Cible : http://127.0.0.1:8081
══════════════════════════════════════════════════════════════════════════════

── Authentification ────────────────────────────────────────────
  [OK] API accessible                                           HTTP 200
  [OK] Routes protégées refusent les visiteurs (401)          8 route(s)
  [OK] Connexion refusée avec un mot de passe erroné          HTTP 401
  [OK] Aucune information sur le compte dans le refus           
  [OK] Session administrative établie                          

── Permissions RBAC ────────────────────────────────────────────
  [OK] ANALYST refusé sur GET /api/admin/users                 HTTP 403
  [OK] SALES refusé sur GET /api/admin/settings                HTTP 403
  [OK] ANALYST refusé sur POST /api/stock/adjust               HTTP 403
  [OK] SALES refusé sur PUT /api/catalog/products/1            HTTP 403
  [OK] SALES refusé sur DELETE /api/catalog/products/1         HTTP 403

── Anti force brute ────────────────────────────────────────────
  [OK] Tentatives répétées refusées (au moins une réponse de verrouillage) séquence : 401
  [OK] Compte verrouillé même avec le bon mot de passe        HTTP 401 — Compte temporairement verrouillé. Réessayez dans 15 minute
  [OK] Compte de test supprimé après le test                  HTTP 404

── CSRF et origine des requêtes ────────────────────────────────
  [OK] Mutation avec origine étrangère refusée (403)         HTTP 403
  [OK] Écriture stock avec origine étrangère refusée (403)  HTTP 403

── Injections SQL ──────────────────────────────────────────────
  [OK] Recherches injectées : aucun 500 ni fuite               4 payloads
  [OK] Table utilisateurs intacte après injections             HTTP 200

── Cross-site scripting (XSS) ──────────────────────────────────
  [OK] Recherche XSS échappée dans la page produits           HTTP 200 — chaîne échappée détectée
  [OK] Balise XSS non reflétée brute                          HTTP 200

── Fuites de données ───────────────────────────────────────────
  [OK] Aucun hash ni clé API dans les réponses admin          5 route(s)

── En-têtes de sécurité ────────────────────────────────────────
  [OK] En-têtes de sécurité présents sur l'API              5 en-tête(s)
  [OK] CSP : les scripts de la page portent un nonce            nonce de 22 caractères
  [OK] CSP : script-src limite à 'self' + nonce, object-src interdit aucun 'unsafe-inline' sur script-src
  [OK] Cookie de session HttpOnly et SameSite=Lax               vérifié à la connexion
  [OK] Page de connexion : en-têtes de sécurité présents    HTTP 200

── CSRF sur les mutations d'API ────────────────────────────────
  [OK] Mutation d'API sans en-tête ni jeton refusée (419)     HTTP 419 — CSRF_INVALID
  [OK] Mutation d'API avec en-tête X-Requested-With acceptée  HTTP 422

── Politique de mot de passe et changement obligatoire ─────────
  [OK] Mot de passe trop faible refusé (422)                   HTTP 422 — Les données fournies sont invalides.
  [OK] Mot de passe contenant l'identifiant refusé (422)       HTTP 422
  [OK] Mot de passe inchangé après les refus                  HTTP 200
  [OK] Compte créé : connexion acceptée                      HTTP 200
  [OK] Accès bloqué tant que le mot de passe provisoire n'est pas changé (409) HTTP 409 — PASSWORD_CHANGE_REQUIRED
  [OK] Changement de mot de passe autorisé pendant le blocage  HTTP 200
  [OK] Accès rétabli après le changement de mot de passe     HTTP 200

── Robustesse (entrées malformées) ─────────────────────────────
  [OK] Aucune erreur serveur (500) sur 15 entrées malformées  toutes en 4xx ou 2xx
  [OK] Pagination bornée (per_page ≤ 200)                    per_page=200

── Traçabilité ─────────────────────────────────────────────────
  [OK] Journal d'audit alimenté par les connexions             22 entrée(s) login sur 50

══════════════════════════════════════════════════════════════════════════════
  ✔ SÉCURITÉ ET ROBUSTESSE CONFORMES (37 vérifications)
```

### 15.8 Tests de performance (cli/test-perf.php)

```text
$ php cli/test-perf.php http://127.0.0.1:8081

══════════════════════════════════════════════════════════════════════════════
  STOCKMIND AI — TESTS DE PERFORMANCE
  Cible : http://127.0.0.1:8081
══════════════════════════════════════════════════════════════════════════════
  [OK] API accessible                                           HTTP 200

── Temps de réponse (endpoints critiques) ──────────────────────
  [OK] GET /api/dashboard                                       HTTP 200 - 174ms (max 1000ms)
  [OK] GET /api/catalog/products?per_page=25                    HTTP 200 - 13ms (max 1000ms)
  [OK] GET /api/stock/items?per_page=25                         HTTP 200 - 40ms (max 1000ms)
  [OK] GET /api/stock/movements?per_page=25                     HTTP 200 - 36ms (max 1000ms)
  [OK] GET /api/sales/orders?per_page=25                        HTTP 200 - 40ms (max 1000ms)
  [OK] GET /api/purchasing/orders?per_page=25                   HTTP 200 - 28ms (max 1000ms)
  [OK] GET /api/alerts?per_page=25                              HTTP 200 - 39ms (max 1000ms)
  [OK] GET /api/admin/users?per_page=25                         HTTP 200 - 17ms (max 1000ms)
  [OK] GET /api/analytics/kpis                                  HTTP 200 - 112ms (max 1500ms)

── Stabilité (requêtes consécutives) ───────────────────────────
  [OK] 10 requêtes consécutives /api/catalog/products         toutes HTTP 200

── Pagination bornée ───────────────────────────────────────────
  [OK] per_page borné (≤ 200)                                per_page=200

══════════════════════════════════════════════════════════════════════════════
  ✔ TESTS DE PERFORMANCE CONFORMES (12 vérifications)
```

### 15.9 Balayage des 63 écrans (cli/screens.php)

```text
$ php cli/screens.php http://127.0.0.1:8081

══════════════════════════════════════════════════════════════════════════════
  STOCKMIND AI — BALAYAGE DES ÉCRANS HTML
  Cible : http://127.0.0.1:8081
══════════════════════════════════════════════════════════════════════════════

  Écrans balayés            : 63
  Visiteurs anonymes en 401 : 63/63
  Rendu ADMIN en 200        : 63/63
  Refus 403 par rôle        : 47

  ✔ Tous les écrans respectent le contrat d'accès et de rendu.
```

### 15.10 Spécification OpenAPI (cli/openapi.php --check)

```text
$ php cli/openapi.php --check
Contrôle : spécification non vide et cohérente.
```

### 15.11 Contrôle renforcé du livrable (cli/package.php --check)

```text
$ php cli/package.php --check

Archive : C:\wamp64\www\StockMind-AI\dist\stockmind-ai.zip
  260 entrée(s), 1.2 Mo
  Entrées interdites (archive) : 0
  Fichiers cli/ hors liste blanche (archive) : 0
  Fichiers docs/ hors liste blanche (archive) : 0
  Cookies résiduels (archive) : 0
  Fichiers racine hors liste autorisée (archive) : 0
  Dossiers scratch/ ou tmp/ (archive) : 0
  Fichiers racine hors liste autorisée (projet) : 0
  Dossiers scratch/ ou tmp/ (projet) : 0
  Fichiers cli/ hors liste blanche (projet) : 0
  Fichiers docs/ hors liste blanche (projet) : 0
  Fichiers dans storage/tmp (projet) : 0
  Fichiers obligatoires absents : 0
  ✔ Archive et espace de travail strictement conformes.
```


