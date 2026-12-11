# 1. Cahier des charges

## 1.1 Objet

StockMind AI est une plateforme web de gestion des stocks et de la chaîne
logistique. Elle couvre les référentiels, l'entrepôt, les achats, les ventes,
les inventaires, l'analytique et l'intelligence artificielle.

Ce document fixe le périmètre, les exigences fonctionnelles et non
fonctionnelles, les contraintes et les critères d'acceptation.

## 1.2 Contexte et besoin

Les PME de négoce, distribution et e-commerce gèrent souvent leur stock dans un
tableur ou un logiciel de facturation. Elles subissent des écarts de stock, des
ruptures, du surstock et une traçabilité incomplète. Les WMS spécialisés sont
chers et demandent un projet lourd.

La plateforme doit offrir un socle fiable, traçable et abordable, sans licence
par utilisateur.

## 1.3 Acteurs

| Acteur | Rôle |
| --- | --- |
| Visiteur | Accède à la page de connexion uniquement |
| Utilisateur authentifié | Accède selon ses permissions |
| Administrateur | Gère comptes, rôles, paramètres, audit |
| Direction | Consulte KPI, risques, décisions |
| Responsable stock | Pilote stock, mouvements, inventaires |
| Magasinier | Exécute les opérations d'entrepôt |
| Acheteur | Gère demandes, commandes, réceptions |
| Commercial | Gère commandes clients, livraisons, retours |
| Analyste | Analyse données, KPI, prévisions |
| Fournisseur d'IA | Service externe facultatif (Gemini) |

## 1.4 Périmètre fonctionnel

### Référentiels (RF-01 à RF-07)

- **RF-01** Gérer les produits : SKU, nom, description, catégorie, marque,
  unité, prix, seuils, suivi par lot ou numéro de série.
- **RF-02** Gérer les variantes de produit et les codes-barres.
- **RF-03** Gérer les catégories, marques, unités et conversions.
- **RF-04** Gérer les fournisseurs, clients, contacts et contrats.
- **RF-05** Gérer les sites, entrepôts, zones, racks et emplacements.
- **RF-06** Gérer les lots, dates de péremption et numéros de série.
- **RF-07** Rechercher, filtrer, paginer et exporter chaque référentiel.

### Stock (RF-08 à RF-13)

- **RF-08** Afficher le stock consolidé par produit, entrepôt et emplacement.
- **RF-09** Distinguer quantité physique, réservée, disponible, prélevable,
  bloquée et en transit.
- **RF-10** Enregistrer tout mouvement avec quantité avant/après, utilisateur,
  document d'origine et motif.
- **RF-11** Refuser tout mouvement qui rendrait le stock négatif.
- **RF-12** Réaliser des ajustements motivés, des transferts et des blocages
  qualité.
- **RF-13** Réserver et libérer du stock pour une commande.

### Entrepôt (RF-14 à RF-19)

- **RF-14** Réceptionner une commande fournisseur avec contrôle qualité.
- **RF-15** Ranger les quantités reçues dans un emplacement.
- **RF-16** Allouer le stock en FEFO (premier expiré, premier sorti).
- **RF-17** Générer, assigner, démarrer et clôturer des tâches d'entrepôt.
- **RF-18** Prélever, coliser et expédier une commande client.
- **RF-19** Proposer le réapprovisionnement du picking et le cross-docking.

### Achats (RF-20 à RF-24)

- **RF-20** Créer une demande d'achat et la soumettre à approbation.
- **RF-21** Approuver ou rejeter une demande avec motif.
- **RF-22** Émettre une commande fournisseur depuis une demande approuvée.
- **RF-23** Réceptionner tout ou partie d'une commande, avec écarts et rejets.
- **RF-24** Calculer et expliquer un score fournisseur.

### Ventes (RF-25 à RF-30)

- **RF-25** Créer une commande client avec vérification de disponibilité.
- **RF-26** Réserver le stock réel à la création, de façon idempotente.
- **RF-27** Générer une tâche de prélèvement et suivre son exécution.
- **RF-28** Expédier, créer une livraison et confirmer la réception client.
- **RF-29** Gérer les reliquats et les commandes non servies.
- **RF-30** Gérer les retours clients : réception, inspection, traitement,
  remise en stock ou rebut.

### Inventaire (RF-31 à RF-33)

- **RF-31** Ouvrir une campagne : complet, tournant, ponctuel, ABC ou à
  l'aveugle.
- **RF-32** Figer le stock théorique et saisir les comptages.
- **RF-33** Valider les écarts et régulariser le stock avec traçabilité.

### Analytique et IA (RF-34 à RF-40)

- **RF-34** Afficher les KPI : valeur du stock, taux de service, rotation,
  ruptures, surstock.
- **RF-35** Classer les références en ABC/XYZ.
- **RF-36** Prévoir la demande avec un modèle local, et avec Gemini si une clé
  est configurée.
- **RF-37** Détecter les anomalies et suivre leur cycle d'investigation.
- **RF-38** Générer des recommandations justifiées, avec confiance et impact.
- **RF-39** Soumettre les décisions à fort impact à une validation humaine.
- **RF-40** Simuler des scénarios *what-if* et comparer 2 à 4 scénarios.

### Administration (RF-41 à RF-45)

- **RF-41** Gérer les utilisateurs, les rôles et les 129 permissions.
- **RF-42** Imposer le changement du mot de passe provisoire.
- **RF-43** Journaliser les actions sensibles avec utilisateur, IP et diff.
- **RF-44** Afficher la santé applicative et les indicateurs de sécurité.
- **RF-45** Exporter les tableaux de bord en PDF et les listes en CSV/Excel.

## 1.5 Exigences non fonctionnelles

| Code | Exigence | Critère |
| --- | --- | --- |
| RNF-01 | Performance | Endpoints critiques < 1 000 ms ; analytique < 1 500 ms |
| RNF-02 | Disponibilité | Reprise après sauvegarde en moins d'une heure |
| RNF-03 | Sécurité | OWASP Top 10 couvert, 0 faille critique connue |
| RNF-04 | Accessibilité | WCAG 2.2 AA sur les contrastes et le clavier |
| RNF-05 | Compatibilité | PHP 8.1+, MySQL 8.4, MariaDB 11.4, navigateurs modernes |
| RNF-06 | Responsive | 390 px à 1920 px sans débordement de page |
| RNF-07 | Observabilité | Journal applicatif, audit, santé, événements |
| RNF-08 | Maintenabilité | PSR-4, services testables, aucune règle métier dans le contrôleur |
| RNF-09 | Souveraineté | Auto-hébergement possible, aucune dépendance obligatoire à un SaaS |
| RNF-10 | Traçabilité | 100 % des mouvements avec utilisateur et motif |
| RNF-11 | Sauvegarde | Sauvegarde et restauration testées |
| RNF-12 | Documentation | Installation, guide utilisateur, API, déploiement |

## 1.6 Contraintes

- **Techniques :** pas de framework PHP, pas de CDN, pas de bibliothèque JS
  lourde. Chart.js est le seul composant graphique.
- **Base de données :** MySQL 8.4 cible, MariaDB 11.4 vérifié.
- **Hébergement :** LAMP standard, serveur Linux en production.
- **Réglementaires :** RGPD, journal d'audit, contrôle d'accès.
- **Ressources :** un mainteneur principal.
- **Délais :** phase 6 et commercialisation restantes.

## 1.7 Hors périmètre

- Comptabilité générale et paie.
- GPAO : nomenclature, ordres de fabrication, planning d'atelier.
- TMS : tournées, frais de transport.
- Paiement en ligne et caisse.
- EDI transporteur et facturation électronique.
- Application mobile native (le web responsive est livré).
- Multi-sociétés.

## 1.8 Critères d'acceptation

Le produit est accepté si :

1. `php cli/smoke-test.php` renvoie 12/12 sur une base installée.
2. Les 7 suites de tests passent avec un code de sortie nul.
3. Les 63 écrans répondent 200 pour ADMIN, 401 sans session et 403 pour un rôle
   sans permission.
4. Un parcours complet achat → réception → stock, puis commande → réservation →
   prélèvement → expédition → livraison, aboutit sans erreur.
5. Un ajustement sans motif est refusé en 422.
6. Un accès non autorisé est refusé en 403, même si le bouton est masqué.
7. `php cli/package.php --check` ne signale aucune anomalie.

## 1.9 Livrables associés

Ce cahier des charges est complété par les documents 02 à 16 du dossier
`docs/phase-2-conception/` et par la documentation d'exploitation du dépôt.
