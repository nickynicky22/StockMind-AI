# Staging local et tests navigateur

**Date :** 14 décembre 2026
**Environnement :** staging local isolé, `http://127.0.0.1:8081`
**Base :** MySQL 8.4.7, base dédiée `stockmind_ai_staging`
**Outils :** Playwright 1.66.0, axe-core 4.10.3, Chromium 1259, Firefox 162.0,
WebKit 27.2

Ce document décrit le staging local et les tests navigateur, responsive,
accessibilité et multi-navigateurs. Ce n'est **pas** une préproduction réelle :
il n'y a ni domaine, ni HTTPS, ni reverse proxy, ni utilisateur humain.

## 1. Staging local

| Élément | Valeur |
| --- | --- |
| URL | `http://127.0.0.1:8081` |
| Base | `stockmind_ai_staging`, isolée de la base de développement |
| Fichier d'environnement | `.env.staging.local`, non versionné |
| `APP_ENV` | `staging` |
| `APP_DEBUG` | `false` |
| `SESSION_SECURE` | `false`, faute de TLS local |
| `SECURITY_FORCE_PASSWORD_CHANGE` | `false`, comptes de démonstration |
| `AI_ENABLED` | `false`, aucun appel externe |

### Installation

1. Créer la base vide `stockmind_ai_staging`.
2. Lancer `STOCKMIND_ENV_FILE="$PWD/.env.staging.local" php cli/install.php`.
3. Démarrer
   `STOCKMIND_ENV_FILE="$PWD/.env.staging.local" php -S 127.0.0.1:8081 -t public cli/dev-server.php`.
4. Vérifier avec
   `STOCKMIND_ENV_FILE="$PWD/.env.staging.local" php cli/smoke-test.php`.

### Résultat de l'installation

- MySQL 8.4.7, 66 tables, 3 vues, 129 permissions.
- 7 utilisateurs de démonstration.
- Jeu de données complet : produits, stock, achats, ventes, alertes.
- Smoke staging : 12/12.

## 2. Tests multi-navigateurs

Chaque navigateur exécute le même parcours : connexion `admin`, visite des
8 écrans principaux, audit axe sur les 8 écrans, puis contrôle du premier
focus clavier.

| Navigateur | Écrans en 200 | Débordement horizontal | Erreurs console | Violations axe |
| --- | --- | --- | --- | --- |
| Chromium 1259 | 8/8 | 0 | 0 | 0 |
| Firefox 162.0 | 8/8 | 0 | 0 | 0 |
| WebKit 27.2 | 8/8 | 0 | 0 | 0 |
| Chromium, thème sombre | 8/8 | 0 | 0 | 0 |

Écrans testés : `/dashboard`, `/products`, `/stock`, `/purchases`, `/sales`,
`/analytics`, `/users`, `/audit`.

Le titre de page et le titre `h1` sont corrects sur chaque écran. Aucune
requête réseau n'a échoué.

## 3. Tests responsive

| Largeur | Écrans | Débordement horizontal | Erreurs |
| --- | --- | --- | --- |
| 1440 × 900 | 8/8 | 0 | 0 |
| 390 × 844, mobile | 8/8 | 0 | 0 |

La navigation latérale passe en mode compact sur mobile. Aucun écran ne
dépasse la largeur de la fenêtre.

## 4. Accessibilité

Contrôle axe-core avec les règles WCAG 2.0 et 2.1 niveaux A et AA, en thème
clair et en thème sombre.

| Page | Thème clair | Thème sombre |
| --- | --- | --- |
| Connexion | 0 violation | 0 violation |
| 8 écrans applicatifs | 0 violation | 0 violation |

### Corrections faites après le premier audit

Le premier passage a trouvé des contrastes insuffisants et une zone
défilante non accessible au clavier.

| Problème | Correction |
| --- | --- |
| Libellés de groupes de navigation à 3,8:1 | Jetons de texte du chrome passés à `#94A3B8` |
| Barre supérieure en thème clair illisible | Jetons sombres fixés sur `.app-sidebar` et `.app-topbar` |
| Recherche globale blanche sur fond clair | Fond de champ passé à `--surface-2` |
| Badge Copilot IA à 3,3:1 en thème clair | Cyan du chrome fixé à `#48E0E8` |
| Télémétrie de la barre latérale à 2,36:1 | Fond opaque et libellé `#94A3B8` |
| Textes secondaires du thème sombre à 3,6–3,9:1 | `--text-3` passé à `#94A3B8` |
| Bouton principal blanc sur bleu à 3,97:1 | Fond du bouton passé à `#2563EB` |
| Pastilles info et danger à 3,9–4,2:1 | `--state-info` et `--state-danger` éclaircis |
| Lien de mot de passe oublié à moins de 4,5:1 | `--text-link` éclairci en thème sombre |
| Zone de contenu défilante non focalisable | `tabindex="0"` sur `<main id="main">`, 39 vues |

Le lien d'évitement « Aller au contenu » reçoit le premier focus dans Chromium
et Firefox. WebKit ne place pas le focus sur les liens au premier `Tab` par
défaut : c'est un réglage de Safari, pas un défaut de la page. La navigation au
clavier reste possible.

## 5. Limites

- Aucun HTTPS, domaine, certificat ou reverse proxy : les contrôles TLS,
  cookie `Secure` et HSTS derrière proxy ne sont pas testés.
- Aucun utilisateur humain : les tests d'usage restent à faire
  (`09-tests-utilisateurs.md`).
- Aucun test de charge, ni sur mobile réel, ni sur réseau lent.
- Un seul niveau de zoom et deux largeurs d'écran seulement.
- L'audit axe ne remplace pas un audit d'accessibilité manuel avec lecteur
  d'écran.
