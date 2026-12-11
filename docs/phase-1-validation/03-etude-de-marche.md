# 3. Étude de marché

**Date des sources :** juin à novembre 2026. Les prix sont indicatifs et
changent : vérifier sur le site de chaque éditeur avant toute décision.

## 3.1 Taille et dynamique du marché

- Le marché mondial des logiciels et plateformes de chaîne logistique représente
  **plus de 30 milliards d'euros**, porté par la transformation numérique, le
  cloud et l'intelligence artificielle (Xerfi, juin 2026).
- En France, le paysage mêle éditeurs internationaux (SAP, Oracle, Blue Yonder,
  Transporeon, WiseTech) et acteurs français (Akanea, Generix Group, Hardis
  Group).
- La tendance est à l'intégration du WMS avec l'ERP et le cloud, et à
  l'optimisation prédictive. C'est exactement la zone occupée par StockMind AI.

Sources :
- Xerfi, *Le marché des logiciels et plateformes supply chain* (04/06/2026) —
  https://www.xerfi.com/presentationetude/le-marche-des-logiciels-et-plateformes-supply-chain_sae33
- France Num, *Gestion des stocks : l'ERP, la solution idéale pour un pilotage
  unifié* (31/08/2026) —
  https://www.francenum.gouv.fr/guides-et-conseils/pilotage-de-lentreprise/logiciels-de-gestion-dentreprise/gestion-des-stocks

## 3.2 Concurrents

### Comparatif synthétique

| Solution | Famille | Prix public indicatif | Force | Faiblesse face à StockMind AI |
| --- | --- | --- | --- | --- |
| **Odoo Inventory** | ERP open source modulaire | 0 € en application seule, puis 19,90 à 37,90 € HT/utilisateur/mois | Très large couverture, écosystème d'intégrateurs, gratuit pour démarrer | Coût qui grimpe avec les modules et les sièges ; configuration complexe ; WMS moins profond |
| **Sage 100 Gestion commerciale** | Gestion commerciale PME | dès ~64 € HT/mois, sur devis | Standard des PME françaises, réseau de revendeurs, compta intégrée | Courbe d'apprentissage longue ; WMS et IA limités ; licence et intégrateur |
| **EBP Gestion commerciale** | Gestion commerciale | sur devis | Chaîne commerciale complète, transfert comptable | Trop riche pour une très petite structure ; pas de WMS détaillé |
| **SAP Business One** | ERP | à partir de 4 995 € HT (pack de démarrage) | Centralisation, sécurité, robustesse | Coût et complexité de personnalisation ; projet lourd |
| **Microsoft Dynamics 365 Business Central** | ERP | ~168,50 € HT/utilisateur/mois | Prévision de demande, intégration Microsoft | Coût par utilisateur élevé ; dépendance à l'écosystème Microsoft |
| **Hardis Reflex WMS** | WMS français | sur devis | Référence française, plus de 1 000 entrepôts, intégrateurs | Projet lourd, réservé aux ETI et grands comptes |
| **Generix WMS** | WMS/SCM | sur devis | Couverture avancée, voice picking, 3PL | Complexité et coût ; surdimensionné pour une PME |
| **Akanea WMS Xtent** | WMS 100 % web | sur devis | Réception à expédition, traçabilité, PME/ETI | Projet et coût d'intégration ; pas d'IA intégrée native |
| **Monstock** | SaaS stock français | dès 14,90 € HT/mois + 9,90 € par utilisateur | Prix d'entrée faible, mobile et scan | Périmètre plus étroit : peu d'achats, pas de WMS FEFO complet, pas d'IA décisionnelle |
| **Zoho Inventory** | SaaS stock e-commerce | gratuit puis ~29 $/mois | Multicanal, API, mobile | Peu personnalisable ; faible sur la traçabilité industrielle |
| **Dolibarr** | ERP open source | 0 € en auto-hébergé | Open source, données maîtrisées | Modules stock/WMS limités ; pas d'IA intégrée |
| **Stock It Easy** | SaaS stock | gratuit puis sur devis | Prise en main immédiate, multi-entrepôts | Fonctions avancées limitées |
| **Katana** | SaaS fabrication | gratuit jusqu'à 30 références puis sur devis | Adapté aux marques qui assemblent | Peu adapté au négoce multi-entrepôts |

Sources :
- Dashdoc, *Logiciels de gestion de stock : comparatif 2026* (29/07/2026) —
  https://www.dashdoc.com/fr/blog/logiciels-de-gestion-de-stock-le-comparatif-2026
- Le Journal de la Tech, *Meilleurs logiciels de gestion de stock* (10/11/2026) —
  https://lejournaldelatech.fr/saas-logiciels/meilleur-logiciel-gestion-stock-2026
- La Fabrique du Net, *Quel logiciel choisir pour gérer la logistique* (16/03/2026) —
  https://www.lafabriquedunet.fr/logiciels/gestion/logistique/logistique-pme
- Travail & Industrie, *WMS 2026 : les 5 logiciels leaders en France* (29/04/2026) —
  https://travail-industrie.com/blog/article-titre/wms-warehouse-management-system-5-logiciels-leaders-france
- KLS-Concept, *Comparatif logiciels de gestion de stock PME 2026-2027* (18/07/2026) —
  https://kls-concept.com/comparatif/logiciels-gestion-stock-pme-2026

## 3.3 Positionnement retenu

StockMind AI se place **entre le logiciel de gestion commerciale et le WMS
spécialisé** :

- plus profond qu'un Odoo Inventory standard sur l'entrepôt (FEFO, tâches,
  cross-docking, inventaire ABC) ;
- plus abordable qu'un Hardis Reflex ou un Generix WMS ;
- plus intelligent qu'un Monstock ou un Stock It Easy (prévisions, anomalies,
  recommandations, simulations) ;
- plus simple à héberger qu'un ERP complet : LAMP standard, pas de licence par
  siège.

**Case vide visée :** « WMS + analytique + IA, auto-hébergé, sans coût par
utilisateur, pour PME de 10 à 250 salariés. »

## 3.4 Forces, faiblesses, opportunités, menaces

| | |
| --- | --- |
| **Forces** | Périmètre large déjà livré ; traçabilité forte ; IA avec repli local ; coût d'exploitation faible ; français ; 129 permissions ; tests automatisés |
| **Faiblesses** | Notoriété nulle ; un seul mainteneur ; pas de mobile natif ; pas d'EDI ni de comptabilité ; pas encore de clients de référence |
| **Opportunités** | Lassitude des licences par siège ; demande d'IA concrète ; exigences de traçabilité ; PME mal servies entre tableur et WMS lourd |
| **Menaces** | Odoo descend en prix et monte en fonctions ; éditeurs SaaS intègrent l'IA ; cycle de vente long ; risque de dépendance à Gemini ; RGPD et hébergement |

## 3.5 Conclusion de marché

Le marché existe et croît. La concurrence est dense, mais aucune offre grand
public ne combine **WMS opérationnel, analytique avancée, IA explicable et
auto-hébergement sans licence par utilisateur** à ce niveau de prix.

La différenciation est crédible. Elle n'est pas encore prouvée commercialement :
il faut des entretiens et un pilote avant d'engager des coûts de
commercialisation.
