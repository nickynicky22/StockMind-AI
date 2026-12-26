# 7. Maquettes UI/UX

## 7.1 Sources

| Source | Contenu | Emplacement |
| --- | --- | --- |
| Système de design | Jetons, composants, navigation, accessibilité | `docs/INTERFACE.md` |
| Galerie vivante | Composants rendus dans le navigateur | `resources/dev/styleguide.html` (route `/dev/styleguide.html` si `DEV_DOCS_ENABLED=true`) |
| Maquettes d'écrans | 127 écrans maquettés (HTML statique) | `stitch_stockmind_ai_design_system/` |
| Application réelle | 63 écrans servis par le routeur | `http://127.0.0.1:8080` |

Les maquettes Stitch servent de référence visuelle. L'application livrée est la
source de vérité : elle utilise l'API réelle et les composants du système de
design.

## 7.2 Identité

| Élément | Choix | Raison |
| --- | --- | --- |
| Fond | Gris neutre `#F5F7F8` | Lecture longue, sans fatigue |
| Surfaces | Blanc `#FFFFFF` | Les tableaux dominent |
| Primaire | Bleu pétrole `#12556A` | Sombre, lisible en texte blanc (8,3:1) |
| Accent IA | Violet `#613B99` | Signifie « produit par un modèle » |
| Barre latérale | Claire | Met l'accent sur l'item actif |
| Typographie | Pile système | Aucun téléchargement, rendu immédiat |
| Icônes | Lucide, sprite local | 90 icônes, licence ISC conservée |
| Graphiques | Chart.js local | Courbes et comparaisons prévu/réel |

## 7.3 Palette

### Neutres

| Jeton | Valeur | Usage |
| --- | --- | --- |
| `--surface-1` | `#FFFFFF` | Cartes, tableaux |
| `--surface-2` | `#FBFCFD` | En-têtes de tableau |
| `--surface-3` | `#EDF1F3` | Zones creuses |
| `--bg-app` | `#F5F7F8` | Arrière-plan |
| `--border-1` | `#DDE3E7` | Séparateurs |
| `--border-2` | `#C4CDD3` | Bordures de champs |
| `--text-1` | `#16212A` | Texte principal (16,4:1) |
| `--text-2` | `#4C5A66` | Texte secondaire (7,1:1) |
| `--text-3` | `#667280` | Métadonnées (4,9:1) |

### Primaire

`50 #EAF3F5` · `100 #CFE3E8` · `200 #A3C8D1` · `300 #6FA5B3` · `400 #3F7E90` ·
`500 #23677B` (focus) · `600 #12556A` (action) · `700 #0E4356` (survol) ·
`800 #0B3543`.

### États

| État | Texte | Fond | Bordure |
| --- | --- | --- | --- |
| Succès | `#146C43` | `#EAF5EE` | `#A3D6B9` |
| Avertissement | `#8A5505` | `#FDF4E3` | `#F0CD8A` |
| Danger | `#B3231C` | `#FCEDEC` | `#F0B3AF` |
| Information | `#1A6099` | `#EBF3FA` | `#A8CBEC` |
| Neutre | `#4C5A66` | `#EDF1F3` | `#C4CDD3` |
| IA | `#613B99` | `#F4F1FA` | `#CBB9EA` |

Un thème sombre est disponible. Le choix est appliqué avant les feuilles de
style par `app/views/partials/theme.php`.

## 7.4 Typographie

| Taille | Usage |
| --- | --- |
| 32 px | Indicateur mis en avant |
| 24 px | Valeur de KPI |
| 20 px | Titre de page |
| 17 px | Sous-titre |
| 15 px | Titre de section |
| 14 px | Texte courant |
| 13 px | Cellule, champ |
| 12 px | Métadonnée, badge |

Graisses 400, 500, 600. Chiffres tabulaires pour les quantités et les montants.

## 7.5 Structure

- Barre latérale : 264 px, réduite à 64 px.
- Barre supérieure : 56 px.
- Contenu : largeur maximale 1 560 px.
- Espacements : base 4 px (`--sp-4` à `--sp-64`).
- Contrôles : 28, 34 et 40 px de haut.
- Lignes de tableau : 40 px, 32 px en mode compact.
- Rayons : 3, 4, 6, 8, 12 px.
- Points de rupture : 480, 639, 767, 1023, 1279, 1535 px.

## 7.6 Composants

Boutons (6 variantes, 3 tailles), champs et groupes, validation en ligne,
cases, radios, interrupteurs, pastilles d'état (8), marqueurs de provenance
(3), indicateurs clés, cartes, tableaux (tri, sélection, densité, en-tête
collant), filtres, pagination, fil d'Ariane, onglets, listes de description,
alertes, notes IA avec confiance, notifications, états vide/erreur/chargement,
progression, menus, modales, tiroirs, avatars, barres de répartition.

## 7.7 Règles d'interface

1. **Provenance visible.** `OBSERVÉ`, `ESTIMÉ`, `GÉNÉRÉ PAR IA`. Une prévision
   n'est jamais présentée comme un fait.
2. **Cinq états de stock, un seul vocabulaire.** Physique, réservé, disponible,
   prélevable, bloqué. Mêmes mots et mêmes couleurs partout.
3. **Pas de couleur selon le signe.** Une hausse de stock peut être un surstock.
4. **Une action primaire par écran.**
5. **Accessibilité.** Focus visible, navigation clavier, noms accessibles,
   contraste AA, `prefers-reduced-motion` respecté.
6. **Aucune dépendance externe.** Pas de CDN, pas de police distante, pas
   d'image décorative.
7. **Mobile.** Les tableaux défilent dans leur conteneur. La barre latérale
   devient un panneau sous 1 024 px.

## 7.8 Vérifications déjà faites

| Contrôle | Résultat |
| --- | --- |
| Contrastes mesurés | 52/52 AA |
| Éléments interactifs sans nom | 0 |
| Champs sans libellé | 0 |
| Emoji | 0 |
| Images sans texte alternatif | 0 |
| Débordement à 390 / 1024 / 1440 px | Aucun |
| Erreurs console | 0 |

## 7.9 Reste à faire

- Revue visuelle sur un poste réel : polices Windows, sélecteur de date natif,
  lecteur d'écran.
- Captures d'écran des 63 pages pour la documentation commerciale.
- Déclinaison des maquettes pour la page vitrine.
