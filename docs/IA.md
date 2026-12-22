# Intelligence artificielle — ce que la plateforme sait faire

Ce document décrit la couche IA de StockMind AI : ce qu'elle lit, ce qu'elle
produit, comment l'activer et quelles sont ses limites.

## 1. Principe : l'IA travaille sur les données réelles

L'IA ne reçoit jamais de SQL libre et n'invente pas de chiffre. Elle appelle des
**outils de données nommés**, en lecture seule, chacun protégé par une
permission. Chaque résultat porte sa date d'observation et la liste des tables
lues. Ces sources sont affichées dans l'interface et citées dans la réponse.

| Outil | Données lues | Permission |
| --- | --- | --- |
| `kpis` | Valeur du stock, références, ruptures, seuil, rotation, couverture, taux de service | `dashboard.view` |
| `stock` | Quantités disponibles, seuil minimum, valeur par produit | `stock.view` |
| `ruptures` | Jours de stock restants, probabilité de rupture, quantité conseillée, délai fournisseur | `stock.view` |
| `mouvements` | Entrées, sorties, transferts, valeurs | `movements.view` |
| `achats` | Commandes en retard, montants engagés, réceptions | `purchases.view` |
| `fournisseurs` | Score global, ponctualité, qualité, risque | `purchases.view` |
| `ventes` | Chiffre d'affaires, marge, meilleurs produits, évolution mensuelle | `sales.view` |
| `entrepots` | Valeur et activité par entrepôt | `warehouses.view` |
| `alertes` | Alertes ouvertes et criticité | `alerts.view` |
| `utilisateurs` | Comptes actifs par rôle | `users.view` |
| `anomalies` | Mouvements inhabituels, écarts, commandes bloquées | `ai.anomaly_view` |

Un rôle qui n'a pas la permission ne reçoit pas la donnée : la question du
copilote retombe sur la synthèse de stock autorisée, et l'explication d'un
graphique de direction est refusée.

## 2. Fonctions disponibles

### Copilote conversationnel — `/ai/copilot`

- Questions en langage naturel, historique conservé par utilisateur.
- Détection d'intention locale (rupture, surstock, fournisseurs, ventes,
  entrepôt, prévision, anomalie, procédure…).
- Réponse ancrée : instantané de données + documentation interne (RAG).
- Sources de données et documents cités sous chaque réponse.
- Repli automatique sur le moteur local si Gemini est indisponible.

### Explication des graphiques

Chaque carte KPI du tableau de bord et du rapport IA porte un bouton
« ✦ Expliquer ». Le panneau affiche :

- ce que montre le graphique ;
- la tendance, avec les chiffres et leur source ;
- les causes probables (rupture, saisonnalité, retards fournisseurs) ;
- les actions concrètes et le lien vers la page où agir.

API : `POST /api/ai/explain` avec `{"chart": "ruptures"}`.
Graphiques disponibles : `stock_value`, `ruptures`, `sous_seuil`,
`taux_service`, `capital_immobilise`, `commandes_retard`,
`ruptures_probables`, `score_sante`, `top_produits`.

### Briefing quotidien

Bouton « Briefing IA du jour » sur le tableau de bord, le copilote et le
rapport. Le briefing contient 5 à 8 points calculés sur les données du jour :
alertes, ruptures, commandes en retard, KPI, surstock, anomalies. Gemini rédige
seulement la synthèse ; il ne calcule aucun chiffre.

API : `POST /api/ai/briefing`.

### Suggestions proactives

Le tableau de bord affiche jusqu'à 4 suggestions calculées localement, chacune
avec un lien direct (`/risks`, `/purchases`, `/alerts`, `/anomalies`) et un
niveau de priorité.

La fiche produit affiche un bloc « Conseils IA sur ce produit » : stock
disponible, seuil, ventes des 90 derniers jours, couverture en jours et actions.

API : `GET /api/ai/suggestions` et `GET /api/ai/products/{id}/advice`.

### Prévision, anomalies, simulation, recommandations

- `/risks` : jours de stock restants par produit et classement des urgences.
- `/forecasts` : prévisions de demande.
- `/anomalies` : détection statistique et cycle d'investigation.
- `/ai/simulations` : scénarios « et si » (hausse de demande, délai
  fournisseur) et comparaison.
- `/ai/recommendations` : actions proposées, avec confiance et impact.

### Export

- `GET /api/ai/briefing/export?format=md` : rapport texte téléchargeable.
- `GET /api/ai/briefing/export?format=pdf` : rapport PDF.
- `/reports/ai` : impression ou enregistrement PDF du rapport complet.

## 3. Activation

1. Créer une clé sur [Google AI Studio](https://aistudio.google.com/apikey).
2. Dans `.env` : `GEMINI_API_KEY=…`, `AI_ENABLED=true`,
   `GEMINI_MODEL=gemini-3.5-flash-lite`.
3. Sous Windows/WAMP, garder `AI_CA_BUNDLE=storage/certs/cacert.pem`.
4. Ouvrir `/health` : la ligne « Moteur IA » affiche le fournisseur et le
   modèle actifs.

Sans clé, tout reste utilisable : le moteur local calcule les mêmes chiffres et
produit une réponse déterministe.

## 4. Garde-fous

| Risque | Mesure |
| --- | --- |
| Réponse inventée | Le modèle ne reçoit que les chiffres des outils ; le prompt interdit toute estimation. Une donnée absente est signalée. |
| Donnée hors périmètre | Chaque outil vérifie sa permission ; les graphiques refusent les données non autorisées. |
| Fournisseur lent ou en panne | Délai borné (`AI_TIMEOUT`), deux tentatives sur erreur passagère, repli local systématique. |
| Trop de demandes | Limitation par utilisateur (`AI_RATE_LIMIT_MAX`, 20 par minute) ; message HTTP 429 clair. |
| Erreur technique exposée | Messages traduits : limite atteinte, délai dépassé, clé absente, service surchargé. |
| Coût | Réponses courtes (500 à 900 jetons), appels déclenchés par l'utilisateur. |

## 5. Limites connues

- Les réponses dépendent de la qualité des données enregistrées : un produit
  sans vente sur 90 jours n'a pas de couverture calculable.
- La prévision repose sur l'historique de ventes ; elle ne connaît ni les
  promotions futures ni les événements externes.
- L'IA propose, elle ne déclenche jamais une commande ou un ajustement.
- Le fournisseur gratuit Gemini peut répondre « haute demande » (503) : un
  nouvel essai ou le moteur local prend le relais.
- Les données utilisateurs sont réservées aux rôles habilités ; le copilote ne
  les cite donc pas pour un magasinier.

## 6. Vérifications

```bash
./vendor/bin/phpunit --testsuite Unitaire
composer analyse
```

Les tests couvrent : périmètre des outils par rôle, explication sans donnée,
panne du fournisseur (repli local), fournisseur non configuré, limitation de
débit, message d'erreur compréhensible, briefing sans permission.
