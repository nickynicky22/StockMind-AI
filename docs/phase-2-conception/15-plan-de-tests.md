# 15. Plan de tests

## 15.1 Objectif

Prouver que le produit respecte le cahier des charges, que les règles métier
tiennent, que la sécurité résiste et que les parcours réels aboutissent.

Le plan couvre sept suites, du socle jusqu'aux parcours HTTP et aux écrans.

## 15.2 Suites

| Suite | Commande | Contenu | Résultat de référence |
| --- | --- | --- | --- |
| Diagnostic | `php cli/smoke-test.php` | PHP, extensions, connexion, schéma, vues, RBAC, IA, journaux | 12/12 |
| Services | `php cli/test-services.php` | Services métier en transaction annulée | 36/36 |
| Bout en bout | `php cli/e2e.php http://127.0.0.1:8080` | Parcours réels par l'API HTTP | 141 contrôles |
| Sécurité | `php cli/test-security.php` | OWASP, CSRF, en-têtes, mots de passe | 37 vérifications |
| Performance | `php cli/test-perf.php` | Temps de réponse, robustesse | 12 vérifications |
| Écrans | `php cli/screens.php http://127.0.0.1:8080` | 63 écrans, 200/401/403 | 63/63 |
| PHPUnit | `./vendor/bin/phpunit` | Unitaires et intégration | 87 tests, 220 assertions |

## 15.3 Ce que couvre chaque suite

### Diagnostic

- Version de PHP et extensions requises.
- Configuration chargée.
- Connexion à la base et nom de la base.
- 63 tables et 3 vues.
- 129 permissions, 7 utilisateurs, 7 rôles, 26 modules.
- Catalogue d'événements.
- Présence ou absence de la clé Gemini.
- Dossier de journalisation accessible en écriture.

### Services

- Stock : disponibilité, entrée/sortie, refus de stock négatif, ajustement sans
  motif, réservation, blocage, atomicité, traçabilité.
- WMS : FEFO, file de tâches, réapprovisionnement, cross-docking.
- Achats : cycle commande, réception avec écart, scoring.
- Ventes : commande, réservation, expédition, retour.
- Analytique : KPI, ABC/XYZ, risques, surstock, prévisions, anomalies,
  recommandations, simulations.
- IA : RAG documentaire, intention, réponse locale.
- Socle : alertes, événements, RBAC, audit, vues SQL.

### Bout en bout

- Santé et connexion des 7 rôles.
- Mot de passe erroné, accès anonyme, cookie falsifié.
- 65 points de lecture en 200.
- Parcours achats complet.
- Parcours ventes complet.
- Ajustement, blocage, déblocage.
- Inventaire.
- Cycle d'anomalie : 422 commentaire, 422 saut d'étape, 403, 409, historique.
- Comparaison de scénarios : 200, 422, 403.
- Tableaux de bord par rôle.
- Référentiels et formulaires.

### Sécurité

- Authentification, RBAC, anti-force brute.
- CSRF et contrôle d'origine.
- Injections SQL.
- XSS.
- Fuites de données.
- En-têtes et CSP.
- Politique de mot de passe et changement obligatoire.
- Entrées malformées.
- Pagination bornée.
- Audit des connexions.

### Performance

- Neuf endpoints critiques sous le seuil.
- Dix requêtes consécutives stables.
- Pagination bornée.

### Écrans

Pour chaque route GET non API :

- anonyme → 401 ;
- ADMIN → 200 avec document HTML complet ;
- rôle sans permission → 403 ;
- routes paramétrées résolues avec un identifiant réel.

### PHPUnit

- Unitaires : politique de mot de passe, validation, catalogue d'événements,
  en-têtes HTTP.
- Intégration : base réelle, écritures annulées.

## 15.4 Matrice de couverture

| Domaine | Services | E2E | Sécurité | PHPUnit |
| --- | --- | --- | --- | --- |
| Authentification | — | Oui | Oui | Oui |
| RBAC | Oui | Oui | Oui | — |
| Référentiels | Partiel | Oui | Oui | — |
| Stock | Oui | Oui | Oui | — |
| WMS | Oui | Oui | — | — |
| Achats | Oui | Oui | — | — |
| Ventes | Oui | Oui | — | — |
| Inventaire | — | Oui | — | — |
| Analytique | Oui | Oui | — | — |
| IA | Oui | Oui | — | — |
| Administration | — | Oui | Oui | — |
| Écrans | — | Oui | — | — |

## 15.5 Critères d'acceptation

1. Toutes les suites rendent un code de sortie nul.
2. Aucune écriture de test ne dégrade la base de démonstration.
3. Un refus RBAC renvoie 403, jamais une page vide.
4. Un ajustement sans motif renvoie 422.
5. Une anomalie close renvoie 409.
6. Aucune entrée malformée ne produit de 500.
7. `per_page` ne dépasse pas 200.
8. Aucun hash ni clé dans une réponse.

## 15.6 Préparation

```bash
php cli/install.php          # base et jeu de démonstration
php cli/smoke-test.php       # doit afficher 12/12
php -S 127.0.0.1:8080 -t public cli/dev-server.php &
```

Les suites HTTP ont besoin du serveur. `e2e.php` crée de vrais documents : un
stock de démonstration peut s'épuiser après plusieurs exécutions. Remise à
zéro : `php cli/install.php --reset`.

## 15.7 Intégration continue

`.github/workflows/ci.yml` exécute les suites à chaque modification :

1. installation ;
2. diagnostic ;
3. services ;
4. PHPUnit ;
5. serveur de test ;
6. e2e ;
7. sécurité ;
8. performance ;
9. écrans ;
10. archive et `--check`.

## 15.8 Ce qui n'est pas couvert

| Sujet | Raison | Action |
| --- | --- | --- |
| Navigateur réel | Suites HTTP seulement | Revue visuelle manuelle |
| Lecteur d'écran | Non automatisé ici | Test manuel |
| Montée en charge | Suites légères | Test de charge avant production |
| Restauration de sauvegarde | Non automatisée | Test manuel avant pilote |
| Test d'intrusion | Hors périmètre | Prestataire avant commercialisation |
| Mobile natif | Non développé | — |

## 15.9 Défauts connus

- Le parcours ventes dépend du stock de démonstration.
- Les rapports PDF ne sont pas comparés visuellement page à page.
- Les tests ne couvrent pas la latence réseau réelle.

## 15.10 Règle de livraison

Une fonctionnalité n'est livrée que si :

1. elle a un test ou un contrôle automatisé ;
2. les 7 suites passent ;
3. `php cli/package.php --check` passe ;
4. la documentation est à jour.
