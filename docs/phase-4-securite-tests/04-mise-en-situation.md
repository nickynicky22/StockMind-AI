# Phase 4.4 — Mise en situation réelle

**Date :** 14 décembre 2026
**État :** préparation terminée ; tests navigateur faits sur un staging local,
**recette humaine non réalisée**.
**Raison :** aucun serveur de staging ni utilisateur pilote n'est disponible
dans l'environnement local.

Ce document décrit ce qui doit être fait sur un vrai environnement. Il ne
prétend pas que ces étapes ont été exécutées.

## 1. Préparer le staging

### Serveur

- [ ] PHP 8.1 ou plus récent, extensions `pdo_mysql`, `mbstring`, `curl`,
  `openssl`, `json`.
- [ ] MySQL 8 ou MariaDB compatible, base dédiée `stockmind_ai_staging`.
- [ ] HTTPS valide, redirection HTTP vers HTTPS.
- [ ] Racine web limitée à `public/` ; `app/`, `storage/` et `.env` interdits
  d'accès direct.
- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE=true`.
- [ ] `TRUST_PROXY_HEADERS=true` et `TRUSTED_PROXIES` limité à l'adresse du
  reverse proxy si un proxy termine TLS.
- [ ] En-têtes HSTS, CSP, `X-Frame-Options` et `Permissions-Policy` vérifiés.
- [ ] Listing des dossiers désactivé.

### Données et comptes

- [ ] Base de démonstration ou copie anonymisée, jamais la base de production.
- [ ] Sauvegarde avant import, puis restauration testée.
- [ ] Compte `admin` avec mot de passe fort, changement obligatoire.
- [ ] Un compte par rôle : DIRECTION, STOCK_MANAGER, WAREHOUSE_OPERATOR,
  PURCHASING, SALES, ANALYST.
- [ ] Aucun compte de test générique laissé actif.

### Services

- [ ] Fournisseur d'e-mail configuré et testé vers une boîte réelle.
- [ ] Clé du fournisseur d'IA configurée, ou mode local annoncé aux pilotes.
- [ ] Sauvegarde planifiée et journaux consultables.
- [ ] Surveillance des erreurs 500 et des connexions échouées.

## 2. Scénarios pilotes

Chaque scénario indique le rôle, les étapes et le résultat attendu.

| # | Scénario | Rôle | Résultat attendu |
| --- | --- | --- | --- |
| 1 | Connexion et changement du mot de passe provisoire | tous | accès bloqué avant changement, puis tableau de bord |
| 2 | Ajustement de stock avec motif | STOCK_MANAGER | mouvement tracé, stock cohérent |
| 3 | Ajustement sans motif | STOCK_MANAGER | refus 422, aucun mouvement |
| 4 | Demande d'achat puis approbation | PURCHASING, DIRECTION | commande fournisseur créée |
| 5 | Réception partielle avec écart | WAREHOUSE_OPERATOR | stock et écart enregistrés |
| 6 | Commande client et réservation | SALES | stock réservé, tâche WMS créée |
| 7 | Prélèvement et expédition | WAREHOUSE_OPERATOR | commande expédiée, stock diminué |
| 8 | Inventaire physique complet | STOCK_MANAGER | écarts validés et régularisés |
| 9 | Blocage qualité puis déblocage | STOCK_MANAGER | stock indisponible puis disponible |
| 10 | Téléversement et consultation d'un fichier joint | rôle autorisé | fichier visible, rôle non autorisé refusé |
| 11 | Fermeture des sessions d'un compte | ADMIN | session distante fermée, journal audit |
| 12 | Réinitialisation du mot de passe par e-mail | utilisateur | lien reçu, usage unique, ancien mot de passe refusé |
| 13 | Requête IA et repli sans clé | ANALYST | réponse exploitable, aucune erreur 500 |
| 14 | Consultation des écrans sur mobile et clavier | tous | navigation possible, focus visible |

## 3. Critères d'acceptation

- Aucune vulnérabilité critique ou élevée ouverte.
- Aucune erreur 500 sur les parcours 1 à 14.
- 401 et 403 corrects pour chaque rôle hors de son périmètre.
- Aucune donnée d'un compte visible par un autre compte.
- Sessions révoquées réellement fermées.
- Fichiers joints inaccessibles sans permission.
- Sauvegarde restaurée avec succès sur une base vide.
- Journaux d'audit complets pour les actions sensibles.
- Temps de réponse des écrans principaux inférieur à 2 secondes en réseau local.
- Aucun secret dans les pages, les journaux ou les exports.

## 4. Recette et retour arrière

### Recette

1. Exécuter les parcours avec au moins deux utilisateurs par rôle clé.
2. Noter chaque anomalie : écran, rôle, heure, action, résultat attendu.
3. Classer : bloquant, majeur, mineur.
4. Corriger les bloquants, puis rejouer le parcours complet.

### Retour arrière

- Conserver la version précédente de l'application et l'archive de la base.
- En cas d'échec bloquant : arrêter le pilote, restaurer la base, remettre
  l'application précédente.
- Les sessions sont invalidées par le changement de format d'empreinte :
  prévenir les utilisateurs qu'une reconnexion est nécessaire.

## 5. Limites de cette phase

- Les scénarios ci-dessus n'ont pas été joués avec des utilisateurs humains.
- Un staging local `127.0.0.1:8081` existe pour les tests navigateur, sans
  domaine, certificat TLS, reverse proxy ni fournisseur d'e-mail.
- Les tests navigateur, responsive et d'accessibilité sont faits
  (`12-staging-local-navigateur.md`). Le test de charge reste à faire.
- Ce document est un plan de recette, pas une preuve d'exécution.
