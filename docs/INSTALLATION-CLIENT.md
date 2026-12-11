# Guide d'installation et de prise en main client — StockMind AI

Ce guide est destiné aux équipes techniques et aux responsables opérationnels
souhaitant déployer, configurer et exploiter la plateforme **StockMind AI**. Il est
rédigé pour être suivi pas à pas, même sans expertise approfondie en administration système.

---

## Sommaire

1. [Présentation et prérequis](#1-présentation-et-prérequis)
2. [Option A — Installation locale sous Windows avec WAMP](#2-option-a--installation-locale-sous-windows-avec-wamp)
3. [Option B — Installation sur un serveur Linux](#3-option-b--installation-sur-un-serveur-linux)
4. [Création du fichier de configuration (.env)](#4-création-du-fichier-de-configuration-env)
5. [Configuration de l'Intelligence Artificielle (Gemini & moteur local)](#5-configuration-de-lintelligence-artificielle-gemini--moteur-local)
6. [Mise en place de la base de données de production](#6-mise-en-place-de-la-base-de-données-de-production)
7. [Première connexion et renouvellement obligatoire du mot de passe](#7-première-connexion-et-renouvellement-obligatoire-du-mot-de-passe)
8. [Vérification immédiate du bon fonctionnement (Smoke test)](#8-vérification-immédiate-du-bon-fonctionnement-smoke-test)
9. [Sauvegarde et restauration des données](#9-sauvegarde-et-restauration-des-données)
10. [Limites connues et recommandations](#10-limites-connues-et-recommandations)

---

## 1. Présentation et prérequis

StockMind AI est une plateforme web moderne et autonome de gestion logistique (ERP/WMS)
ne nécessitant pas d'installation de composants lourds ni d'accès internet permanent.

### Composants logiciels requis :
- **PHP** : version **8.1** ou supérieure (PHP 8.3 recommandé).
  - Extensions requises : `pdo`, `pdo_mysql`, `mbstring`, `json`, `curl`, `openssl`.
- **Serveur de base de données** :
  - **MySQL 8.4** (cible recommandée et testée) ou **MariaDB 11.4** (testé lors d'une campagne antérieure).
- **Serveur Web** :
  - Apache avec module de réécriture (`mod_rewrite` activé) ou Nginx.
- **Navigateur Web récent** : Chrome, Firefox, Edge ou Safari.

---

## 2. Option A — Installation locale sous Windows avec WAMP

1. **Installer WampServer** (64 bits) avec PHP 8.3 ou 8.4 et MySQL 8.x.
2. S'assurer que le service WAMP est démarré (l'icône dans la barre des tâches doit être verte).
3. **Décompresser l'archive du projet** :
   Déposer les fichiers décompressés de l'archive dans le répertoire racine du serveur web WAMP :
   `C:\wamp64\www\StockMind-AI\`
4. **Vérifier les extensions PHP** :
   Dans le menu WAMP > PHP > Extensions PHP, assurez-vous que `curl`, `mbstring`, `openssl` et `pdo_mysql` sont cochées.
5. **Activer le module Apache rewrite** :
   Dans le menu WAMP > Apache > Modules Apache, assurez-vous que `rewrite_module` est coché.

---

## 3. Option B — Installation sur un serveur Linux

Sur un serveur Debian ou Ubuntu :

1. **Installer les paquets nécessaires** :
   ```bash
   sudo apt-get update
   sudo apt-get install -y apache2 php8.3 php8.3-mysql php8.3-mbstring php8.3-curl php8.3-xml mysql-server unzip
   sudo a2enmod rewrite
   sudo systemctl restart apache2
   ```

2. **Déployer l'application** :
   Décompresser l'archive livrée dans `/var/www/stockmind-ai`.
   ```bash
   sudo unzip dist/stockmind-ai.zip -d /var/www/stockmind-ai
   ```

3. **Définir les permissions appropriées** :
   L'utilisateur du serveur web (`www-data`) doit pouvoir écrire dans les dossiers de stockage :
   ```bash
   sudo chown -R www-data:www-data /var/www/stockmind-ai
   sudo chmod -R 755 /var/www/stockmind-ai
   sudo chmod -R 775 /var/www/stockmind-ai/storage
   ```

4. **Configurer l'hôte virtuel Apache (VirtualHost)** :
   Faire pointer le document racine (`DocumentRoot`) sur le sous-dossier `public/` :
   ```apache
   <VirtualHost *:80>
       ServerName stockmind.votre-entreprise.fr
       DocumentRoot /var/www/stockmind-ai/public

       <Directory /var/www/stockmind-ai/public>
           AllowOverride All
           Require all granted
       </Directory>

       ErrorLog ${APACHE_LOG_DIR}/stockmind_error.log
       CustomLog ${APACHE_LOG_DIR}/stockmind_access.log combined
   </VirtualHost>
   ```
   Activez le site puis rechargez Apache :
   ```bash
   sudo a2ensite stockmind.conf
   sudo systemctl reload apache2
   ```

---

## 4. Création du fichier de configuration (.env)

À la racine de l'application, les paramètres de configuration sont définis dans un fichier nommé `.env`.
Ce fichier contient des clés confidentielles et ne doit jamais être partagé.

1. **Créer le fichier `.env`** :
   - Sous Windows : copiez `.env.example` (ou `.env.production.example`) et renommez-le `.env`.
   - Sous Linux :
     ```bash
     cp .env.production.example .env
     ```

2. **Éditer le fichier `.env` avec vos paramètres** :
   ```ini
   APP_NAME="StockMind AI"
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=http://localhost/StockMind-AI/public

   # Configuration de la base de données
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=stockmind_ai
   DB_USERNAME=root
   DB_PASSWORD=votre_mot_de_passe_mysql
   DB_CHARSET=utf8mb4

   # Sécurité des sessions
   SESSION_NAME=stockmind_session
   SESSION_LIFETIME=7200

   # Politique de sécurité
   SECURITY_MAX_LOGIN_ATTEMPTS=5
   SECURITY_LOCK_MINUTES=15
   SECURITY_FORCE_PASSWORD_CHANGE=true
   ```

> [!IMPORTANT]
> Veillez à ce que la variable `APP_URL` corresponde exactement à l'adresse par laquelle les utilisateurs accèdent à la plateforme (ex: `http://localhost/StockMind-AI/public` sous WAMP ou `https://stockmind.votre-entreprise.fr` en production).

---

## 5. Configuration de l'Intelligence Artificielle (Gemini & moteur local)

StockMind AI intègre un module d'analyse prédictive et de recommandations d'approvisionnement.

Deux modes de fonctionnement sont prévus :

1. **Mode IA Cloud (Google Gemini API - Optionnel)** :
   - Si vous disposez d'une clé d'API Gemini (Google AI Studio), renseignez-la dans le fichier `.env` :
     ```ini
     AI_ENABLED=true
     AI_PROVIDER=gemini
     GEMINI_API_KEY=AIzaSy...votre_cle_ici
     GEMINI_MODEL=gemini-2.5-flash
     ```
   - La clé reste strictement stockée côté serveur et n'est jamais exposée aux utilisateurs ni au navigateur.

2. **Mode Local Autonome (Repli automatique sans connexion Internet)** :
   - **Aucune clé API n'est obligatoire.**
   - Si aucune clé n'est renseignée ou si le service distant est indisponible, StockMind AI bascule de façon complètement transparente sur son **moteur statistique local**.
   - Le moteur local calcule les seuils de réapprovisionnement, détecte les anomalies de stock et produit les synthèses sans aucun appel réseau.

---

## 6. Mise en place de la base de données de production

Deux scripts SQL prêts à l'emploi sont fournis dans le dossier `database/` :
- `database/stockmind_ai_production.sql` : **Base de production épurée**, contenant uniquement les tables, vues, rôles, 129 permissions de sécurité et le compte administrateur initial (aucune donnée fictive, aucune marque ni catégorie inventée).
- `database/stockmind_ai_demo.sql` : **Base de démonstration**, contenant un jeu d'exemples complet pour tester les fonctionnalités.

### Importation via l'outil en ligne de commande MySQL :
1. Créez la base de données vide si nécessaire :
   ```sql
   CREATE DATABASE stockmind_ai CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
2. Importez le fichier SQL de production :
   ```bash
   mysql -h 127.0.0.1 -P 3306 -u root -p stockmind_ai < database/stockmind_ai_production.sql
   ```

### Importation via phpMyAdmin (interface graphique) :
1. Ouvrez phpMyAdmin (`http://localhost/phpmyadmin`).
2. Créez une nouvelle base de données nommée `stockmind_ai` avec l'interclassement `utf8mb4_unicode_ci`.
3. Cliquez sur l'onglet **Importer**, sélectionnez le fichier `database/stockmind_ai_production.sql`, puis validez en cliquant sur **Exécuter**.

---

## 7. Première connexion et renouvellement obligatoire du mot de passe

1. **Initialisation du mot de passe administrateur** :
   À l'installation, exécutez la commande suivante depuis la racine du projet pour initialiser le compte `admin` avec un mot de passe provisoire unique :
   ```bash
   php cli/prepare_production.php --force
   ```
   > [!IMPORTANT]
   > Le mot de passe provisoire est généré aléatoirement et **affiché une seule fois dans la console** à la fin de l'exécution de la commande. Notez-le immédiatement, car il ne figure dans aucun fichier ni dans la documentation.

2. **Accès à la plateforme** :
   Ouvrez votre navigateur et accédez à la page de connexion :
   - En local : `http://localhost/StockMind-AI/public/login`
   - Sur serveur : `https://stockmind.votre-entreprise.fr/login`

3. **Identifiants de premier accès** :
   - Nom d'utilisateur : `admin`
   - Mot de passe : le mot de passe provisoire affiché dans la console lors de l'exécution de `php cli/prepare_production.php --force` (ou lors de l'export initial).

4. **Renouvellement immédiat du mot de passe** :
   - Pour des raisons strictes de conformité et de sécurité, l'indicateur `must_change_pwd` est activé d'office (`SECURITY_FORCE_PASSWORD_CHANGE=true`).
   - Dès la validation de la connexion, l'application vous redirige automatiquement vers l'écran de changement de mot de passe (`/settings/password`).
   - L'accès aux autres écrans et aux données est strictement bloqué tant que ce mot de passe temporaire n'a pas été remplacé par un mot de passe fort (au minimum 8 caractères, majuscule, minuscule, chiffre et caractère spécial).
   - Une fois le nouveau mot de passe enregistré, l'accès complet au tableau de bord administrateur est immédiatement déverrouillé.

5. **Mise à jour des coordonnées administratives** :
   - Rendez-vous dans **Administration > Utilisateurs** ou exécutez la mise à jour de l'adresse e-mail administrative associée au compte `admin` :
     ```sql
     UPDATE users SET email = 'administrateur@votre-entreprise.fr' WHERE username = 'admin';
     ```

---

## 8. Vérification immédiate du bon fonctionnement (Smoke test)

Un outil de diagnostic automatique permet de valider en quelques secondes l'intégrité de l'installation.

Dans une invite de commande ou un terminal, à la racine du projet :
```bash
php cli/smoke-test.php
```

Le script vérifie automatiquement :
- La version de PHP et le chargement des extensions nécessaires.
- La connectivité à la base de données MySQL.
- L'existence et la validité des tables du schéma.
- Les vues analytiques.
- La table des rôles et des permissions RBAC.

Résultat attendu :
```text
✔ Tous les contrôles réussis (12/12).
```

---

## 9. Sauvegarde et restauration des données

### Sauvegarde à chaud (recommandé quotidiennement)
La plateforme intègre un script dédié capable de créer une sauvegarde complète et compressée de la base :
```bash
php cli/backup.php
```
Le fichier est généré automatiquement dans `storage/backups/backup_YYYY-MM-DD_HHMMSS.sql.gz`.

### Restauration d'une sauvegarde
Pour restaurer une sauvegarde précédente :
1. Décompressez le fichier `.sql.gz` souhaité.
2. Réinjectez-le dans votre base de données :
   ```bash
   mysql -h 127.0.0.1 -P 3306 -u root -p stockmind_ai < chemin/vers/backup.sql
   ```

---

## 10. Limites connues et recommandations

1. **Environnement de production et HTTPS** :
   - En environnement de production accessible sur un réseau d'entreprise ou internet, l'utilisation du protocole **HTTPS** avec un certificat TLS/SSL valide est obligatoire pour assurer la confidentialité des sessions (cookies configurés en `HttpOnly` et `Secure`).
2. **Modèles de prédiction avancés (Phase 6)** :
   - La présente version couvre l'intégralité des 63 écrans applicatifs, des processus logistiques WMS/ERP, du contrôle qualité et de l'analyse décisionnelle assistée par IA / moteur local. Les modèles de Machine Learning propriétaires entraînés sous Python feront l'objet du lot ultérieur (Phase 6).
3. **Droits d'accès sur le système de fichiers** :
   - Aucun utilisateur ne doit avoir accès en lecture directe aux dossiers `bootstrap/`, `app/` ou `.env` via le serveur web. Seul le répertoire `public/` doit être servi par Apache/Nginx.
