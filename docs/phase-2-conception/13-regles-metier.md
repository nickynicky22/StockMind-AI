# 13. Règles métier

## 13.1 Principe central

**Le stock est un invariant.** Une quantité ne change que par un mouvement
écrit par `StockService`. Aucun contrôleur, aucun écran, aucun autre service ne
modifie directement `stock_items`.

Chaque mouvement contient :
- le produit, l'entrepôt, l'emplacement, le lot éventuel ;
- la quantité et son signe ;
- la quantité avant et après ;
- l'utilisateur ;
- la date ;
- le document d'origine ;
- le motif.

## 13.2 Vocabulaire des quantités

| Terme | Définition |
| --- | --- |
| Physique | Quantité présente dans l'emplacement |
| Réservée | Quantité promise à une commande |
| Disponible | Physique − réservée |
| Prélevable | Disponible hors zones de transit, quarantaine et réception |
| Bloquée | Quantité interdite à la vente (qualité) |
| En transit | Quantité entre deux emplacements |

**Règle :** le stock affiché au commercial est le **prélevable**, pas le
physique. Une zone de quarantaine contient du stock réel qui ne peut pas être
promis.

## 13.3 Règles de stock

1. **RS-01** Une sortie supérieure au disponible est refusée, pas corrigée.
2. **RS-02** Un ajustement sans motif est refusé (422).
3. **RS-03** Un transfert crée deux mouvements liés : sortie source, entrée
   destination.
4. **RS-04** Une réservation ne peut pas dépasser le disponible.
5. **RS-05** Une réservation est idempotente : un second appel ne réserve pas
   deux fois.
6. **RS-06** Une libération rend la quantité disponible.
7. **RS-07** Un blocage qualité retire la quantité du prélevable.
8. **RS-08** Un déblocage la remet dans le prélevable.
9. **RS-09** Toute opération multi-lignes est atomique : en cas d'échec, rien
   n'est écrit.
10. **RS-10** Un mouvement ne peut pas référencer un produit supprimé.

## 13.4 Règles d'entrepôt

1. **RE-01** L'allocation suit le FEFO : le lot dont la péremption est la plus
   proche sort en premier.
2. **RE-02** Un lot expiré n'est pas allouable.
3. **RE-03** Une réception crée une tâche de rangement.
4. **RE-04** Une tâche ne peut être assignée qu'avec la permission
   `wms.assign`. Un magasinier ne peut pas s'auto-assigner.
5. **RE-05** Une ligne de tâche validée écrit un mouvement réel.
6. **RE-06** Une quantité manquante est enregistrée, pas inventée.
7. **RE-07** Une tâche clôturée ne peut plus être modifiée.
8. **RE-08** Le réapprovisionnement de picking propose un transfert depuis le
   stock de réserve.
9. **RE-09** Le cross-docking est proposé quand une réception peut servir
   directement une commande, sans rangement.

## 13.5 Règles d'achat

1. **RA-01** Une demande d'achat passe par une approbation avant de devenir une
   commande.
2. **RA-02** Un rejet exige un motif.
3. **RA-03** Seul un rôle portant `purchases.approve` peut approuver.
4. **RA-04** Une réception peut être partielle.
5. **RA-05** Un écart de quantité ou un rejet qualité est enregistré et
   visible.
6. **RA-06** Seule la quantité conforme entre en stock.
7. **RA-07** Une commande déjà reçue ne peut pas être reçue une seconde fois.
8. **RA-08** Le score fournisseur est expliqué : ponctualité, qualité, service,
   fiabilité, risque.
9. **RA-09** Une période de score est unique par fournisseur.

## 13.6 Règles de vente

1. **RV-01** La disponibilité est vérifiée avant la création de la commande.
2. **RV-02** Le stock est réservé à la création, pas à l'expédition.
3. **RV-03** Si le stock est insuffisant, la commande peut être partielle et un
   reliquat est créé.
4. **RV-04** Une commande expédiée ne peut plus être modifiée.
5. **RV-05** L'expédition génère les mouvements de sortie.
6. **RV-06** Une livraison confirmée clôture la commande.
7. **RV-07** Un retour suit le circuit : demandé → reçu → inspecté → traité.
8. **RV-08** Le traitement d'un retour décide ligne par ligne : remise en stock,
   rebut ou avoir.
9. **RV-09** Seule une quantité acceptée est remise en stock.
10. **RV-10** Un retour clos ne peut plus être retraité (409).

## 13.7 Règles d'inventaire

1. **RI-01** Une campagne fige le stock théorique à son ouverture.
2. **RI-02** Les comptages sont saisis par ligne.
3. **RI-03** Un écart est la différence entre compté et théorique.
4. **RI-04** La validation écrit les mouvements de régularisation avec motif.
5. **RI-05** Une campagne validée ou annulée ne peut plus recevoir de comptage.
6. **RI-06** L'inventaire à l'aveugle masque le stock théorique au compteur.

## 13.8 Règles d'intelligence artificielle

1. **RIA-01** Aucune fonction métier ne dépend de l'IA.
2. **RIA-02** Sans clé Gemini, le copilote répond en mode local.
3. **RIA-03** Une recommandation porte sa justification, sa confiance et son
   impact.
4. **RIA-04** Une décision à fort impact exige une validation humaine.
5. **RIA-05** Une décision traitée ne peut plus être traitée (409).
6. **RIA-06** Une anomalie suit un cycle contrôlé : `NEW`, `CONFIRMED`,
   `INVESTIGATING`, `RESOLVED`, `FALSE_POSITIVE`, `IGNORED`.
7. **RIA-07** Un changement d'état d'anomalie exige un commentaire de
   5 caractères minimum.
8. **RIA-08** Un saut d'étape est refusé (422).
9. **RIA-09** Une anomalie close ne peut plus changer d'état (409).
10. **RIA-10** Chaque changement écrit une entrée d'audit et un événement.

## 13.9 Règles de documents

1. **RD-01** Chaque document a une référence unique et lisible :
   `SO-2026-000123`, `PO-2026-000045`, `GR-2026-000197`, `DL-2026-000873`.
2. **RD-02** Une référence ne se réutilise pas.
3. **RD-03** Un document clôturé est en lecture seule.
4. **RD-04** Un document relié à un mouvement ne peut pas être supprimé.
5. **RD-05** Les montants sont stockés en `DECIMAL`, jamais en flottant.

## 13.10 Règles de sécurité et d'audit

1. **RG-01** Toute action sensible écrit une entrée d'audit avec utilisateur,
   IP, date et diff.
2. **RG-02** Un refus d'accès est journalisé.
3. **RG-03** Un changement de permissions est audité.
4. **RG-04** Le rôle ADMIN ne peut pas être modifié via l'API (409).
5. **RG-05** Un mot de passe provisoire doit être changé avant tout accès.
6. **RG-06** Une session peut être révoquée individuellement.
7. **RG-07** Un compte est verrouillé temporairement après plusieurs échecs.

## 13.11 Règles de cohérence

1. **RC-01** Un lot appartient à un seul produit.
2. **RC-02** Un numéro de série suit un seul cycle de vie.
3. **RC-03** Un emplacement appartient à un seul rack, un rack à une seule
   zone, une zone à un seul entrepôt.
4. **RC-04** Un contact appartient à un fournisseur ou à un client, pas aux
   deux.
5. **RC-05** Une variante appartient à un seul produit parent.
6. **RC-06** Une unité de conversion est cohérente avec l'unité source et
   l'unité cible.

## 13.12 Matrice des transitions

### Anomalie

| Depuis | Vers autorisés |
| --- | --- |
| `NEW` | `CONFIRMED`, `FALSE_POSITIVE` |
| `CONFIRMED` | `INVESTIGATING`, `RESOLVED`, `FALSE_POSITIVE` |
| `INVESTIGATING` | `RESOLVED`, `FALSE_POSITIVE` |
| `RESOLVED` | — |
| `FALSE_POSITIVE` | — |
| `IGNORED` | — |

Le code fait foi : `IntelligenceEngine::anomalyTransitions`.

### Retour client

| Depuis | Vers autorisés |
| --- | --- |
| `REQUESTED` | `APPROVED`, `CANCELLED` |
| `APPROVED` | `IN_TRANSIT`, `CANCELLED` |
| `IN_TRANSIT` | `RECEIVED`, `CANCELLED` |
| `RECEIVED` | `INSPECTED` |
| `INSPECTED` | `PROCESSED` |
| `PROCESSED` | — |
| `CANCELLED` | — |

### Tâche d'entrepôt

`PENDING` → `ASSIGNED` → `IN_PROGRESS` → `COMPLETED`, avec `CANCELLED`
possible avant clôture.

## 13.13 Où vit chaque règle

| Règle | Fichier |
| --- | --- |
| Stock, mouvements, réservations | `app/Services/StockService.php` |
| FEFO, tâches, réappro, cross-docking | `app/Services/WmsService.php` |
| Ventes, retours | `app/Services/SalesService.php` |
| Achats, réceptions, score | `app/Services/PurchasingService.php` |
| KPI, prévisions, anomalies, simulations | `app/Services/AnalyticsService.php` |
| Recommandations, décisions, transitions | `app/Services/Ai/IntelligenceEngine.php` |
| Validation de forme | `app/Core/Validator.php` |
| Garde RBAC | `app/Core/Router.php`, `app/Core/Rbac.php` |

## 13.14 Vérification

Les règles ci-dessus sont couvertes par `cli/test-services.php` (36 tests),
`cli/e2e.php` (141 contrôles) et PHPUnit (87 tests). Une règle sans test est
une règle non garantie.
