# 3.6 — Développer les fonctionnalités transversales

**Projet :** StockMind AI
**Date :** 13 décembre 2026
**Périmètre :** authentification, comptes, notifications, fichiers, erreurs,
journalisation et administration.

## But

Les fonctions transversales existaient déjà en grande partie : connexion,
réinitialisation du mot de passe, comptes créés par l’administrateur,
notifications internes et e-mail, réponses d’erreur normalisées, audit,
journal des événements et écrans d’administration. Cette sous-phase vérifie ces
briques, comble les manques et documente le comportement attendu.

Deux manques réels ont été corrigés :

- la mise à jour du profil personnel depuis les paramètres ;
- le stockage et le téléchargement de fichiers joints aux documents.

L’inscription libre reste **désactivée par défaut**. StockMind AI est un ERP
interne : un administrateur crée les comptes, les active et leur attribue un
rôle. Une instance qui le souhaite peut ouvrir une inscription contrôlée avec
`ALLOW_SELF_REGISTRATION=true` ; le compte créé est alors inactif et sans rôle.

## 3.6.1 Authentification

| Fonction | Mise en œuvre |
| --- | --- |
| Connexion | `POST /api/auth/login`, session cookie `HttpOnly`, `SameSite=Lax`, identifiant ou e-mail |
| Déconnexion | `POST /api/auth/logout`, destruction de la session et du cookie |
| Inscription administrée | `POST /api/admin/users` (permission `users.create`), rôle et activation choisis par l’administrateur |
| Inscription libre optionnelle | `GET /register`, `POST /api/auth/register`, désactivée par défaut |
| Mot de passe oublié | `POST /api/auth/forgot-password`, jeton à usage unique, e-mail ou journal `.eml` |
| Réinitialisation | `POST /api/auth/reset-password`, jeton expirant, invalidation des sessions |
| Politique de mot de passe | 12 caractères minimum, majuscule, minuscule, chiffre, symbole, identifiant et e-mail interdits |
| Anti force brute | 5 tentatives, verrouillage 15 minutes (`SECURITY_MAX_LOGIN_ATTEMPTS`, `SECURITY_LOCK_MINUTES`) |
| Changement forcé | `must_change_pwd` bloque les autres opérations tant que le mot de passe provisoire n’est pas remplacé |

Un compte créé par l’inscription libre est enregistré avec `is_active = 0` et
aucun rôle. Il ne peut pas se connecter : l’API répond « Ce compte est
désactivé. Contactez un administrateur. » L’administrateur l’active ensuite
depuis `/users`.

## 3.6.2 Gestion des comptes

| Fonction | Mise en œuvre |
| --- | --- |
| Profil personnel | `GET /api/auth/me`, `PUT /api/auth/profile` |
| Champs modifiables | prénom, nom, téléphone, fonction, service, langue, couleur d’avatar |
| Paramètres | `/settings` : profil, mot de passe, préférences et notifications |
| Récupération | jetons `password_resets`, lien à durée limitée, e-mail transactionnel |
| Comptes | création, modification, activation/désactivation, attribution de rôles, suppression logique |
| Sessions | liste et révocation depuis l’administration de la sécurité |

La mise à jour du profil est limitée aux champs personnels. Le nom
d’utilisateur, le rôle et l’état du compte restent du ressort de
l’administrateur. L’utilisateur peut modifier son adresse e-mail ; l’unicité
de celle-ci est vérifiée. Chaque modification est auditée.

## 3.6.3 Notifications

| Canal | Mise en œuvre |
| --- | --- |
| Notifications internes | table `notifications`, API `/api/notifications`, badge et centre de notifications |
| E-mail | `App\Services\MailService`, pilotes `log` (fichier `.eml`) et `mail` |
| Événements métier | `EventBus` et catalogue d’événements, auteurs et payloads JSON |
| Préférences | canaux et catégories enregistrés dans les paramètres du compte |
| Marquage | lecture d’une notification ou de toutes les notifications |

Les envois sont déclenchés par les services métier (stock bas, rupture,
expiration, commande, tâche, anomalie, etc.) et restent traçables. Le pilote
`log` est le comportement par défaut en développement ; aucun contenu de
notification n’est écrit dans les logs applicatifs.

## 3.6.4 Gestion des fichiers

### Modèle

La migration `20261213_000001_document_files.sql` crée la table `files` :

| Colonne | Rôle |
| --- | --- |
| `uuid` | identifiant public utilisé dans les URL |
| `document_id` | document parent, `ON DELETE CASCADE` |
| `original_name` | nom affiché, nettoyé |
| `stored_name` | chemin relatif généré `AAAA/MM/<uuid>.<ext>` |
| `mime_type` | type relevé sur le contenu |
| `size_bytes`, `sha256` | taille et empreinte du contenu |
| `uploaded_by` | auteur, `ON DELETE SET NULL` |
| `deleted_at` | suppression logique réservée aux évolutions |

### Stockage et sécurité

- Les octets sont écrits dans `storage/files/`, **hors de `public/`**.
- Le nom de stockage est généré par le serveur ; le nom du client n’est jamais
  utilisé comme chemin.
- Le type MIME est détecté avec `finfo` sur le contenu, pas avec l’en-tête
  envoyé par le navigateur.
- Formats acceptés : PDF, PNG, JPEG, WebP, TXT, CSV, XLS, XLSX, DOC, DOCX.
- Taille maximale : 10 Mo par défaut (`UPLOAD_MAX_MB`).
- Le téléchargement est servi par PHP avec `Content-Disposition: attachment`,
  `X-Content-Type-Options: nosniff` et `Cache-Control: private, no-store`.
- Les permissions existantes sont réutilisées : `documents.view` pour lire et
  télécharger, `documents.update` pour ajouter et supprimer. Aucun nouveau
  droit n’a été créé.

### API et interface

| Route | Permission | Rôle |
| --- | --- | --- |
| `GET /api/documents/{id}/files` | `documents.view` | lister les pièces jointes |
| `POST /api/documents/{id}/files` | `documents.update` | téléverser un fichier |
| `GET /api/files/{uuid}/download` | `documents.view` | télécharger le contenu |
| `DELETE /api/files/{uuid}` | `documents.update` | supprimer le fichier et sa métadonnée |

La page `/documents` affiche les pièces jointes de chaque document, un
formulaire d’ajout, le téléchargement et la suppression. Les actions utilisent
le jeton CSRF de la session et rafraîchissent la liste sans rechargement.

## 3.6.5 Gestion des erreurs

Toutes les erreurs de l’API suivent la même enveloppe :

```json
{
  "success": false,
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "Les données envoyées sont invalides.",
    "details": { "email": ["L’adresse e-mail est invalide."] }
  }
}
```

| Situation | Statut | Code |
| --- | --- | --- |
| Validation | 422 | `VALIDATION_ERROR` |
| Champ obligatoire absent | 422 | `VALIDATION_ERROR` |
| Non authentifié | 401 | `UNAUTHENTICATED` |
| Permission manquante | 403 | `FORBIDDEN` |
| Ressource absente | 404 | `NOT_FOUND` |
| Conflit métier | 409 | `CONFLICT` |
| Charge invalide | 400 | `BAD_REQUEST` |
| Erreur interne | 500 | `INTERNAL_ERROR` |

`BusinessException` porte le statut et le code. Le gestionnaire global masque
la trace et le message technique en production (`APP_DEBUG=false`) et journalise
l’incident avec un identifiant de corrélation. Les erreurs de validation sont
rendues par champ dans les formulaires.

## 3.6.6 Logs

| Journal | Contenu | Consultation |
| --- | --- | --- |
| `audit_log` | action, entité, avant/après, auteur, adresse IP, sévérité | `/audit` |
| `events` | événements métier, payload JSON, statut de traitement | `/admin/events` |
| `storage/logs/app-*.log` | erreurs et messages techniques | serveur |
| `storage/logs/mail/` | e-mails du pilote `log` | serveur |
| `login_attempts` | succès et échecs de connexion, adresse IP | `/security` |

Les journaux n’enregistrent ni mot de passe, ni jeton de réinitialisation, ni
clé d’API. Les écritures d’audit sont faites dans la transaction métier quand
la cohérence l’exige. Les événements critiques sont visibles dans le tableau de
bord de sécurité.

## 3.6.7 Administration

| Outil | Route | Fonction |
| --- | --- | --- |
| Utilisateurs | `/users` | créer, modifier, activer, désactiver, attribuer les rôles |
| Rôles et permissions | `/roles` | consulter et ajuster la matrice RBAC |
| Audit | `/audit` | filtrer les actions et les auteurs |
| Sécurité | `/security` | tentatives, verrouillages, sessions |
| Santé | `/health` | base, extensions, espace disque, migrations |
| Événements | `/events` | suivre et rejouer les événements non traités |
| Paramètres | `/settings` | profil, mot de passe, préférences, configuration |
| Sauvegardes | `php cli/backup.php` | exporter et vérifier une restauration |

Les écrans d’administration réutilisent les permissions existantes
(`users.*`, `roles.*`, `audit.view`, `settings.*`, `events.view`). Chaque action
sensible est auditée et protégée par CSRF.

## Vérifications observées

| Contrôle | Résultat |
| --- | --- |
| `php cli/migrate.php` | migration `20261213_000001_document_files` appliquée |
| Table `files` | créée, 2 clés étrangères, 4 index |
| `php -l` sur les fichiers modifiés | aucune erreur |
| `vendor/bin/phpunit` | 95 tests, 233 assertions |
| `composer analyse` | 0 erreur |
| `php cli/test-services.php` | 36/36 |
| `php cli/e2e.php` | 141/141 |
| `php cli/screens.php` | 63/63 en 200, 47 refus 403 |
| Profil `PUT /api/auth/profile` | 200, champs enregistrés |
| Upload / liste / download / suppression | 200, contenu identique, 404 après suppression |
| Fichier `.php` déguisé | 422, format refusé |
| Téléversement par un rôle en lecture seule | 403, `documents.update` requis |
| Inscription libre désactivée | 403 |
| Inscription libre activée | compte créé inactif, connexion refusée (401) |

## Limites

- L’inscription libre est fermée par défaut et ne crée aucun rôle : elle ne
  remplace pas le circuit administrateur.
- Les fichiers ne sont pas analysés par un antivirus ; le contrôle repose sur
  la taille, le type réel et le stockage hors du dossier public.
- Le stockage local `storage/files/` n’est pas répliqué entre serveurs. Un
  déploiement multi-instances devra le remplacer par un stockage partagé.
- Les notifications e-mail dépendent du pilote configuré ; le pilote `mail`
  exige un serveur SMTP local correctement configuré.
