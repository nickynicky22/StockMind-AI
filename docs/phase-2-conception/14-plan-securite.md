# 14. Plan de sécurité préliminaire

## 14.1 Données sensibles

| Donnée | Sensibilité | Mesure |
| --- | --- | --- |
| Mots de passe | Critique | Hachage `password_hash`, jamais affiché |
| Sessions | Critique | Cookie `HttpOnly`, `SameSite=Lax`, révocation |
| Données clients | Personnelles | Accès par permission, audit |
| Données fournisseurs | Commerciales | Accès par permission |
| Prix et marges | Commerciales | Accès par permission |
| Journal d'audit | Sensible | Lecture réservée, pas de suppression |
| Clé Gemini | Critique | Variable d'environnement, jamais en base ni en réponse |
| Sauvegardes | Critique | Hors racine web, accès restreint |

## 14.2 Actifs à protéger

1. L'intégrité du stock et des mouvements.
2. La confidentialité des données personnelles et commerciales.
3. La disponibilité du service.
4. La traçabilité des actions.
5. Les secrets d'exploitation.

## 14.3 Menaces et parades

| Menace | Impact | Parade |
| --- | --- | --- |
| Vol de session | Usurpation | Cookie HttpOnly, SameSite, révocation, HTTPS |
| Force brute | Prise de compte | Verrouillage temporaire, audit, mot de passe complexe |
| CSRF | Action non voulue | Jeton + contrôle d'origine sur toute mutation |
| Injection SQL | Fuite ou corruption | Requêtes préparées, identifiants validés |
| XSS | Vol de session | Échappement, CSP à nonce, pas de HTML brut |
| Élévation de privilèges | Accès interdit | RBAC vérifié par le routeur, ADMIN immuable |
| Écriture de stock frauduleuse | Perte financière | Service unique, motif, audit, permissions |
| Fuite de secrets | Compromission | `.env` hors archive, masquage des erreurs |
| Déni de service | Indisponibilité | Pagination bornée, pas de requête illimitée |
| Perte de données | Arrêt | Sauvegarde quotidienne, restauration testée |
| Dépendance IA | Panne ou fuite | Fournisseur remplaçable, repli local, clé optionnelle |
| Erreur de permission | Accès indu | 63 écrans testés par rôle, 403 vérifiés |

## 14.4 Correspondance OWASP Top 10

| Risque | Couverture |
| --- | --- |
| A01 Contrôle d'accès défaillant | RBAC par route, 403 testés, ADMIN immuable |
| A02 Défaillance cryptographique | HTTPS, hachage des mots de passe, pas de secret en clair |
| A03 Injection | PDO préparé, validation, échappement |
| A04 Conception non sûre | Séparation contrôleur/service, invariants, audit |
| A05 Mauvaise configuration | `.env` hors archive, erreurs masquées, en-têtes |
| A06 Composants vulnérables | Peu de dépendances, versions figées, PHPStan |
| A07 Authentification défaillante | Verrouillage, politique de mot de passe, sessions |
| A08 Intégrité des données | Transactions, audit, diff des valeurs |
| A09 Journalisation insuffisante | Audit, journal applicatif, événements |
| A10 SSRF | Aucun appel URL fourni par l'utilisateur |

## 14.5 Contrôles en place

| Contrôle | Détail |
| --- | --- |
| Mots de passe | `password_hash` / `PASSWORD_DEFAULT` |
| Politique | Longueur, complexité, pas de mot de passe contenant l'identifiant |
| Changement obligatoire | 409 `PASSWORD_CHANGE_REQUIRED` avant tout accès |
| Verrouillage | Temporaire après échecs répétés |
| Sessions | Révocables, cookie `HttpOnly` + `SameSite=Lax` |
| CSRF | Jeton `X-CSRF-Token` ou `X-Requested-With`, contrôle d'origine |
| En-têtes | CSP à nonce, Permissions-Policy, Referrer-Policy, X-Frame-Options, HSTS |
| SQL | Requêtes préparées, colonnes et tables validées |
| XSS | Échappement systématique, CSP, aucun `unsafe-inline` sur les scripts |
| RBAC | Permission par route, vérifiée avant le contrôleur |
| Audit | Utilisateur, IP, date, diff, refus journalisés |
| Erreurs | Masquées hors `APP_DEBUG`, incidents journalisés |
| Secrets | `.env` jamais dans l'archive, clé jamais renvoyée par l'API |
| Pagination | `per_page` borné à 200 |
| Archive | `package.php --check` refuse les fichiers interdits |

## 14.6 Résultats des tests de sécurité

37 vérifications documentées dans `docs/TEST-RESULTS.md` :

- 8 routes protégées refusent les visiteurs (401) ;
- 5 refus RBAC (403) ;
- verrouillage après échecs ;
- 2 refus CSRF d'origine étrangère ;
- 4 charges d'injection SQL sans 500 ni fuite ;
- 2 contrôles XSS ;
- aucun hash ni clé dans les réponses admin ;
- 5 en-têtes de sécurité, CSP à nonce ;
- cookie `HttpOnly` et `SameSite=Lax` ;
- 419 sans jeton CSRF ;
- 7 contrôles de politique de mot de passe ;
- 15 entrées malformées sans 500 ;
- pagination bornée ;
- audit des connexions.

## 14.7 Risques résiduels

| Risque | Niveau | Réduction prévue |
| --- | --- | --- |
| Pas de 2FA | Moyen | Ajouter TOTP pour ADMIN |
| Pas de rate limit global | Moyen | Limiter par IP et par route |
| Pas de WAF | Faible | Reverse proxy avec règles |
| Sauvegarde non chiffrée | Moyen | Chiffrer l'archive de sauvegarde |
| Une seule personne maintient le code | Élevé | Documentation, revue externe, bus factor |
| Pas de test d'intrusion externe | Moyen | Audit avant commercialisation |
| Dépendance à Gemini | Faible | Repli local déjà en place |
| Pas de DPA ni registre RGPD | Moyen | Documents juridiques avant premier client |

## 14.8 Plan d'action sécurité

| Priorité | Action | Échéance |
| --- | --- | --- |
| 1 | Tester une restauration de sauvegarde | Avant pilote |
| 2 | Rédiger registre RGPD et DPA | Avant pilote |
| 3 | Chiffrer les sauvegardes | Avant production |
| 4 | Ajouter la 2FA pour ADMIN | Trois mois |
| 5 | Ajouter un rate limit par IP | Trois mois |
| 6 | Faire un test d'intrusion externe | Avant commercialisation |
| 7 | Mettre en place un WAF | Si exposition publique |
| 8 | Former un second mainteneur | Six mois |

## 14.9 Procédure en cas d'incident

1. Isoler le service si nécessaire.
2. Conserver les journaux et l'audit.
3. Identifier l'accès compromis et révoquer les sessions.
4. Changer les secrets concernés.
5. Restaurer depuis une sauvegarde saine si besoin.
6. Notifier les personnes concernées si des données personnelles sont touchées.
7. Écrire un compte rendu et corriger la cause.

## 14.10 Vérification

```bash
php cli/test-security.php
php cli/test-perf.php
php cli/package.php --check
```
