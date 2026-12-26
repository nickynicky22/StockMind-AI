# StockMind AI — Déploiement en production

> Public visé : administrateur système mettant la plateforme en ligne sur un
> serveur **Linux** avec HTTPS, sauvegardes et intégration continue.
>
> Pour une prise en main locale (WAMP64, serveur PHP intégré), voir
> [`GUIDE.md`](GUIDE.md). Ici, tout est en HTTPS et aucune valeur de
> démonstration n'est conservée.

---

## 1. Ce qui est livré et ce qui doit être fourni

| Élément | Livré | À fournir par l'exploitant |
| --- | --- | --- |
| Code applicatif (`app/`, `public/`, `bootstrap/`, `cli/`) | ✔ | — |
| Schéma et jeu de démonstration (`database/schema.sql`, `cli/install.php`) | ✔ | — |
| Configuration d'exemple durcie (`.env.production.example`) | ✔ | `.env` réel, non versionné |
| Serveur web et HTTPS | — | Apache + PHP-FPM ou Nginx + PHP-FPM, certificat TLS |
| Base de données | — | MySQL 8.4 (testé, cible) ; MariaDB 11.4 testé lors d'une campagne antérieure, compte dédié |
| Sauvegardes et supervision | scripts fournis | planification (`cron`, systemd timer) |
| CI | `\.github/workflows/ci.yml` | activer les Actions sur le dépôt |

Aucune dépendance Composer n'est nécessaire pour exécuter l'application : le
chargeur de classes est maison (`bootstrap/autoload.php`). Composer n'est requis
que pour lancer la suite **PHPUnit** (outil de développement).

---

## 2. Prérequis serveur

```bash
# Debian / Ubuntu
apt-get update
apt-get install -y nginx php8.3-fpm php8.3-mysql php8.3-mbstring php8.3-curl \
                   php8.3-openssl mysql-server certbot python3-certbot-nginx
```

| Composant | Version minimale |
| --- | --- |
| PHP | 8.1 (8.3 recommandé) |
| SGBD cible | MySQL 8.4 (testé) ; MariaDB 11.4 testé lors d'une campagne antérieure |
| Extensions PHP | `pdo`, `pdo_mysql`, `json`, `mbstring`, `curl`, `openssl` |

Vérifiez après installation :

```bash
php -v
php -m | grep -E 'pdo_mysql|mbstring|json|curl|openssl'
```

---

## 3. Base de données et compte applicatif

Le compte applicatif ne doit **pas** être `root` : il n'a besoin que des
opérations de données sur sa seule base.

```sql
CREATE DATABASE stockmind_ai CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
CREATE USER 'stockmind_app'@'127.0.0.1' IDENTIFIED BY 'REMPLACER_PAR_UN_MOT_DE_PASSE_LONG';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES, DROP
      ON stockmind_ai.* TO 'stockmind_app'@'127.0.0.1';
FLUSH PRIVILEGES;
```

`DROP` est nécessaire pour la commande de réinstallation `--reset` ; retirez-le
si vous ne prévoyez jamais de réinstaller.

---

## 4. Déploiement du code

Le livrable se produit localement avec `php cli/package.php --out=dist/stockmind-ai.zip`.
L'archive exclut les secrets, les journaux, les sauvegardes et les dépendances
installées ; son contenu est contrôlé avant écriture puis relu après.

> **Un seul fichier SQL est livré : `database/schema.sql`.** Il ne contient que le
> schéma (tables et vues) et reste importable tel quel par phpMyAdmin pour un
> hébergement sans accès en ligne de commande. Les données — référentiels,
> sécurité, paramètres et, sur un poste de démonstration, tout l'historique
> opérationnel sur douze mois — sont produites par les seeders via
> `php cli/install.php`, jamais par un vidage SQL : un vidage figé se désynchronise
> dès qu'un seeder évolue. `php cli/install.php` et `php cli/install.php --seed`
> sont donc les seuls chemins d'installation, avec `--schema` seul lorsque la base
> ne doit recevoir que le schéma.

```bash
# 1. Dépôt (utilisateur applicatif, pas root)
sudo adduser --system --group --home /var/www/stockmind stockmind
sudo -u stockmind git clone <dépôt> /var/www/stockmind

# 2. Configuration : partez du modèle de PRODUCTION, jamais de .env.example
cd /var/www/stockmind
sudo -u stockmind cp .env.production.example .env
sudo -u stockmind chmod 600 .env

# 3. Renseignez au minimum :
#    APP_URL=https://stockmind.example.com
#    DB_USERNAME / DB_PASSWORD  (compte dédié ci-dessus)
#    GEMINI_API_KEY ou AI_ENABLED=false
#    SECURITY_FORCE_PASSWORD_CHANGE=true   (obligatoire en production)

# 4. Schéma + données de référence
sudo -u stockmind php cli/install.php

# 5. Droits : seul storage/ doit être inscriptible
sudo -u stockmind chmod -R 755 app bootstrap cli database public tests docs
sudo -u stockmind chmod -R 775 storage
```

> `php cli/install.php` affiche le **mot de passe provisoire** des comptes créés.
> Il n'est jamais stocké en clair : notez-le, transmettez-le par un canal sûr, et
> chaque utilisateur devra le remplacer à sa première connexion.
>
> Pour un serveur de production, n'exécutez **pas** le jeu de démonstration :
> `php cli/install.php --schema` crée uniquement le schéma, puis créez les
> comptes nécessaires via `cli/install.php --seed` sur un environnement de test
> ou directement par l'API d'administration une fois le premier administrateur
> créé.

### 4.1 Créer le premier administrateur sans jeu de démonstration

```bash
php cli/install.php --schema      # schéma seul
# puis, sur un poste de test de confiance :
php -r '
require "bootstrap/autoload.php";
App\Core\Config::load(__DIR__."/.env");
$motDePasse = bin2hex(random_bytes(10));
$id = App\Core\Database::insert("users", [
  "uuid" => bin2hex(random_bytes(18)),
  "username" => "admin",
  "email" => "admin@exemple.fr",
  "password_hash" => password_hash($motDePasse, PASSWORD_DEFAULT),
  "is_active" => 1,
  "must_change_pwd" => 1,
]);
echo "Compte admin créé (id {$id}) — mot de passe provisoire : {$motDePasse}\n";
echo "Changez ce mot de passe à la première connexion.\n";
'
```

---

## 5. Serveur web

### 5.1 Nginx + PHP-FPM (recommandé)

```nginx
server {
    listen 443 ssl http2;
    server_name stockmind.example.com;

    ssl_certificate     /etc/letsencrypt/live/stockmind.example.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/stockmind.example.com/privkey.pem;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_prefer_server_ciphers on;

    # La racine est public/ : jamais la racine du projet.
    root /var/www/stockmind/public;
    index index.php;

    client_max_body_size 16M;   # imports CSV

    add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }

    # Les fichiers cachés (.env, .git) ne sont jamais servis
    location ~ /\. { deny all; }
}

server {
    listen 80;
    server_name stockmind.example.com;
    return 301 https://$host$request_uri;
}
```

```bash
sudo certbot --nginx -d stockmind.example.com
```

### 5.2 Apache

Le fichier `public/.htaccess` est déjà prévu pour un déploiement en
sous-répertoire ou à la racine : adaptez `RewriteBase` si l'application n'est
pas servie depuis `/`.

```apache
<VirtualHost *:443>
    ServerName stockmind.example.com
    DocumentRoot /var/www/stockmind/public

    SSLEngine on
    SSLCertificateFile    /etc/letsencrypt/live/stockmind.example.com/fullchain.pem
    SSLCertificateKeyFile /etc/letsencrypt/live/stockmind.example.com/privkey.pem

    <Directory /var/www/stockmind/public>
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

### 5.3 HTTPS et en-têtes

Dès que la requête arrive en HTTPS, l'application :

* marque le cookie de session `Secure` (détection directe ou via
  `X-Forwarded-Proto`) ;
* ajoute `Strict-Transport-Security` ;
* conserve en toutes circonstances `Content-Security-Policy` (nonce par
  requête), `Permissions-Policy`, `Referrer-Policy` et `X-Frame-Options`.

Aucun réglage supplémentaire n'est donc nécessaire côté application. Si un
proxy termine le TLS devant PHP-FPM, transmettez `X-Forwarded-Proto`.

---

## 6. Droits du système de fichiers

```bash
sudo chown -R stockmind:www-data /var/www/stockmind
sudo chmod -R 755 /var/www/stockmind
sudo chmod -R 775 /var/www/stockmind/storage        # journaux
sudo chmod 600 /var/www/stockmind/.env              # secrets
```

`storage/logs/` est le seul répertoire où l'application écrit. Aucun style ou
script utilisateur n'est écrit sur disque.

---

## 7. Sauvegardes

Deux scripts sont fournis :

```bash
# Sauvegarde (dump SQL compressé + horodatage)
php cli/backup.php create
php cli/backup.php create --dir=/var/backups/stockmind --keep=30

# Restauration (demande confirmation)
php cli/backup.php restore --file=/var/backups/stockmind/stockmind_2026-10-13_030000.sql.gz
php cli/backup.php restore --file=... --yes

# Inventaire des sauvegardes et test de restauration sur une base jetable
php cli/backup.php list
php cli/backup.php verify --file=/var/backups/stockmind/stockmind_2026-10-13_030000.sql.gz
```

`verify` restaure réellement le dump dans une base temporaire (`stockmind_verify_*`),
compte les tables, puis la supprime : la sauvegarde est éprouvée, pas seulement
présente.

### Planification quotidienne

```cron
# /etc/cron.d/stockmind — sauvegarde quotidienne à 03:00, rétention 30 jours
0 3 * * * stockmind cd /var/www/stockmind && php cli/backup.php create --dir=/var/backups/stockmind --keep=30 >> storage/logs/backup.log 2>&1
```

```bash
sudo -u stockmind crontab -e     # alternative par utilisateur
```

Vérifiez mensuellement par un test de restauration réel sur un environnement
isolé :

```bash
php cli/backup.php verify --file=/var/backups/stockmind/<dernier>.sql.gz
```

Copiez les sauvegardes hors du serveur (autre machine, stockage objet) : une
sauvegarde locale ne protège pas d'une panne de disque.

---

## 8. Intégration continue

`.github/workflows/ci.yml` exécute à chaque `push` et `pull_request` deux jobs :

**Qualité du code**

1. PHPStan niveau 5 (`phpstan.neon`) ;
2. ESLint sur `public/assets/js` ;
3. Prettier en mode contrôle.

**Tests**

1. démarrage d'un service MySQL 8 ;
2. installation de PHP avec les extensions requises ;
3. `php cli/install.php` (schéma + jeu de démonstration) ;
4. `php cli/smoke-test.php` (socle) ;
5. `php cli/test-services.php` (services métier) ;
6. démarrage du serveur de développement puis `php cli/e2e.php` (70 parcours) ;
7. `php cli/test-security.php` (37 vérifications OWASP/CSRF/en-têtes) ;
8. `php cli/test-perf.php` (12 vérifications de temps de réponse) ;
9. `vendor/bin/phpunit` (tests unitaires) ;
10. génération de la spécification OpenAPI (`cli/openapi.php --out=/tmp/openapi.json`)
    et contrôle qu'elle est non vide.

Le workflow échoue au premier test en échec : aucune étape n'est ignorée.

---

## 9. Exploitation courante

| Besoin | Commande |
| --- | --- |
| Mettre à jour le code | `sudo -u stockmind git pull && sudo -u stockmind php cli/install.php --schema` |
| Réinitialiser entièrement la base | `php cli/install.php --reset` (destructif) |
| Imposer le renouvellement des mots de passe | `php cli/install.php --force-password-change` |
| Sauvegarder / restaurer | `php cli/backup.php create` / `restore` |
| Vérifier l'installation | `php cli/smoke-test.php` |
| Publier la spécification d'API | `php cli/openapi.php --out=documentation/openapi.json` |
| Consulter les journaux | `tail -f storage/logs/application-$(date +%F).log` |

### Journalisation

Les journaux sont écrits en JSON, une ligne par entrée, dans
`storage/logs/application-AAAA-MM-JJ.log`. Aucun secret (mot de passe, clé API,
jeton) n'y est écrit : les clés sensibles sont masquées avant écriture.

### Surveillance minimale

| Contrôle | Où |
| --- | --- |
| Disponibilité | `GET /api/health` (public) |
| Santé applicative | `GET /api/admin/health` (authentifié) |
| Indicateurs de sécurité | `GET /api/admin/security` |
| Erreurs applicatives | `storage/logs/application-*.log` (`level":"error"`) |
| Événements métier | `GET /api/events` |

---

## 10. Liste de contrôle avant mise en ligne

- [ ] `.env` créé depuis `.env.production.example`, `chmod 600`, non versionné
- [ ] `APP_ENV=production` et `APP_DEBUG=false`
- [ ] Mot de passe de base long et unique ; compte applicatif sans droits SUPER
- [ ] `SECURITY_FORCE_PASSWORD_CHANGE=true`
- [ ] `GEMINI_API_KEY` renseignée **ou** `AI_ENABLED=false`
- [ ] HTTPS actif, redirection HTTP → HTTPS, certificat renouvelé automatiquement
- [ ] `public/` est la racine du serveur web (jamais la racine du projet)
- [ ] `storage/` inscriptible, `app/` non inscriptible
- [ ] Sauvegarde planifiée **et** test de restauration effectué une fois
- [ ] `php cli/smoke-test.php` : 12/12
- [ ] `php cli/test-security.php` : 37/37
- [ ] Les comptes de démonstration n'existent pas hors environnement de test
