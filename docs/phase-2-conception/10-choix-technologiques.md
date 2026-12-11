# 10. Choix des technologies

## 10.1 Tableau des choix

| Élément | Choix | Version | Raison | Alternative écartée |
| --- | --- | --- | --- | --- |
| Langage backend | PHP | 8.1+ (8.3) | Disponible partout, hébergement LAMP, coût nul | Node.js, Python |
| Framework | Aucun | — | Contrôle total, pas de dépendance, code lisible | Laravel, Symfony |
| Base de données | MySQL | 8.4 | Standard, transactions, vues, coût nul | PostgreSQL, MariaDB seul |
| Accès aux données | PDO | natif | Requêtes préparées, pas d'ORM opaque | Doctrine, Eloquent |
| API | REST / JSON | — | Simple, testable, documentée par le routeur | GraphQL |
| Authentification | Session PHP + cookie | — | Adapté à une application de gestion | JWT |
| Frontend | HTML5 / CSS3 / JS vanilla | — | Aucun build, chargement rapide, contrôle total | React, Vue |
| Graphiques | Chart.js | local | Trois graphiques, licence libre, pas de CDN | D3, ECharts |
| Icônes | Lucide (sprite) | 90 icônes | Cohérentes, légères, licence ISC | Font Awesome |
| PDF | Générateur maison | — | Aucune dépendance, A4 et pagination | Dompdf, TCPDF |
| IA | Gemini via `AiProvider` | API REST | Fournisseur remplaçable, repli local | OpenAI seul |
| Tests | PHPUnit | 10.5 | Standard PHP, 87 tests | Pest |
| Analyse statique | PHPStan | 1.10 | Détecte les erreurs de type | Psalm |
| CI | GitHub Actions | — | Gratuit pour le dépôt, 7 suites | GitLab CI |
| Archive | ZipArchive | natif | Livrable unique, vérifié | Composer archive |

## 10.2 Pourquoi pas de framework PHP

| Critère | Sans framework | Avec framework |
| --- | --- | --- |
| Courbe de reprise | Faible : 6 fichiers Core | Moyenne : conventions à connaître |
| Dépendances | Aucune | Composer, mises à jour, failles |
| Performance | Contrôle direct | Couche supplémentaire |
| Fonctions offertes | À écrire | Fournies |
| Risque | Code maison à maintenir | Dépendance à la communauté |

Le projet est de taille moyenne et son socle est stable. Un framework aurait
apporté peu et ajouté une dépendance. Ce choix se défend pour une équipe d'une
personne ; il se discute pour une équipe de cinq.

## 10.3 Pourquoi PHP

- Présent sur la majorité des hébergements mutualisés.
- Aucun coût de licence.
- Démarrage immédiat, pas de compilation.
- 8.3 apporte les types, les enums et les performances nécessaires.
- Le code est lisible par un développeur junior.

**Limite :** PHP n'est pas le meilleur choix pour les modèles d'IA. La phase 6
ajoute donc Python pour l'entraînement, avec un échange par fichier ou API.

## 10.4 Pourquoi MySQL

- Transactions InnoDB et clés étrangères.
- Vues analytiques.
- Sauvegarde et restauration simples.
- Compétence répandue.
- Compatibilité MariaDB vérifiée.

**Limite :** pas de types JSON avancés ni de recherche plein texte évoluée. Le
projet utilise JSON pour les attributs de variantes, ce qui suffit.

## 10.5 Pourquoi pas de CDN

- L'application doit fonctionner hors ligne et sur un réseau isolé.
- Un CDN ajoute une dépendance, une fuite de données et un risque de panne.
- Les fichiers sont locaux et versionnés.
- Le rendu est immédiat.

## 10.6 Contraintes de version

| Composant | Minimum | Testé |
| --- | --- | --- |
| PHP | 8.1 | 8.3.28 |
| MySQL | 8.0 | 8.4.7 |
| MariaDB | 10.6 | 11.4 (campagne antérieure) |
| Navigateurs | Chrome, Firefox, Edge, Safari récents | Chrome et Firefox |
| Extensions PHP | pdo, pdo_mysql, json, mbstring, curl, openssl | Toutes |

## 10.7 Décisions à revoir

| Décision | Quand la revoir |
| --- | --- |
| Pas de framework | Si l'équipe dépasse 3 développeurs |
| Pas de JWT | Si une application mobile ou un partenaire a besoin d'une API |
| Pas de file de messages | Si un traitement dépasse 5 secondes |
| Pas de multi-tenant | Si l'offre SaaS dépasse 10 clients |
| Chart.js seul | Si les besoins de visualisation augmentent |
| PHP pour l'IA | Si les modèles Python deviennent centraux |
