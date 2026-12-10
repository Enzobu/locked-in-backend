# Factures, avoirs, TVA et reversements (#91, #98)

Module `Payment`. Ce document décrit les décisions prises et le fonctionnement :
qui facture, comment les numéros sont attribués, quand une facture ou un avoir
est émis, et comment les sociétés qui exploitent les casiers sont payées.

## Décisions

### Qui vend : la plateforme (#91)

**La plateforme est le vendeur** (*merchant of record*). Les paiements Stripe
sont encaissés sur son compte (#83) : c'est donc elle qui émet les factures, en
son nom, avec ses mentions légales (variables `INVOICE_SELLER_*`, voir
[Configuration](#configuration)).

La société qui exploite le casier est enregistrée sur chaque facture
(`company`). Elle sert aux rapports de chiffre d'affaires et aux reversements,
mais n'apparaît pas comme vendeur.

Alternative écartée : faire facturer chaque société (mandat de facturation).
Il faudrait une série de numéros, des mentions et un régime de TVA par
société, et Stripe devrait encaisser pour leur compte (*direct charges*).
Cette alternative reste possible plus tard sans changer les tables : la
facture garde déjà la société et une copie des données du vendeur.

### Reversements : Stripe Connect, *separate charges and transfers* (#98)

- **Comptes connectés Express**, contrat de service `recipient`, capacité
  `transfers` uniquement. La société ne reçoit pas de paiements des clients :
  elle reçoit des virements de la plateforme. Stripe se charge de la
  vérification d'identité (KYC) et des coordonnées bancaires dans son
  formulaire d'onboarding hébergé. Aucune donnée bancaire n'est stockée chez
  nous.
- **Les paiements ne changent pas** : ils restent sur le compte de la
  plateforme (`StripePaymentGateway` n'est pas modifié). Un incident Connect ne
  bloque donc jamais une réservation.
- **Un reversement par société et par mois** :
  `ventes TTC − avoirs TTC − commission + report du mois précédent`.
- **Commission** : 15 % par défaut (`PayoutAccount::DEFAULT_COMMISSION_BASIS_POINTS`,
  1500 points de base). Un admin la fixe par société. Elle est calculée sur le
  net TTC, arrondie au centime le plus proche (demi vers le haut). Le taux est
  recopié sur le reversement au moment de sa création : un changement ne
  modifie pas les mois déjà calculés.
- **Report** : un montant inférieur à 1 € (`Payout::MINIMUM_TRANSFER_CENTS`),
  ou négatif (remboursements supérieurs aux ventes), n'est pas viré. Il est
  ajouté au reversement suivant (statut `carried_over`).

Alternatives écartées :

- *Destination charges* (`transfer_data`) : chaque paiement dépend du compte
  connecté de la société (un compte restreint bloque les paiements), et il
  faut annuler le virement à chaque remboursement.
- Virements manuels hors Stripe : il faudrait stocker des IBAN, et rien ne
  serait automatisé ni rapproché.

## Numérotation

| Série | Documents | Format |
|---|---|---|
| `FA-<année>` | factures | `FA-2026-000001` |
| `AV-<année>` | avoirs | `AV-2026-000001` |

- **Sans trou** : le compteur (`invoice_sequence`, une ligne par série) est
  incrémenté **dans la transaction qui enregistre le document**
  (`INSERT IGNORE` puis `UPDATE … SET last_number = LAST_INSERT_ID(last_number + 1)`,
  verrou de ligne jusqu'au commit). Si l'enregistrement échoue, le compteur est
  annulé avec lui. Deux émissions simultanées s'attendent sur le verrou.
- L'année est celle de la date d'émission dans `APP_TIMEZONE` (Europe/Paris) :
  un document émis le 1er janvier à 0 h 30 heure de Paris ouvre la série de la
  nouvelle année.
- Un document n'est jamais modifié ni supprimé. Une erreur se corrige par un
  avoir.

## TVA

- Taux : 20 % (`VatRate::LOCKER_RENTAL`, location de casier = prestation de
  services, taux normal). Il est recopié sur chaque document.
- Les prix sont TTC (ceux payés par le client). HT = TTC / 1,2 arrondi au
  centime (demi vers le haut), TVA = TTC − HT : HT + TVA vaut toujours
  exactement le montant payé (`VatBreakdown`).
- La réservation expose aussi le détail prévu : `plannedAmountExcludingTaxCents`,
  `plannedVatAmountCents` et `vatRateBasisPoints` (`GET /api/reservations`).

## Mentions légales

Le PDF (toujours en français) contient les mentions obligatoires d'une facture
entre professionnels et particuliers (CGI art. 242 nonies A, C. com. L441-9) :

- numéro unique et date d'émission ;
- vendeur : dénomination, forme juridique et capital, adresse, SIREN, RCS,
  numéro de TVA intracommunautaire ;
- client : nom, email, et adresse s'il en a une ;
- désignation, période de la prestation, quantité, prix unitaire HT, taux de
  TVA, totaux HT, TVA et TTC ;
- catégorie de l'opération (prestation de services) ;
- facture acquittée (payée par carte à la réservation), aucun escompte ;
- sur un avoir : le numéro et la date de la facture d'origine.

Les pénalités de retard et l'indemnité forfaitaire de 40 € ne concernent que
les factures entre professionnels qui ne sont pas encore payées. Elles ne
figurent pas sur ces factures, qui sont toujours acquittées.

Une copie des données du vendeur et du client est enregistrée sur le document
(colonnes JSON). Un PDF téléchargé plus tard est identique à l'original, même
si le client change de nom ou si la plateforme déménage.

## Quand un document est émis

`InvoiceIssuer::issueDue()` regarde une réservation (verrouillée) et émet ce
qui manque. Il est idempotent : chaque document a une clé unique
(`document_key`). Relancer l'émission n'en crée jamais de second.

| Document | Condition |
|---|---|
| Facture de la réservation | paiement initial réussi, et réservation `CONFIRMED`, `ACTIVE` ou `COMPLETED` (ou `CANCELLED` sans remboursement : annulée après le début) |
| Facture du dépassement | paiement du dépassement réussi, réservation clôturée |
| Avoir | remboursement réussi : la part de `refundAmountCents` (plafonnée au montant facturé) qui n'est pas encore couverte par un avoir |

- **Un paiement arrivé après l'annulation ou l'expiration** n'est jamais
  facturé. Il est remboursé automatiquement (#76) : facturer puis créer un avoir
  n'aurait aucun sens.
- **Remboursement partiel puis total** : un avoir par remboursement, chacun pour
  le montant nouvellement remboursé.
  Les remboursements du support (#88, `POST /api/admin/reservations/{id}/refund`,
  ou résolution d'un incident) suivent la même règle : le total remboursé de la
  réservation augmente, l'avoir couvre la différence.

### Déclencheurs

1. **Webhook Stripe** : après un événement de paiement ou de remboursement
   traité (et enregistré), `SyncInvoices::forPayment()` émet les documents dans
   sa propre transaction. Une erreur est journalisée en `critical` mais ne fait
   pas échouer le webhook, car l'événement est déjà traité.
2. **`app:invoices:sync [--days=7]`**, toutes les heures (filet de sécurité) :
   émet ce qui manque pour les réservations modifiées pendant la période
   (`--days=0` pour toutes). Elle renvoie aussi les emails qui n'ont pas pu
   partir (document émis depuis plus de 10 minutes, jamais envoyé). Le
   dépassement payé par la tâche `retry-overtime` est facturé par ce passage.

## Email et téléchargement

- **Email** (`invoice_issued`, `credit_note_issued`) dans la langue du client,
  avec le PDF en pièce jointe (voir [emails.md](emails.md)). `emailedAt` est
  renseigné une fois l'email envoyé. Un client anonymisé (#66) ne reçoit rien.
- **Client** : `GET /api/invoices` (filtre `reservationId`),
  `GET /api/invoices/{id}`, `GET /api/invoices/{id}/pdf`. Seulement ses propres
  documents : ceux d'un autre client sont introuvables (404).
- **Back office** : `GET /api/admin/invoices` (filtres `companyId`,
  `reservationId`, `type`), `/{id}`, `/{id}/pdf`, et
  `POST /api/admin/invoices/{id}/send` (renvoi au client, 409 s'il est
  anonymisé). Un opérateur ne voit que les documents de sa société.
- Le PDF est rendu à la demande par dompdf (PHP pur, police DejaVu Sans), à
  partir des données enregistrées. Il n'est pas stocké. Réponse en
  `attachment`, `Cache-Control: private, no-store`.

## Reversements (#98)

### Compte de reversement d'une société

| Statut | Signification |
|---|---|
| `not_created` | pas encore de compte Stripe |
| `onboarding` | compte créé, formulaire Stripe pas encore terminé |
| `active` | virements possibles |
| `restricted` | Stripe demande des informations ou a suspendu les virements |

Endpoints (admin, ou opérateur de la société) :

- `GET /api/admin/payout-accounts`, `GET /api/admin/payout-accounts/{companyId}` :
  statut et commission.
- `POST /api/admin/payout-accounts/{companyId}/onboarding-link` : crée le compte
  connecté au premier appel (clé d'idempotence `payout-account-company-{id}`) et
  renvoie un lien Stripe à usage unique. Retour vers
  `BACKOFFICE_APP_URL/companies/{id}/payouts?onboarding=return` (ou
  `=refresh` si le lien a expiré : le front redemande un lien).
- `POST /api/admin/payout-accounts/{companyId}/refresh` : relit le statut chez
  Stripe.
- `PUT /api/admin/payout-accounts/{companyId}/commission` (`ROLE_ADMIN`
  uniquement) : `{"commissionRateBasisPoints": 1500}`, de 0 à 10000.
- Stripe injoignable : 503. Requête refusée par Stripe : 502, sans le message
  technique (il est dans les logs).

**Statut sans webhook Connect** : un webhook Connect demanderait un second
point de terminaison avec un autre secret. Le statut est donc relu à la
demande (`refresh`, et au retour de l'onboarding) et par `app:payouts:run`
avant chaque virement à un compte qui n'est pas encore actif.

### Calcul et virement : `app:payouts:run [--month=AAAA-MM]`, chaque jour

1. Pour le dernier mois complet (dans `APP_TIMEZONE`), crée un reversement pour
   chaque société qui a des factures ou des avoirs émis ce mois-là et pas
   encore de reversement pour ce mois. Les montants viennent des documents
   émis, pas des réservations. Un avoir émis après un reversement est déduit du
   suivant.
2. Vire chaque reversement `pending` ou `failed` dès que le compte de la
   société est `active`. Le virement porte la clé d'idempotence `payout-{id}` :
   une nouvelle tentative ne paie jamais deux fois. Stripe injoignable : le
   reversement reste à virer. Virement refusé : `failed` avec le code Stripe,
   et nouvelle tentative au passage suivant.

Lecture : `GET /api/admin/payouts` (filtre `companyId`),
`GET /api/admin/payouts/{id}`.

### Chiffre d'affaires

`GET /api/admin/revenue?from=AAAA-MM-JJ&to=AAAA-MM-JJ[&companyId=]` (par
défaut : le mois en cours) : par société, ventes, avoirs et net (HT, TVA et
TTC), commission et part de la société,
calculés à partir des documents émis sur la période (dates incluses, dans
`APP_TIMEZONE`). 400 si une date est invalide ou si `to` précède `from`.

## Configuration

| Variable | Exemple | Rôle |
|---|---|---|
| `INVOICE_SELLER_NAME` | `Locked In SAS` | dénomination du vendeur |
| `INVOICE_SELLER_LEGAL_STATUS` | `SAS au capital de 1 000 €` | forme juridique et capital |
| `INVOICE_SELLER_ADDRESS` | `1 rue …, 75001 Paris` | siège |
| `INVOICE_SELLER_SIREN` | `123456789` | SIREN |
| `INVOICE_SELLER_REGISTRATION` | `RCS Paris 123 456 789` | immatriculation |
| `INVOICE_SELLER_VAT_NUMBER` | `FR12123456789` | TVA intracommunautaire |
| `INVOICE_SELLER_EMAIL` | `facturation@…` | contact affiché sur le document |

`.env` contient des valeurs de développement. En production, elles sont
obligatoires (`compose.prod.yml` refuse de démarrer sans elles). Connect
utilise la même clé `STRIPE_SECRET_KEY` que les paiements.

## Limites connues et suite

- **À valider en mode test Stripe** avec une vraie clé : la création d'un
  compte Express avec le contrat `recipient` et la seule capacité `transfers`
  (le pays de la société doit l'accepter ; pour une société française, c'est
  le cas), puis un virement. L'adapter est testé contre une fausse couche HTTP.
- Pas de webhook Connect (`account.updated`) : le statut est relu à la demande
  et par la tâche quotidienne.
- Un remboursement qui échoue **après** l'émission de son avoir n'est pas
  annulé (un avoir n'est émis qu'une fois le remboursement réussi ; ce cas
  ne se produit que si Stripe revient sur un remboursement réussi).
- Le remboursement d'un dépassement (fait à la main dans Stripe) ne génère pas
  d'avoir : aucun flux de l'application ne rembourse un dépassement.
- L'export RGPD (#66) ne contient pas encore les factures. Elles sont
  conservées 10 ans (C. com. L123-22), y compris après l'anonymisation du
  client, avec la copie de ses données faite à l'émission.
- Pas de relevé de commission (auto-facturation de la commission à la
  société) : le reversement et le rapport de chiffre d'affaires donnent les
  montants, le document reste à produire si la comptabilité le demande.
