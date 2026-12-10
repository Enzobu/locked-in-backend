# Architecture du backend

Le backend est un **monolithe modulaire** avec un découpage hexagonal léger. Le code est rangé par contexte métier (module), puis par couche. La cible et les décisions sont décrites dans l'epic #101 ; ce document décrit la structure en place et les règles à respecter.

La migration vers cette structure est terminée (#102 à #109) : chaque module suit le [modèle de référence](#modèle-dapi-référence--identity), aucune entité n'est exposée directement, la baseline deptrac est vide et le backend ne sert que des API (l'API admin [remplace](#api-admin-108) l'ancien back office Twig, supprimé par #109). Les écarts qui restent sont listés dans [Écarts connus](#écarts-connus).

## Modules

| Module | Responsabilité | Contenu actuel |
|---|---|---|
| `Identity` | Comptes, authentification, JWT, RGPD | `User`, `Customer`, `Address`, `AccountToken` (jetons à usage unique envoyés par email), `RefreshToken` et service `RefreshTokens` (sessions, #67), cas d'usage `RegisterCustomer`, `VerifyCustomerEmail`, `ResendEmailVerification`, `RequestPasswordReset`, `ResetPassword`, `ChangeCustomerPassword`, `UpdateCustomerProfile`, `ConfirmCustomerEmailChange`, `AdminChangeCustomerEmail`, `DeleteCustomerAccount`, `AnonymizeCustomer`, `ExportCustomerData`, `PurgeDeactivatedCustomers`, `SetCustomerPassword`, `CreateBackOfficeUser`, `UpdateBackOfficeUser` et `ChangeAccountActivation`, port `AccountMailerInterface` et son adapter Symfony Mailer, port `PaymentCustomerProfileSyncInterface` (implémenté par `PaymentCustomerProfileSync` dans `Payment`), périmètre admin `AdminScope`, ressources API `Customer`, `Password`, `Session` et `BackOfficeUser` (DTO), ressources admin `AdminCustomer`, `AdminUser`, `AdminPassword` et `AdminSession`, commande de purge, user checker, garde du type de compte et de la version de session JWT, handler d'échec de login, limiteur des endpoints publics |
| `Catalog` | Offre de casiers | `Company`, `LockerBay` (et son adresse `LockerBayAddress`), `Locker`, `Specification`, `LockerStatus`, port `LockerAvailabilityInterface` (disponibilité lue chez `Booking`, #94), interfaces de persistance (`Company`, `LockerBay`, `Locker`, `Specification`), cas d'usage `CreateCompany`, `UpdateCompany`, `CreateLockerBay`, `UpdateLockerBay`, `ChangeLockerBaySettings`, `CreateLocker`, `UpdateLocker`, `CreateSpecification`, `UpdateSpecification` et `DeleteSpecification` (#89), ressources API en lecture seule `LockerBay` (recherche et stock, #94), `LockerBayAvailability`, `Locker` et `Specification` (DTO), requête agrégée `LockerBayCatalogQuery`, ressources admin `AdminCompany`, `AdminLockerBay`, `AdminLocker` (avec l'état en direct, #89) et `AdminSpecification` (#89) |
| `Booking` | Réservations | `Reservation` (transitions d'état), `ReservationStatus`, tarification, disponibilité (`ReservationAvailabilityChecker`, et `CatalogLockerAvailability` qui implémente le port de `Catalog`), synchronisation du statut des casiers, cas d'usage `CreateReservation`, `CancelReservation`, `CloseReservation`, `ExpireStaleReservations`, `CompleteEndedReservations`, `RetryOvertimeCharges`, `SettleOvertime`, `OpenReservationLocker`, services `ReservationCloser`, `OvertimeCharger` et `PendingPaymentCanceller`, notifications du client `ReservationNotifier` et cas d'usage `SendReservationReminders` (rappels de fin, #93), ports `BookingMailerInterface` (emails, #90) et `BookingPushNotifierInterface` (push, #93) avec leurs adapters, politique d'accès au casier `LockerAccessPolicy`, ressource API `Reservation` (DTO et actions `cancel`, `open`, `close`, `overtime-payment`), commandes et planning des tâches du cycle de vie (`ReservationMaintenanceSchedule`), ressources admin `AdminReservation` et `AdminDashboard` (tableau de bord, lecture multi-modules) |
| `Payment` | Paiement Stripe | port `PaymentGatewayInterface` et son adapter sur `stripe/stripe-php`, `PaymentCustomerProfileSync` (implémente le port `Identity` de synchronisation du profil via le port de paiement, #78), enums `PaymentFlow` (paiement initial ou dépassement, dans les métadonnées Stripe), `PaymentStatus`, `RefundStatus` et `DisputeStatus`, politique de montant minimum `PaymentAmountPolicy`, entité `ProcessedPaymentEvent` (déduplication du webhook), cas d'usage `CreatePaymentIntent`, `HandlePaymentEvent`, `HandleRefundEvent` et `HandleDisputeEvent`, ressource API `PaymentIntent` (DTO), limiteur de création de paiement, contrôleur du webhook (voir [Paiement Stripe](#paiement-stripe-83-82)). Factures et avoirs (#91) : entités `Invoice` et `InvoiceSequence`, `VatBreakdown`, `InvoiceIssuer`, cas d'usage `SyncInvoices` et `ResendInvoice`, port `InvoiceMailerInterface`, rendu PDF (dompdf), ressources `Invoice` et `AdminInvoice`. Reversements aux sociétés (#98) : entités `PayoutAccount` et `Payout`, port `PayoutGatewayInterface` et son adapter Stripe Connect, cas d'usage `StartPayoutOnboarding`, `RefreshPayoutAccount`, `ChangeCommission` et `CreatePayouts`, ressources `AdminPayoutAccount`, `AdminPayout` et `AdminRevenue`. Voir [invoicing.md](invoicing.md) |
| `Device` | Pilotage physique des casiers | `LockerDevice` (carte d'une baie, #70), `LockerAction`, `LockerEvent`, `LockerActionStatus`, `LockerActionType`, `LockerEventType`, port `LockerGatewayInterface` (résultat `LockerCommandOutcome`), cas d'usage `OpenLocker`, `RecordRefusedOpening`, `RecordLockerEvent`, `RecordDeviceSeen`, `RegisterLockerDevice`, `WireLockerDoor`, `AuthenticateDevice`, `RotateDeviceSecret` et `RevokeDeviceCredentials` (secrets des cartes, #71), `RecordDoorEvent` et `DetectOfflineDevices` (portes et présence, #72), `OpenLockerRemotely`, `RecordDoorState`, `UpdateLockerDevice` et `DeleteLockerDevice` (#89), service `DevicePresence` (carte en ligne, #89), enum `DoorState`, ressources admin `AdminLockerDevice` (dont rotation et révocation du secret, configuration et suppression), `AdminLockerDoor` (câblage d'un casier sur une porte), `AdminLockerAction` (lecture et ouverture à distance, #89) et `AdminLockerEvent` (lecture), passerelle WebSocket et serveur WebSocket des cartes (`app:locker:ws-server`, voir [locker-websocket.md](locker-websocket.md)). Pas de ressource API : l'ouverture est exposée par `Booking` (#58) |
| `Notification` | Notifications push (#93) | `PushDevice` (jeton FCM d'un appareil du client), `NotificationPreferences` (catégories acceptées), port `PushGatewayInterface` et son adapter Firebase Cloud Messaging (`FcmPushGateway`), cas d'usage `RegisterPushDevice`, `UnregisterPushDevice`, `UpdateNotificationPreferences` et `SendPushNotification` (mise en file, livraison par `DeliverPushNotification`), ressources API `PushDevice` et `NotificationPreferences`. Le contenu des notifications vient des modules métier (`Booking`), voir [notifications.md](notifications.md) |
| `Audit` | Journal d'audit de l'API admin (#89) | `AuditLogEntry` (qui, quoi, quand), règle de masquage `AuditPayload`, cas d'usage `RecordAdminAction`, listener `AdminAuditListener` (toute écriture réussie sous `/api/admin`), ressource admin `AdminAuditLog` (lecture). Aucun module n'en dépend, voir [Journal d'audit](#journal-daudit-89) |
| `Shared` | Briques communes (horloge, exceptions, types) | `TransactionManagerInterface` et son implémentation Doctrine, listener `ResponseStatus` (statut HTTP qui dépend du résultat), `PaginatedCollection` (pagination API Platform d'une requête Doctrine, filtres de requête), route de santé `GET /health` (`HealthController`, #80), devise `Domain/Money/Currency` (#97, voir [Tarification et devise](#tarification-et-devise-97)), dates en UTC (#85) : `Domain/Time/Utc` (lecture ISO 8601 avec décalage obligatoire), type Doctrine `UtcDateTimeImmutableType`, middleware `UtcSessionMiddleware`, normaliseur `UtcDateTimeNormalizer`, voir [Dates et fuseaux horaires](#dates-et-fuseaux-horaires-85) |

Hors modules :

- `src/DataFixtures/` : fixtures de développement, qui touchent toutes les entités.
- `src/Kernel.php`.

## Couches

Chaque module contient trois couches :

```
src/<Module>/
  Domain/            entités Doctrine, enums, règles métier pures, interfaces des ports
    Entity/
    Enum/
    Exception/       exceptions métier (ex. EmailAlreadyInUse)
    Port/            interfaces vers les systèmes externes (ex. LockerGatewayInterface, PaymentGatewayInterface)
    Repository/      interfaces de persistance utilisées par les cas d'usage
    Service/         règles métier sans dépendance technique (ex. ReservationPricingService)
  Application/       cas d'usage : un dossier et une classe par cas d'usage, avec sa commande
  Infrastructure/
    Api/
      Resource/      ressources API Platform (DTO de sortie portant #[ApiResource])
      Dto/           DTO d'entrée (validation) et DTO de sortie secondaires
      Provider/      lecture : construit le DTO de sortie
      Processor/     écriture : DTO d'entrée -> commande -> cas d'usage -> DTO de sortie
    Controller/      contrôleurs HTTP écrits à la main (seul le webhook Stripe restera)
    Doctrine/        repositories, extensions de requête API Platform
    Console/         commandes Symfony
    Security/        user checkers, handlers d'authentification
    Mailer/, Stripe/, WebSocket/ …  adapters vers les systèmes externes
```

Une couche sans contenu contient un `.gitkeep`.

## Règles

1. `Domain` ne dépend ni d'`Application` ni d'`Infrastructure`.
2. `Application` ne dépend pas d'`Infrastructure`.
3. Un module n'utilise d'un autre module que son `Domain` et son `Application` (cas d'usage publics). L'`Infrastructure` d'un module est privée.
4. `Shared` ne dépend d'aucun module ; tous les modules peuvent utiliser `Shared`.
5. Aucun type HTTP (`Request`, `Response`, exceptions `HttpKernel\Exception\*`) dans `Domain` ni `Application`. Les cas d'usage lèvent des exceptions métier, traduites en HTTP dans `Infrastructure`.
6. Les entités gardent leurs attributs Doctrine : on ne sépare pas modèle de domaine et mapping. Conséquence assumée : `#[ORM\Entity(repositoryClass: …)]` fait pointer chaque entité vers son repository, dans `Infrastructure/Doctrine`. Cette dépendance est autorisée explicitement dans `deptrac.yaml` (`skip_violations`), uniquement pour le couple entité → son propre repository.
7. Aucune entité ne porte `#[ApiResource]` ; l'API expose des DTO dédiés, via des providers et processors qui appellent un cas d'usage. Seule exception : le webhook Stripe, qui reste un contrôleur. Appliqué dans `Identity` (#103), `Catalog` (#104), `Device` (#106), `Booking` et `Payment` (#105), voir le [modèle de référence](#modèle-dapi-référence--identity) : plus aucune entité n'est exposée directement.
8. Les ports (interfaces dans `Domain/Port`) sont réservés aux systèmes externes : paiement, casiers, email, push. Seule exception : `Catalog/Domain/Port/LockerAvailabilityInterface` (#94), implémenté par `Booking`, pour que `Catalog` lise la disponibilité sans dupliquer les règles de réservation (voir [Recherche et disponibilité des baies](#recherche-et-disponibilité-des-baies-94)).

Les règles 1 à 5 sont vérifiées automatiquement par [deptrac](https://github.com/deptrac/deptrac).

## Modèle d'API (référence : `Identity`)

Mis en place par #103 sur le module `Identity`. Les modules suivants (#104 à #106) reprennent le même découpage.

### Flux d'une requête

```
HTTP JSON
  -> API Platform : désérialise dans le DTO d'entrée (Infrastructure/Api/Dto), le valide (422 sinon)
  -> Processor (Infrastructure/Api/Processor)
       DTO d'entrée -> commande (Application)            $input->toCommand()
       appelle le cas d'usage (Application)              ($this->registerCustomer)($command)
       exception métier -> exception HTTP                EmailAlreadyInUse -> ConflictHttpException (409)
       entité -> DTO de sortie                           CustomerResource::fromEntity($customer)
  -> API Platform : sérialise le DTO de sortie
```

En lecture, un provider (`Infrastructure/Api/Provider`) charge l'entité et renvoie le DTO de sortie. Il n'appelle un cas d'usage que s'il y a une règle métier à appliquer.

### Où va quoi

| Élément | Emplacement | Exemple | Règles |
|---|---|---|---|
| Ressource API | `Infrastructure/Api/Resource` | `CustomerResource` (`shortName: 'Customer'`) | Porte `#[ApiResource]` et les opérations. C'est le DTO de sortie principal, construit par `fromEntity()`. Seuls ces dossiers sont dans `api_platform.mapping.paths`. |
| DTO d'entrée | `Infrastructure/Api/Dto` | `RegisterCustomerInput`, `UpdateCustomerProfileInput`, `AddressInput`, `ResetPasswordInput` | Propriétés publiques nullables + contraintes `Assert` : un champ manquant donne un 422 par champ, pas une erreur de désérialisation. Méthode `toCommand()` appelée sur un DTO déjà validé. Jamais d'id ou d'IRI d'une entité existante quand l'objet doit être créé (#60). |
| DTO de sortie secondaire | `Infrastructure/Api/Dto` | `AcceptedRequestOutput`, `AuthTokenOutput`, `AddressOutput` | Opération déclarée avec `output:`. Objets embarqués : DTO simples, sans `#[ApiResource]`. |
| Provider | `Infrastructure/Api/Provider` | `CurrentCustomerProvider` | Ne lit jamais le JWT à la main : le client courant vient de `Security` (via `CurrentCustomer` dans `Identity`). |
| Processor | `Infrastructure/Api/Processor` | `RegisterCustomerProcessor`, `ResetPasswordProcessor` | Pas de métier. Traduit les exceptions métier en exceptions HTTP. |
| Cas d'usage | `Application/<CasDUsage>/` | `RegisterCustomer` + `RegisterCustomerCommand` | Une classe invocable par cas d'usage, une commande `readonly` typée strictement. Aucun type HTTP, aucune classe d'`Infrastructure`. Retourne l'entité modifiée. |
| Exception métier | `Domain/Exception` | `EmailAlreadyInUse` | Étend `\DomainException`. Message lisible, exposé tel quel dans le `detail` de la réponse d'erreur. |
| Interface de persistance | `Domain/Repository` | `CustomerRepositoryInterface` | Méthodes minimales nécessaires aux cas d'usage (`findOneByEmail`, `save`). Implémentée par le repository Doctrine, liée par autowiring (une seule implémentation). Les tests unitaires utilisent un faux en mémoire. |

### Choix et conventions

- **Interfaces de persistance dans `Domain/Repository`.** Un cas d'usage ne dépend pas d'un repository Doctrine (`Infrastructure`). Ces interfaces ne sont pas des « ports » au sens de la règle 8 (réservés aux systèmes externes) : elles décrivent l'accès aux entités du module, sans changer le modèle de persistance. `save()` fait `persist` + `flush` ; une violation d'index unique y est traduite en exception métier.
- **Hachage de mot de passe** : le cas d'usage utilise directement `UserPasswordHasherInterface` de Symfony, qui n'est ni HTTP ni un système externe.
- **Validation de forme dans le DTO d'entrée, règles métier dans le cas d'usage.** Format d'email, longueurs, champs requis : `Assert` sur le DTO (422 avec `violations`). Unicité de l'email : cas d'usage (exception métier, 409).
- **Mise à jour partielle** : les champs du DTO et de la commande sont nullables ; `null` ou absent veut dire « inchangé ». Une opération `Patch` déclare `read: false` (pas de provider) et accepte `application/merge-patch+json` et `application/json` via `inputFormats`.
- **Sortie** : `normalizationContext: ['skip_null_values' => false]` pour garder les champs `null` dans la réponse, comme le faisaient les contrôleurs.
- **Préoccupations HTTP transverses** (limitation de débit avant la validation, par exemple) : listener `kernel.request` dans `Infrastructure`, ciblé sur le nom de route de l'opération (`PublicEndpointRateLimitListener`, `PaymentIntentRateLimitListener`).
- **Relations vers une entité qui n'est plus une ressource** : une ressource encore exposée en entité qui référence `Customer` masque la propriété (`#[ApiProperty(readable: false, writable: false)]`) ; une entité embarquée comme `Address` ignore ses relations inverses (`#[Ignore]`). Sinon l'entité serait sérialisée en entier (hash du mot de passe compris).
- **Erreurs** : format standard d'API Platform (`application/problem+json`, champ `detail`, `violations` pour **toutes** les 422, voir [Validation des entrées](#validation-des-entrées-84)).
- **Dates** : ISO 8601 avec décalage obligatoire en entrée (422 sur le champ dans un corps, 400 dans un filtre), UTC en sortie, voir [Dates et fuseaux horaires](#dates-et-fuseaux-horaires-85).
- **Statut qui dépend du résultat** (200 au lieu de 201 pour une réutilisation idempotente, 402 quand un débit échoue) : le processor appelle `Shared\Infrastructure\Api\ResponseStatus::override($request, $status)`, appliqué sur `kernel.response` aux seules réponses en succès.
- **Champs inconnus refusés** : les DTO d'écriture déclarent `denormalizationContext: ['allow_extra_attributes' => false]`. Un champ géré par le serveur ou inconnu donne un 400 au lieu d'être ignoré (#59). `Reservation` n'a plus aucune écriture générique (ni `POST`, ni `PATCH`, ni `DELETE`) : seulement des actions sans corps (voir [Cycle de vie d'une réservation](#cycle-de-vie-dune-réservation-73-à-76-59)).

### Tests attendus

- Un test unitaire par cas d'usage (`tests/Unit/<Module>/Application`), avec un faux repository en mémoire.
- Des tests fonctionnels par endpoint : cas nominal, forme exacte de la réponse, erreurs de validation, exceptions métier, et accès d'un client aux données d'un autre.

### Transitions d'état et transactions (`Booking`)

Mis en place par #105.

- **Pas de setter de statut.** `Reservation` expose des transitions (`cancel()`, `expire()`, `confirmPayment()`, `failPayment()`, `start()`, `complete()`) qui vérifient l'état de départ et lèvent `InvalidReservationTransition` (409) sinon. Les identifiants Stripe et statuts de paiement passent par des méthodes `record*()`. Le cycle complet est décrit dans [Cycle de vie d'une réservation](#cycle-de-vie-dune-réservation-73-à-76-59).
- **Statuts de paiement typés** : `PaymentStatus` et `RefundStatus` (`Payment/Domain/Enum`), mappés en `enumType`. Une valeur inconnue renvoyée par Stripe devient `unknown`.
- **Transactions** : un cas d'usage qui doit verrouiller puis écrire (création d'une réservation : verrou du casier, contrôle de chevauchement, enregistrement) passe par `Shared/Application/Transaction/TransactionManagerInterface`, implémentée avec `EntityManager::wrapInTransaction()`.
- **Appels entre modules** : `CreatePaymentIntent` (`Payment`) appelle le cas d'usage `CreateReservation` (`Booking`) ; les cas d'usage de `Booking` qui encaissent, remboursent ou annulent un paiement utilisent le port `PaymentGatewayInterface` et `PaymentCustomerResolver` de `Payment` ; `HandlePaymentEvent` (`Payment`) utilise `LockerStateService` (`Booking`). Seuls `Domain` et `Application` sont utilisés (règle 3).
- **Propriétaire** : le provider et les processors ne chargent que les réservations du client courant (404 sinon) ; l'ancienne extension Doctrine `ReservationOwnerExtension` est supprimée.
- **Webhook** : `StripeWebhookController` vérifie la signature, déduplique l'événement, puis délègue au cas d'usage `HandlePaymentEvent` (`payment_intent.*`), `HandleRefundEvent` (`charge.refunded`, `refund.*`) ou `HandleDisputeEvent` (`charge.dispute.*`). Détails dans [Paiement Stripe](#paiement-stripe-83-82).
- **Tests** : `tests/Double/InMemoryPaymentGateway` remplace Stripe ; un test fonctionnel l'installe avec `static::getContainer()->set(PaymentGatewayInterface::class, …)`. L'adapter Stripe lui-même est testé avec `tests/Double/Payment/FakeStripeHttpClient`, qui remplace la couche HTTP du SDK. `postStripeEvent()` (`AbstractApiTestCase`) envoie au webhook un événement signé comme le fait Stripe.

### Lecture des réservations (`Booking`)

Mis en place par #77, pour que l'application mobile lise une page de réservations en une requête.

- **Relations embarquées** : `ReservationResource::$locker` est un `ReservedLockerOutput` (casier, spécification, baie avec durées et majoration, société, adresse), de même forme que `GET /api/lockers/{id}`. Ces DTO sont propres à `Booking` (`Infrastructure/Api/Dto/ReservedLocker*Output`) et construits depuis les entités de `Catalog` et `Identity` (`Domain`), jamais depuis les ressources API de `Catalog` (règle 3). Le client n'est jamais embarqué : c'est toujours le client authentifié.
- **Données exclues** : pas d'identifiant matériel ni d'appareil du casier, pas de SIRET, APE, téléphone, forme juridique ni utilisateurs de la société, rien du client (email, mot de passe, rôles, identifiant Stripe, adresses), aucun identifiant Stripe de la réservation (`paymentIntentId`, `overtimePaymentIntentId`, `refundId` : seuls les statuts sont exposés).
- **Code public** : `publicForm` (`RES-{id}`), calculé par `Reservation::getPublicCode()`.
- **Tri et pagination** : `startsAt` décroissant puis `id` décroissant ; 30 réservations par page, paramètres `page` et `itemsPerPage` (100 au plus), déclarés sur l'opération (`ReservationResource::ITEMS_PER_PAGE`). En JSON, la réponse est un tableau sans métadonnées ; en JSON-LD, `totalItems` et `view` donnent le total et la navigation.
- **Pas de N+1** : `ReservationRepository::paginateOwnedBy()` et `findOneOwnedBy()` chargent toutes les relations embarquées par jointure (toutes « to-one »). Une page coûte trois requêtes (client authentifié, comptage, page), quelle que soit sa taille ; `ReservationReadModelTest` le vérifie avec le compteur de session MariaDB.

## Cycle de vie d'une réservation (#73 à #76, #59)

```
                 POST /api/payments/intents
                            │
                            ▼
   expiration (30 min) ◄── PENDING ──► annulation (cancel) ou paiement annulé ──► CANCELLED
          │                   │ paiement réussi (webhook)
          ▼                   ▼
       EXPIRED            CONFIRMED ──► annulation (remboursée avant startsAt) ──► CANCELLED
                              │ │
            1re ouverture     │ └── fin du créneau sans ouverture (clôture auto) ──┐
            (POST …/open)     ▼                                                   ▼
                            ACTIVE ── clôture (POST …/close) ou clôture auto ──► COMPLETED
```

### Création (#73, #59)

- **Un seul chemin** : `POST /api/payments/intents` réserve le créneau (`PENDING`) puis crée le paiement. `POST /api/reservations`, `PATCH` et `DELETE` sont supprimés : `POST /api/reservations` permettait de bloquer un casier sans payer jusqu'à l'expiration, et l'application mobile ne l'utilisait plus.
- **Règles** (`ReservationAvailabilityChecker`, sous verrou du casier) : fin après le début ; début au plus 5 minutes dans le passé (« maintenant » depuis l'app, latence, dérive d'horloge) ; début au plus 90 jours à l'avance ; casier ni `OUT_OF_ORDER` ni `OFFLINE` ; durée dans les bornes de la baie ; aucun chevauchement avec une réservation `PENDING`, `CONFIRMED` ou `ACTIVE`. Fenêtre invalide : 422 ; créneau pris ou casier indisponible : 409.
- **Concurrence** : `SELECT … FOR UPDATE` sur la ligne du casier pendant le contrôle et l'insertion (`CreateReservation`). `ReservationConcurrencyTest` lance trois réservations du même créneau dans trois processus : une seule passe.
- **Index** : `(locker_id, starts_at, ends_at)` pour le chevauchement, `(status, ends_at)` et `(status, created_at)` pour les tâches planifiées.
- **Dépassement impayé** : un client dont un dépassement est dû ne peut plus réserver (402, voir plus bas).
- **CGU et consentement** (#92) : il faut avoir accepté la version en vigueur des documents légaux (403 sinon) et envoyer `offSessionConsent: true` (422 sinon), voir [CGU, CGV et consentement](#cgu-cgv-et-consentement-92).
- **Échec de Stripe** (#83) : la réservation est annulée aussitôt et le créneau libéré ; 503 (avec `Retry-After`) si Stripe est indisponible, 502 s'il a refusé la demande. Le message de Stripe n'est jamais renvoyé.

### Tarification et devise (#97)

Le calcul est dans `ReservationPricingService` ; `ReservationPricingServiceTest` fige la règle ci-dessous. Les prix sont TTC, en centimes : `Locker.priceCents` est un prix **horaire**.

- **Réservation** : la durée compte en **minutes entamées** (une minute commencée est due, une seconde de plus que 2 h compte 121 minutes), au moins 1 minute. Montant = minutes × prix horaire / 60, **arrondi au centime supérieur**. Puis le minimum de Stripe (`PaymentAmountPolicy`, 0,50 €).
- **Dépassement** : minutes entamées après `endsAt`, moins **5 minutes de grâce**, facturées par **tranches de 15 minutes entamées**. Prix d'une tranche = prix horaire / 4 arrondi au centime supérieur ; la majoration de la baie s'applique au total, arrondi au centime supérieur. Moins de 0,50 € : pas facturé.
- **Décision (#97)** : la règle est validée telle quelle, sans changement de comportement. L'app envoie des créneaux à la minute : l'arrondi ne joue que sur une date saisie avec des secondes ou sur un prix horaire non divisible, et l'écart est d'au plus une minute et d'un centime par arrondi (deux pour le dépassement), toujours dans le même sens. C'est la règle usuelle des parkings (toute minute entamée est due), et elle est prévisible : l'app affiche le même prix que celui débité. Arrondir au plus proche ferait payer moins une minute réellement occupée, sans gain de lisibilité.
- **Devise** : la plateforme vend en euros. `Currency` (`Shared/Domain/Money`) est la seule source : une réservation est créée dans `Currency::DEFAULT` (`eur`, code ISO 4217 en minuscules, celui de Stripe) et tout montant qui en découle (paiement initial, dépassement, remboursement, facture, versement) prend **la devise de sa réservation**, jamais une devise codée en dur.

### Annulation (#76)

`POST /api/reservations/{id}/cancel`, sans corps, réponse : la réservation (200).

| État | Effet |
|---|---|
| `PENDING` | Le paiement est annulé chez Stripe (`cancelPayment`). S'il avait déjà réussi, la réservation est traitée comme payée (remboursement ci-dessous). |
| `CONFIRMED`, avant `startsAt` | Remboursement total (`refund-{id}` comme clé d'idempotence), `refundStatus` et `refundAmountCents` renseignés. |
| `CONFIRMED`, à partir de `startsAt` | Aucun remboursement (`not_applicable`) : le créneau a commencé, le casier était bloqué pour le client. |
| `ACTIVE` | Refusé (409) : le casier a été ouvert, le client clôture la réservation. |
| autres | 409. |

Le back office peut aussi annuler avec un autre remboursement (voir [Gestion des réservations](#gestion-des-réservations-88)). Le casier est libéré dans tous les cas, et le client reçoit l'email `reservation_cancelled` (remboursement ou absence de remboursement, voir [emails.md](emails.md)) et une notification push. Un paiement qui réussit **après** l'annulation ou l'expiration (le client a payé pendant que le créneau était libéré) est remboursé automatiquement par le webhook. Les remboursements signalés par Stripe (`charge.refunded`, `refund.updated`, `refund.failed`, y compris ceux faits depuis le tableau de bord Stripe) mettent à jour `refundStatus` et `refundId` ; le total `refundAmountCents` ne vient que de `charge.refunded` (#88).

### Clôture (#75)

`POST /api/reservations/{id}/close`, sans corps (un corps éventuel est ignoré) :

- **Heure serveur uniquement** : la date de fin envoyée par le client n'est plus lue.
- `ACTIVE` : fin maintenant, dépassement facturé après 5 minutes de grâce, par tranches de 15 minutes (`ReservationPricingService`). `CONFIRMED` (casier jamais ouvert) : fin à `min(maintenant, endsAt)`, jamais de dépassement.
- **Idempotent** : clôturer une réservation déjà `COMPLETED` la renvoie telle quelle, sans nouveau débit. `CANCELLED`, `EXPIRED` ou `PENDING` : 409.
- **Débit du dépassement** (`OvertimeCharger`) : seulement si le client y a consenti à la réservation (#92, sinon le dépassement est dû et se paie dans l'app) ; un dépassement de moins de 0,50 € n'est pas facturé (#83). Hors session, sur le moyen de paiement du paiement initial (`paymentMethodId`, enregistré par le webhook `payment_intent.succeeded`, ou relu chez Stripe pour une réservation plus ancienne), avec la clé d'idempotence `overtime-{id}` puis `overtime-{id}-{n}` pour les tentatives suivantes (Stripe garde le résultat d'une clé, refus compris).
- **Réponse toujours 200** une fois la réservation clôturée : `overtimePaymentStatus` et `overtimeOutstanding` disent si le dépassement est payé. L'ancien 402 avec la réservation déjà clôturée est supprimé, et aucun message d'erreur Stripe n'est renvoyé.
- Le casier est libéré (`LockerStateService`).

### Dépassement impayé (#75)

Un dépassement est **dû** (`Reservation::hasOutstandingOvertime()`, `overtimeOutstanding` dans l'API) quand le débit est `failed`, `requires_action`, `requires_payment_method`, `requires_confirmation` ou `canceled`.

- **Relance automatique** des débits refusés (`failed`) : 3 tentatives au plus, espacées de 6 heures (`RetryOvertimeCharges`). Un débit qui demande une authentification (`requires_action`) n'est pas relancé hors session.
- **Paiement dans l'app** : `POST /api/reservations/{id}/overtime-payment`, sans corps, renvoie `clientSecret` à passer à la feuille de paiement Stripe (le paiement en attente d'authentification est réutilisé, sinon un nouveau est créé). Le webhook marque le dépassement payé. 409 s'il n'y a rien à payer, 503 si Stripe est indisponible.
- **Blocage** : tant qu'un dépassement est dû, `POST /api/payments/intents` répond **402** (`detail` explique d'utiliser `overtime-payment`).
- Les événements d'un ancien paiement de dépassement sont ignorés : seul le paiement courant (`overtimePaymentIntentId`) fait foi.

### Tâches planifiées (#74)

Planifiées par `Booking/Infrastructure/Scheduler/ReservationMaintenanceSchedule` (Symfony Scheduler, `stateful` : après un arrêt, la dernière exécution manquée est rattrapée une fois). Chaque tâche est une commande, lançable à la main.

| Commande | Fréquence | Effet |
|---|---|---|
| `app:reservations:expire [--older-than=30]` | 5 min | `PENDING` créées depuis plus de 30 minutes : paiement annulé chez Stripe, réservation `EXPIRED`, casier libéré. Un paiement réussi entre-temps confirme la réservation ; un paiement en cours de traitement ou un Stripe injoignable la laisse `PENDING` jusqu'au passage suivant. |
| `app:reservations:complete-ended [--active-grace=120]` | 5 min | `CONFIRMED` dont le créneau est fini (casier jamais ouvert) : `COMPLETED` sans dépassement. `ACTIVE` finie depuis plus de 2 heures : clôture automatique, dépassement facturé jusqu'à la clôture (au plus environ 2 heures), casier libéré. Le client ne peut plus ouvrir le casier ensuite : le support l'ouvre (#89). |
| `app:reservations:retry-overtime` | 1 h | Relance des débits de dépassement refusés (voir plus haut). |
| `app:payments:purge-processed-events [--older-than=30]` | 1 jour | Oublie les événements Stripe traités depuis plus de 30 jours (table de déduplication du webhook, #82). |
| `app:invoices:sync [--days=7]` | 1 h | Émet les factures et avoirs manquants et renvoie les emails non partis (#91, filet de sécurité du webhook). Voir [invoicing.md](invoicing.md). |
| `app:payouts:run [--month=AAAA-MM]` | 1 jour | Calcule les reversements du dernier mois complet et vire ceux qui sont dus (#98). Voir [invoicing.md](invoicing.md#reversements-98). |
| `app:reservations:send-reminders` | 1 min | Rappels de fin des réservations `ACTIVE` (#93) : 15 minutes avant la fin (email et push), à la fin et au début du dépassement facturé (push). Voir [notifications.md](notifications.md). |

**Fréquences en durée réelle** (#85) : chaque fréquence est un intervalle fixe en secondes (« 1 jour » = 86 400 s), jamais une heure d'horloge : les changements d'heure ne sautent ni ne doublent aucune exécution (`ReservationMaintenanceScheduleTest`).

**Exploitation** : le worker `php bin/console messenger:consume scheduler_reservations --time-limit=3600` tourne dans le service `scheduler` de `compose.yml` (`restart: unless-stopped` : Docker le relance quand il s'arrête, toutes les heures ou sur erreur). Logs : `docker compose logs scheduler`. Un seul worker doit tourner (pas de verrou partagé). La production (#80) doit lancer le même service.

### Validation des entrées (#84)

- **Où** : la forme (champs requis, types, longueurs, formats, bornes) sur les DTO d'entrée (`Infrastructure/Api/Dto/*Input`), API mobile comme API admin ; les règles qui dépendent de l'état (unicité, document légal en vigueur, créneau) dans les cas d'usage. Les entités gardent leurs invariants simples en défense (`InvalidArgumentException`) : numéro de casier ≥ 1, prix ≥ 0, dimensions de 1 à `Specification::MAX_DIMENSION` cm, bornes de durée ≥ 0, locale, téléphone, commission, carte. Pas de `UniqueEntity` : un doublon (email, SIRET, numéro de casier, canal) reste un **409** levé par le cas d'usage ou l'index unique, pas une 422.
- **Garde-fou** : `InputConstraintCoverageTest` vérifie que toute opération qui lit un corps le désérialise dans un DTO `*Input`, que chaque propriété publique de chaque DTO porte au moins une contrainte (un booléen : `Type('bool')`), qu'un DTO imbriqué est validé (`Valid`) et que chaque message personnalisé est traduit en `fr`, `de` et `it`.
- **Mot de passe** : contrainte `PasswordPolicy`, voir [Compte client et mot de passe](#compte-client-et-mot-de-passe-60-62-63-64).
- **Une seule forme de 422** : `violations` (`propertyPath`, `message`, `code`), plus `detail` qui les concatène.
  - Erreur de validation : `code` de la contrainte Symfony (UUID stable, `c1051bb4-…` pour `NotBlank`).
  - **Mauvais type** (`"priceCents": "9,90"`, date illisible, valeur d'enum inconnue) : 422 avec une violation sur le champ (`collect_denormalization_errors`), au lieu de l'ancien 400 `The input data is misformatted`. Un JSON mal formé et un champ inconnu restent des 400.
  - **Règle métier** (`UnprocessableEntityHttpException`, par exemple fenêtre de réservation, montant de remboursement, documents légaux) : une seule violation, `propertyPath` vide, `code` = l'exception métier en snake case (`invalid_booking_window`, `invalid_refund_amount`, `invalid_legal_acceptance`…, `unprocessable_entity` sans exception métier). Converti par `UnprocessableEntityViolationsSubscriber` (`Shared`).
- **Langue des messages** (`ApiLocaleSubscriber`) : `Accept-Language` s'il nomme une langue servie (`fr`, `en`, `de`, `it`, région ignorée), sinon la `locale` du client connecté, sinon l'anglais. L'en-tête passe avant la `locale` : il dit la langue affichée par l'app à cet instant, la `locale` celle des emails. Messages des contraintes Symfony : traductions de Symfony ; messages propres au projet : `translations/validators.{fr,de,it}.yaml`, dont la clé est le message anglais du code (pas de fichier `en`). Les messages métier variables (avec un montant, une date, un nom de document) restent en anglais : l'app s'appuie sur `code`.

### Format des erreurs pour le mobile

Toutes les erreurs suivent le format API Platform (`application/problem+json`, message lisible dans `detail`). Toute 422 porte `violations` (voir [Validation des entrées](#validation-des-entrées-84)).

| Code | Cas |
|---|---|
| 400 | Casier inconnu, JSON mal formé, champ inconnu |
| 402 | Nouvelle réservation refusée : dépassement impayé |
| 403 | Clôture d'une réservation d'un autre client ; ouverture d'une réservation non payée ; nouvelle réservation avant l'acceptation des documents légaux en vigueur |
| 404 | Réservation inconnue ou d'un autre client (annulation, paiement du dépassement, ouverture) |
| 409 | Créneau pris, casier indisponible, transition interdite, rien à payer |
| 422 | Champ absent, invalide ou du mauvais type ; fenêtre invalide (ordre, passé, plus de 90 jours, durée hors bornes) ; `offSessionConsent` absent ou faux |
| 502 | Stripe a refusé la création du paiement (le créneau est libéré) |
| 503 | Stripe indisponible (création du paiement, paiement du dépassement) |

## Paiement Stripe (#83, #82)

### Adapter (`stripe/stripe-php`, #83)

- **SDK officiel** : `StripePaymentGateway` implémente le port `PaymentGatewayInterface` avec `stripe/stripe-php`. Le client SDK est construit au premier appel par `StripeClientProvider` (l'application démarre sans clé : tests, CI).
- **Version d'API épinglée** : `StripeClientProvider::API_VERSION` (`2026-11-18.endive`), envoyée dans `Stripe-Version`. Un test échoue quand le SDK passe à une autre version : relire les payloads et la version du point de terminaison du webhook, puis déplacer l'épingle. **Le point de terminaison du webhook doit utiliser la même version** (tableau de bord Stripe).
- **Réseau** : 5 s pour la connexion, 20 s par requête, 2 nouvelles tentatives (erreurs réseau, 409, 429, 5xx) faites par le SDK.
- **Idempotence** : chaque création porte une clé. Client `customer-{id}-{empreinte de l'email et du nom}` (Stripe refuse une clé réutilisée avec d'autres paramètres), paiement initial `pi-resv-{id}`, dépassement `overtime-{id}` puis `overtime-{id}-{n}`, paiement du dépassement dans l'app idem, remboursement `refund-{id}`, annulation `cancel-{paiement}`. Le client HTTP du SDK ajoute sa propre clé à tout autre POST qu'il retente.
- **Erreurs** : toute erreur du SDK devient `PaymentGatewayFailure`, avec `providerUnavailable` (réseau, 429, 5xx, clé refusée ou absente) et `providerCode` (code Stripe). Le message technique va dans les logs, jamais au client. Un refus de carte au débit hors session est un résultat (`failed` ou `requires_action`), pas une erreur.
- **Moyens de paiement** : `payment_method_types: ['card']` (Apple Pay et Google Pay sont des cartes). Plus de `automatic_payment_methods` : un moyen différé (prélèvement SEPA, virement) laisserait un créneau impayé pendant des jours alors que l'app le considère payé.
- **Enregistrement de la carte** : `setup_future_usage=off_session` n'est envoyé qu'avec le consentement du client (`PaymentRequest::$savePaymentMethod`, #92).
- **Montant minimum** (`PaymentAmountPolicy`, 0,50 €, le minimum de Stripe en euros) : une réservation moins chère est facturée 0,50 € (montant renvoyé dans `amountCents` et affiché par la feuille de paiement) ; un dépassement de moins de 0,50 € n'est pas facturé.
- **Création du paiement** (`CreatePaymentIntent`) : le créneau est réservé, puis le paiement créé. Si Stripe échoue, la réservation est annulée aussitôt (`failPayment`) et le créneau libéré : plus de réservation `PENDING` orpheline jusqu'à l'expiration. Une réservation `PENDING` identique est réutilisée ; si son identifiant de paiement n'a jamais été enregistré (arrêt entre l'appel à Stripe et l'enregistrement), le paiement est redemandé avec la même clé et Stripe renvoie le même.
- **Profil** (#78) : `PaymentCustomerProfileSync` implémente le port `Identity` `PaymentCustomerProfileSyncInterface` avec `PaymentGatewayInterface::updateCustomer()` (email, nom, téléphone ; une valeur vide efface le champ chez Stripe). Un échec est journalisé sans être propagé.

### Webhook (#82)

`POST /api/stripe/webhook`, `StripeWebhookController` :

1. **Authentification** (`StripeWebhookVerifier`, SDK) : HMAC-SHA256 de `{t}.{corps}` avec le secret du point de terminaison, comparé en temps constant à **chaque** signature `v1` de l'en-tête (Stripe signe avec l'ancien et le nouveau secret pendant leur rotation). L'horodatage `t` doit être à moins de **5 minutes** de l'heure du serveur : un événement capturé n'est pas rejouable. Échec : 400 `Invalid webhook signature.`, détail dans les logs.
2. **Format** : `id`, `type` et `data.object` obligatoires (400 sinon). Les types non traités sont acquittés (200, `ignored: true`) sans être enregistrés.
3. **Déduplication** (`PaymentEventDeduplicator`) : l'identifiant de l'événement est inséré dans `processed_payment_event` (clé primaire, `INSERT IGNORE`) **dans la même transaction** que son traitement. Un événement déjà traité est acquitté (`duplicate: true`) sans effet ; deux livraisons simultanées s'attendent sur la clé. Si le traitement échoue, rien n'est enregistré et la réponse est 500 : Stripe livre l'événement à nouveau. **Purge** : `app:payments:purge-processed-events`, chaque jour, oublie les événements traités depuis plus de 30 jours (index sur `processed_at`). 30 jours est un plancher, refusé en dessous : Stripe relance une livraison échouée pendant 3 jours et un événement peut être renvoyé à la main depuis le tableau de bord pendant 30 jours.
4. **Traitement** :
   - `payment_intent.succeeded` : montant reçu (`amount_received`) et devise comparés à la réservation. Paiement initial différent : la réservation n'est pas confirmée, elle est annulée et le paiement remboursé ; dépassement différent : il n'est pas marqué payé. Les deux sont journalisés en `critical`. Sinon, transitions gardées comme avant (un paiement tardif ne ressuscite pas une réservation annulée ou expirée, il est remboursé).
   - `payment_intent.payment_failed` : un échec de carte est rattrapable sur le même paiement. La réservation reste `PENDING` (statut de paiement mis à jour) jusqu'au paiement, à l'annulation ou à l'expiration. Un échec arrivé après la réussite (Stripe ne garantit pas l'ordre) est ignoré.
   - `payment_intent.canceled` : la réservation non commencée est annulée.
   - `charge.refunded`, `refund.*` : remboursements (#76).
   - `charge.dispute.*` : litige (rétrofacturation) enregistré sur la réservation (`disputeStatus`, `disputeId`) et journalisé en `warning`. Le support le voit dans `GET /api/admin/reservations` et `/{id}` (`disputeStatus`, `disputeId`, avec `offSessionConsentAt`, la preuve du consentement au débit hors session). La réponse se fait depuis le tableau de bord Stripe.
5. **Index** : `payment_intent_id` et `overtime_payment_intent_id` (recherche de la réservation d'un paiement).

## CGU, CGV et consentement (#92)

- **Documents** (`LegalDocument`) : conditions générales d'utilisation (`terms_of_service`), conditions générales de vente (`terms_of_sale`, qui décrivent le débit du dépassement sur la carte enregistrée) et politique de confidentialité (`privacy_policy`).
- **Versions en vigueur** : paramètre `app.legal_documents` de `config/services.yaml`, une version (date de publication) et une URL par document (`LEGAL_DOCUMENTS_BASE_URL` + chemin). **Publier une nouvelle version** : changer la date dans `app.legal_documents` ; chaque client devra l'accepter avant sa prochaine réservation.
- **Preuve** : table `legal_acceptance` (client, document, version, date), en ajout seul. L'historique est gardé, y compris après l'anonymisation du compte : c'est la preuve du consentement derrière les débits passés.

| Endpoint | Rôle |
|---|---|
| `GET /api/legal/documents` | Public. Version et URL de chaque document en vigueur |
| `POST /api/register` | `acceptedLegalVersions` obligatoire : `{"terms_of_service": "2026-12-11", "terms_of_sale": "2026-12-11", "privacy_policy": "2026-12-11"}`. 422 si un document manque ou n'est pas dans sa version en vigueur (l'app doit recharger les documents). Les acceptations sont enregistrées avec le compte |
| `GET /api/customers/me/legal-acceptances` | Pour chaque document : version en vigueur, version acceptée, date, `upToDate` ; `upToDate` global |
| `POST /api/customers/me/legal-acceptances` | `{"acceptedVersions": {…}}` : accepte les versions en vigueur (422 sinon), renvoie l'état |
| `POST /api/payments/intents` | 403 tant qu'un document n'est pas accepté dans sa version en vigueur ; `offSessionConsent: true` obligatoire (422 sinon) |

- **Consentement au débit du dépassement** : demandé à chaque réservation (`offSessionConsent`), enregistré sur la réservation (`offSessionConsentAt`, `offSessionConsentTermsVersion` : la version des CGV en vigueur). Sans lui, la carte n'est pas enregistrée pour un usage hors session et `OvertimeCharger` ne débite pas : le dépassement est dû et se paie dans l'app (`overtime-payment`).
- **Pas de blocage à la connexion** : seule la réservation est bloquée. L'app lit `GET /api/customers/me/legal-acceptances` au démarrage et affiche les nouvelles versions à accepter.

## Suppression de compte et export des données (RGPD, #66)

| Endpoint | Rôle | Réponses |
|---|---|---|
| `DELETE /api/customers/me` | Suppression du compte par le client, confirmée par `{"password": "…"}` | 204 ; 403 mot de passe faux ; 429 après 5 mots de passe faux en 15 minutes (limiteur `password_confirmation`, par client, partagé avec le changement de mot de passe) ; 409 réservation ouverte ou paiement en cours ; 422 mot de passe absent ; 400 champ inconnu ; 415 sans corps JSON ; 503 Stripe indisponible |
| `GET /api/customers/me/export` | Portabilité : profil, adresses, réservations et paiements (avec le consentement au débit hors session et le litige éventuel), actions sur les casiers, versions acceptées des CGU, CGV et politique de confidentialité (`legalAcceptances`, #92) du client connecté, en JSON | 200 |
| `app:customers:purge-deactivated [--months=12] [--dry-run]` | Anonymise les comptes désactivés (soft delete `isDeleted`) depuis N mois | à planifier (cron quotidien) |

- **Anonymisation immédiate, pas de suppression physique.** Les réservations (montants, identifiants de paiement Stripe, remboursements) sont des pièces comptables liées au client par une clé étrangère non nulle : la ligne `customer` est conservée mais vidée (`Customer::anonymize()`). Email `anonymized-<id>@anonymized.invalid` (unique, domaine réservé), prénom et nom `Anonymized` (colonnes non nulles), date de naissance effacée (facultative depuis #60), mot de passe inutilisable, sessions révoquées, rôles vidés, adresses supprimées, `stripeCustomerId` effacé, `isDeleted` et `anonymizedAt` positionnés. Les réservations et actions sur les casiers restent liées à cette ligne, sans donnée personnelle.
- **Refus tant qu'un engagement est ouvert** (`Reservation::isUnsettled()`) : réservation `pending` (paiement en attente, expire seule après 30 minutes), `confirmed` ou `active`, ou supplément de dépassement `pending`/`processing`. Le client annule ou clôture d'abord ; le 409 liste les réservations concernées.
- **Stripe** : le client Stripe est supprimé (`PaymentGatewayInterface::deleteCustomer()`, `DELETE /v1/customers/{id}`, moyens de paiement enregistrés compris) **avant** l'anonymisation. Si Stripe échoue, rien n'est modifié (503) et la demande peut être refaite ; un client déjà supprimé chez Stripe (`resource_missing`) est un succès.
- **Déconnexion** : le JWT reste signé mais son identifiant (l'ancien email) ne correspond plus à aucun compte : 401 à la requête suivante. L'email peut servir à un nouveau compte.
- **Export** : jamais le hash du mot de passe ni les rôles ; uniquement les données liées au client du jeton (aucun identifiant dans l'URL). Contrairement au modèle de lecture des réservations (#77), l'export inclut les identifiants Stripe (`paymentId`, `overtimePaymentId`, `refundId`, `paymentProviderCustomerId`) : la portabilité porte sur toutes les données du client, et ces références lui permettent de rapprocher ses paiements.
- **Essais de mot de passe** : seuls les échecs consomment le limiteur `password_confirmation` (5 par 15 minutes et par client). Au-delà, même le bon mot de passe reçoit 429 jusqu'à la fin de la fenêtre, pour qu'un jeton volé ne permette pas de deviner le mot de passe.
- **Purge** : vise les comptes désactivés par un administrateur (`isDeleted`, posé par `POST /api/admin/customers/{id}/deactivate`, #108), qui gardaient toutes leurs données. `PurgeDeactivatedCustomers` passe par le même `AnonymizeCustomer`. Un compte bloqué (réservation ouverte, Stripe indisponible) est ignoré et retenté au passage suivant. Durée par défaut : 12 mois.

### Décisions de conservation (#66)

- **Comptes désactivés** : anonymisés 12 mois après la désactivation. Ce délai laisse le temps à un administrateur de réactiver un compte ou de traiter un litige, sans garder indéfiniment des données qui ne servent plus.
- **Réservations et paiements anonymisés** : conservés sans limite. Une fois le client anonymisé, ils ne sont plus des données personnelles au sens du RGPD et ne sont donc plus soumis à la limitation de durée. Ils couvrent l'obligation de conservation des pièces comptables (10 ans, art. L123-22 du Code de commerce). Les données détenues par Stripe sur les paiements passés relèvent de Stripe, responsable de traitement pour ses propres obligations.
- **Supplément de dépassement impayé** (`failed`, `requires_action`) : il ne bloque pas la suppression. L'app ne permet pas de le régler, donc un blocage rendrait le compte impossible à supprimer, ce qui va contre les règles des stores. La perte, limitée au dépassement, est acceptée. Seul un supplément en cours de traitement (`pending`, `processing`) bloque, et seulement quelques instants.
- **Valeurs de remplacement** (`Anonymized`) plutôt que des colonnes nullables : l'inscription et le profil restent inchangés, et `anonymizedAt` indique sans ambiguïté qu'un compte est anonymisé. La date de naissance, devenue facultative (#60), est simplement effacée.

## Port vers un système externe (référence : `Device`)

Mis en place par #106. À reprendre pour les autres ports (paiement, email, push). Le port email d'`Identity` (`Domain/Port/AccountMailerInterface`, adapter `Infrastructure/Mailer/AccountMailer`, double `tests/Double/Identity/InMemoryAccountMailer`) suit ce modèle, voir [emails.md](emails.md). Les ports `BookingMailerInterface` et `BookingPushNotifierInterface` de `Booking` (doubles `tests/Double/Booking/Recording*`) et `PushGatewayInterface` de `Notification` (adapter `FcmPushGateway`, double `InMemoryPushGateway`) aussi, voir [notifications.md](notifications.md).

- **Le port parle métier.** `Domain/Port/LockerGatewayInterface::open()` renvoie un `LockerCommandResult` : une issue (`Domain/Enum/LockerCommandOutcome` : `OPENED`, `ALREADY_OPEN`, `FAILED`, `TIMEOUT`), l'appareil visé et la raison d'un échec. Aucun code HTTP. Un appareil qui ne répond pas est une issue (`TIMEOUT`), pas une exception.
- **L'adapter traduit le protocole.** `Infrastructure/WebSocket/WebSocketLockerGateway` transforme la réponse de l'appareil en issue métier et vise la porte du casier : la carte (`Locker::getDevice()`) et l'index de porte sur la carte (`Locker::getChannel()`), jamais l'id en base. Un casier sans porte câblée n'est pas ouvert (`FAILED`, `locker_not_wired`) : il n'y a plus d'appareil par défaut (#70).
- **Le cas d'usage trace.** `Application/OpenLocker` enregistre une `LockerAction` (`PENDING`, puis `SUCCESS` ou `FAILED` avec la raison, et la réservation concernée) et renvoie le résultat. Une exception de l'adapter (Redis indisponible…) est tracée en `FAILED`, puis propagée. Les contrôles d'accès sont à la charge de l'appelant : `Booking` (voir [Ouverture d'un casier](#ouverture-dun-casier-58)). Une tentative refusée par ces contrôles est tracée en `REFUSED` par `Application/RecordRefusedOpening`.
- **L'issue devient un statut HTTP dans l'`Infrastructure` de l'appelant uniquement** (`Booking/Infrastructure/Api/BookingHttpErrors::lockerCommand()`) : `OPENED`/`ALREADY_OPEN` → 200, `TIMEOUT` → 504, `FAILED` → 502.
- **Persistance** : `Domain/Repository/LockerActionRepositoryInterface`, implémentée sans `ServiceEntityRepository` (`Infrastructure/Doctrine/Repository/LockerActionRepository`), pour ne pas ajouter de `repositoryClass` à l'entité.
- **Tests** : `tests/Double/Device/InMemoryLockerGateway` remplace la passerelle WebSocket dans l'environnement de test (`config/services.yaml`, `when@test`) ; chaque test choisit l'issue renvoyée. Seul `LockerWebSocketServerTest` utilise Redis et le vrai serveur WebSocket, avec un faux appareil (#69).
- **Serveur WebSocket** (#69) : processus séparé (`Infrastructure/Console/LockerWebSocketServerCommand`), dont la logique de protocole est isolée du réseau dans `Infrastructure/WebSocket/Server/LockerHub` ; il persiste via les cas d'usage `RecordLockerEvent` et `RecordDeviceSeen`. Détails, protocole et exploitation : [locker-websocket.md](locker-websocket.md).

## Ouverture d'un casier (#58)

L'ouverture est rattachée à une réservation : `POST /api/reservations/{id}/open`, sans corps. Le cas d'usage `Booking/Application/OpenReservationLocker` :

1. limite le débit **par client** (`locker_opening_customer` : 10 requêtes par minute, refus compris) ;
2. charge la réservation : inconnue ou d'un autre client → 404 (l'existence n'est pas révélée) ;
3. applique `Domain/Service/LockerAccessPolicy` : statut `CONFIRMED` ou `ACTIVE` et paiement initial réussi (sinon 403), à partir de 15 minutes avant `startsAt` ; jusqu'à `endsAt` pour une réservation `CONFIRMED`, sans limite pour une réservation `ACTIVE` (le client doit pouvoir récupérer ses affaires, le dépassement est facturé à la clôture) (sinon 409) ;
4. refuse si une autre réservation est `ACTIVE` sur le même casier (409) : ses affaires peuvent être dedans ;
5. limite le débit **par casier** (`locker_opening_locker` : 5 commandes par minute). Seules les commandes envoyées comptent : les refus d'un tiers ne bloquent pas le propriétaire ;
6. appelle `Device/Application/OpenLocker`. La première ouverture réussie passe la réservation en `ACTIVE` et resynchronise le statut du casier.

Chaque tentative sur un casier existant est journalisée en `LockerAction` : `REFUSED` (étapes 2 à 4, avec la raison), puis `SUCCESS` ou `FAILED`. Une requête bloquée par la limite de débit (429, en-tête `Retry-After`) n'est pas journalisée.

Le support ouvre un casier sans réservation par l'API admin (`POST /api/admin/lockers/{id}/open`, motif obligatoire, #89), voir [Opérations sur les casiers](#opérations-sur-les-casiers-89).

Le casier injoignable donne 504, un échec signalé par le casier 502.

L'ancienne route `GET /api/locker/{id}/open`, sans aucun contrôle, est supprimée (l'application n'étant pas en production, elle n'a pas été gardée pour la transition) : l'application mobile doit passer au nouvel endpoint (Enzobu/locked-in-mobile#111).

## Authentification

Deux populations de comptes, deux API, une seule clé de signature JWT (#107) :

| Comptes | Provider | Login | API | Firewalls | Rôle exigé |
|---|---|---|---|---|---|
| Clients (`Customer`) | `app_customer_provider` | `POST /api/login` | `/api/*` | `api_login`, `api` | `ROLE_CUSTOMER` |
| Back office (`User`) | `app_user_provider` | `POST /api/admin/login` | `/api/admin/*` | `api_admin_login`, `api_admin` | `ROLE_OPERATOR` |

- **API uniquement** (#109) : le back office Twig, son firewall `main` (formulaire de login, session) et la page `/` ont été supprimés. Tous les firewalls sont `stateless`, la session est désactivée (`framework.session: false`) et `/` renvoie une 404. L'administration passe par `/api/admin/*` en attendant le nouveau front.
- Les firewalls admin sont déclarés avant `api_login` et `api`, sinon `^/api` capterait `/api/admin`.
- **Type de compte dans le jeton.** `JwtAccountTypeListener` ajoute au JWT un claim signé `account_type` (`customer` ou `back_office`) et, à chaque requête authentifiée par JWT, vérifie qu'il correspond à la classe du compte chargé par le provider du firewall. Sans ce contrôle, un jeton client dont l'email existe aussi comme `User` serait accepté sur l'API admin, et inversement. Un jeton sans claim est refusé sur les deux API.
- **Hiérarchie de rôles** : `ROLE_ADMIN` > `ROLE_OPERATOR` > `ROLE_USER`. Tout `User` est au moins `ROLE_OPERATOR` (opérateur d'une société, garanti par `User::getRoles()`) ; `ROLE_ADMIN` donne l'accès à toute la plateforme. Les clients n'ont que `ROLE_CUSTOMER`. `GET /api/admin/me` renvoie les rôles effectifs (hiérarchie appliquée) et la société.
- Comptes désactivés refusés au login et à chaque requête (`ActiveUserChecker`) ; logins client et admin limités chacun à 5 échecs par minute (`login_throttling`), indépendamment l'un de l'autre.
- **Révocation des sessions** (#63, #64) : `Customer` et `User` portent une `sessionVersion`, copiée dans le JWT (claim `session_version`) et vérifiée à chaque requête par `JwtAccountTypeListener`. Un changement de mot de passe (par le client, par réinitialisation ou par un admin) l'incrémente : tous les jetons émis avant sont refusés (401). `POST /api/customers/me/password` renvoie une nouvelle session à l'appelant.

### Sessions : jeton d'accès court et refresh token (#67)

Contrat pour les clients (app mobile, front du back office) :

1. `POST /api/login` (ou `/api/admin/login`) répond `{"token": "<JWT>", "refreshToken": "<opaque>"}`. Le JWT dure **15 minutes** (`token_ttl: 900`, algorithme fixé à `RS256`).
2. Sur un 401 d'une requête authentifiée (ou un peu avant l'expiration, claim `exp`), appeler `POST /api/token/refresh` (ou `/api/admin/token/refresh`) avec `{"refreshToken": "…"}` : réponse `{"token", "refreshToken"}`. **Le refresh token est à usage unique** : remplacer celui stocké par le nouveau. Un 401 ici veut dire « se reconnecter ».
3. Déconnexion : `POST /api/logout` (ou `/api/admin/logout`) avec `{"refreshToken": "…"}`, toujours 204. Le JWT en cours expire seul (15 minutes au plus).

`POST /api/register/verify` et `POST /api/customers/me/password` renvoient aussi `{"token", "refreshToken"}`.

- **Stockage** : table `refresh_token`, seul le SHA-256 est stocké ; un jeton par appareil connecté ; validité 30 jours, renouvelée à chaque rotation (glissante) ; les jetons expirés ou révoqués d'un compte sont supprimés à l'émission suivante.
- **Révocation** : chaque refresh token enregistre la `sessionVersion` du compte. Un changement de mot de passe l'incrémente : tous les refresh tokens du compte et tous ses JWT deviennent invalides d'un coup. Un compte désactivé ne peut plus rafraîchir. Un refresh token client est refusé sur l'API admin et inversement.
- **Pas de nouvelle dépendance** : implémenté dans `Identity` (même mécanique que les jetons envoyés par email) plutôt qu'avec `gesdinet/jwt-refresh-token-bundle`, qui identifie les comptes par l'email, partagé ici entre `Customer` et `User`, et n'aurait pas profité de `sessionVersion`.
- **Non fait** : détection de réutilisation d'un refresh token déjà consommé (qui révoquerait toute la famille) ; pas de limitation de débit sur le rafraîchissement (jetons de 256 bits, impossibles à deviner).

### Compte client et mot de passe (#60, #62, #63, #64)

| Endpoint | Accès | Réponses |
|---|---|---|
| `POST /api/register` | public | 202, toujours le même corps ; 422 validation ; 429 |
| `POST /api/register/verify` `{token}` | public | 200 `{token, refreshToken}` (session ouverte) ; 400 lien invalide, expiré ou déjà utilisé ; 429 |
| `POST /api/register/resend-verification` `{email}` | public | 202, toujours le même corps ; 429 |
| `POST /api/password/forgot` `{email}` | public | 202, toujours le même corps ; 429 |
| `POST /api/password/reset` `{token, password}` | public | 204 ; 400 lien invalide ; 422 ; 429 |
| `POST /api/admin/password/forgot`, `POST /api/admin/password/reset` | public | idem, pour les comptes back office |
| `POST /api/customers/me/password` `{currentPassword, newPassword}` | client | 200 `{token, refreshToken}` ; 403 mot de passe actuel faux ; 422 ; 429 après 5 erreurs en 15 minutes |
| `PATCH /api/customers` | client | 200 profil (avec `pendingEmail`) ; 403 `currentPassword` faux ; 409 email d'un autre compte ; 422 validation ou `currentPassword` absent pour un changement d'email ; 429 après 5 erreurs en 15 minutes |
| `POST /api/customers/me/email/confirm` `{token}` | client | 200 `{token, refreshToken}` ; 400 lien invalide, expiré, déjà utilisé, d'un autre compte ou remplacé ; 409 adresse prise entre-temps |

- **Aucune réponse ne dit si une adresse a un compte** (#62). L'inscription répond toujours 202 : une nouvelle adresse reçoit un lien de confirmation, une adresse déjà utilisée reçoit un lien pour choisir un nouveau mot de passe (le compte existant n'est jamais modifié, même non confirmé : sinon quelqu'un pourrait préinscrire l'adresse d'un autre avec un mot de passe qu'il connaît). Le mot de passe est haché dans les deux cas, pour que le temps de réponse ne les distingue pas. Le mot de passe oublié et le renvoi du lien répondent de même.
- **Adresse confirmée avant le premier login** : un compte non confirmé est refusé au login **exactement comme un mauvais mot de passe** (401 `Invalid credentials.`). Sinon, s'inscrire avec une adresse puis s'y connecter avec le mot de passe choisi révélerait si elle avait déjà un compte. L'app peut proposer « renvoyer le lien » sur un 401. Les comptes créés avant #62 sont considérés comme confirmés (migration). Un lien de réinitialisation confirme aussi l'adresse.
- **Compte désactivé** : contrôlé après le mot de passe (`checkPostAuth`). Avec un mauvais mot de passe, la réponse est celle d'un compte inconnu ; seul celui qui connaît le mot de passe apprend que le compte est désactivé.
- **Jetons envoyés par email** (`AccountToken`) : 256 bits aléatoires, seul le SHA-256 est stocké ; à usage unique (suppression atomique), un nouveau lien invalide le précédent ; confirmation valable 48 h, réinitialisation 1 h. Un jeton de compte back office est refusé sur l'endpoint client, et inversement.
- **Mot de passe** (#84) : une seule politique, la contrainte `PasswordPolicy` (`Identity/Infrastructure/Validator`), pour tout nouveau mot de passe, client (inscription, réinitialisation, changement, saisie par un admin) comme utilisateur back office. 8 à 4096 caractères, sans règle de composition (recommandation NIST SP 800-63B : la longueur et le refus des mots de passe connus comptent plus que les classes de caractères) ; un mot de passe présent dans une fuite connue est refusé (`NotCompromisedPassword`, Have I Been Pwned par k-anonymat : seuls les 5 premiers caractères du SHA-1 sortent du serveur). Si le service ne répond pas, la vérification est sautée plutôt que de bloquer la requête ; elle est désactivée en test (`validator.yaml`). Toute modification révoque les sessions et envoie l'email `password_changed`.
- **Changement d'email** (#65, #78) : l'email est l'identifiant de connexion et le JWT le porte, donc il ne change qu'une fois la nouvelle adresse prouvée.
  1. `PATCH /api/customers` avec `email` et `currentPassword` (le mot de passe protège d'un jeton volé qui déplacerait le compte vers une adresse de l'attaquant ; erreurs comptées par le limiteur `password_confirmation`). La nouvelle adresse devient `pendingEmail` et reçoit l'email `confirm_email_change` (lien `/confirm-email-change?token=…`, valable 24 h, à usage unique). L'email actuel et les sessions restent valables. Renvoyer l'adresse en attente envoie un nouveau lien (plafond `account_email_address`) ; renvoyer l'adresse actuelle annule le changement.
  2. `POST /api/customers/me/email/confirm` `{token}`, avec la session du client qui a fait la demande (le lien profond ouvre l'app, qui est connectée). L'email est remplacé, **toutes les sessions sont révoquées** (`sessionVersion`) et l'appelant reçoit un nouveau `{token, refreshToken}`, comme pour le changement de mot de passe. L'ancienne adresse reçoit `email_changed`, le client Stripe est mis à jour.
  - **Unicité : 409, pas 422.** 422 reste réservé au format de la requête (erreurs par champ du validateur) ; une adresse déjà prise dépend de l'état du serveur, c'est un conflit (même choix que l'API admin). Le contrôle est refait à la confirmation (une inscription a pu prendre l'adresse entre-temps : 409 et le changement en attente est annulé), et l'index unique tranche les requêtes concurrentes. Le 409 révèle qu'une adresse a un compte, mais seulement à un client connecté qui a donné son mot de passe, et limité : risque accepté.
  - **Par un admin** (`PATCH /api/admin/customers/{id}`, cas du client qui a perdu sa boîte) : l'email est remplacé tout de suite mais redevient non vérifié ; la nouvelle adresse reçoit un lien `verify_email` et le client ne peut plus se connecter avant de l'avoir utilisé. Sessions révoquées, ancienne adresse prévenue.
- **Téléphone** (#78) : facultatif, format international E.164 (`+33612345678`). Espaces, points, tirets, parenthèses et préfixe `00` sont acceptés et retirés ; un numéro national (`06…`) est refusé (422), faute de pays par défaut fiable. Une chaîne vide efface le numéro. Exposé par `GET /api/customers/me`, l'export RGPD et l'API admin (lecture).
- **Synchronisation Stripe** (#78) : un changement de nom, de téléphone ou d'email (une fois confirmé) est recopié sur le client Stripe par le port `PaymentCustomerProfileSyncInterface` (implémenté par `PaymentCustomerProfileSync`, voir [Paiement Stripe](#paiement-stripe-83-82)), si le client en a déjà un (sinon il est créé avec le profil courant au premier paiement). Au mieux : le profil local fait foi, l'appel suit l'enregistrement et un échec Stripe est journalisé sans faire échouer la requête ; le changement suivant renvoie tout le profil.
- **`birthDate` facultative** (#60) : le service n'en a pas besoin et une date déclarée ne prouve rien, donc pas de contrôle d'âge (la majorité relève des CGU). Si elle est fournie : date passée, après le 1er janvier 1900.
- **Langue des emails** : `locale` (`fr`, `en`, `de`, `it`) à l'inscription (sinon `Accept-Language`, sinon `fr`) et dans `PATCH /api/customers`, exposée par `GET /api/customers/me`. Les messages de validation de l'API suivent `Accept-Language`, puis cette `locale` (voir [Validation des entrées](#validation-des-entrées-84)).

### Limitation de débit (#62)

| Limiteur | Clé | Limite | Endpoints |
|---|---|---|---|
| `login_throttling` (firewalls) | IP et identifiant | 5 échecs par minute | `POST /api/login`, `POST /api/admin/login` (séparément) |
| `registration` | IP | 5 par 15 minutes | `POST /api/register` |
| `account_email_ip` | IP | 5 par 15 minutes | mot de passe oublié (client et admin), renvoi du lien de confirmation |
| `account_token` | IP | 10 par 15 minutes | confirmation de l'adresse, réinitialisation (client et admin) |
| `account_email_address` | adresse | 3 emails par heure | mêmes endpoints ; au-delà rien n'est envoyé, la réponse ne change pas |
| `password_confirmation` | client | 5 échecs par 15 minutes | changement de mot de passe, changement d'email, suppression du compte |
| `payment_intent` | compte | 10 par 10 minutes | `POST /api/payments/intents` |
| `locker_opening_*` | client, casier | voir [Ouverture d'un casier](#ouverture-dun-casier-58) | `POST /api/reservations/{id}/open` |

Les limites par IP s'appliquent sur `kernel.request`, avant la désérialisation : une requête invalide compte aussi. Un refus répond 429 avec `Retry-After`. Les tests déplacent l'horloge du rate limiter (`tests/Double/RateLimiterClock`) pour vérifier le déblocage après la fenêtre.
- **CORS** : `/api/admin/*` n'accepte que l'origine du front du back office, définie par la variable `BACKOFFICE_CORS_ALLOW_ORIGIN` (regex). Le reste de l'API garde la configuration par défaut.

## Ressources en lecture seule (référence : `Catalog`)

Mis en place par #104. Une ressource sans écriture n'a ni DTO d'entrée, ni processor, ni cas d'usage :

- la ressource (`Infrastructure/Api/Resource`) ne déclare que `Get` et `GetCollection`, chacune avec son provider. Aucune route d'écriture n'est générée (405 sur `POST`, `PATCH`, `PUT`, `DELETE`) ;
- le provider gère l'item et la collection (`$operation instanceof CollectionOperationInterface`). Il lit l'entité dans le repository Doctrine du module et la convertit avec `fromEntity()` ;
- la pagination reste celle d'API Platform (paramètre `page`, 30 éléments par page) grâce à `Shared/Infrastructure/Api/PaginatedCollection`, qui applique le service `Pagination` à une requête Doctrine et renvoie un `TraversablePaginator` de DTO. Les filtres sont lus dans `$context['filters']` (ex. `lockerBayId`) et documentés par un `Parameter` OpenAPI sur l'opération ;
- une relation affichée en résumé (la baie d'un casier, la société d'une baie) est un DTO simple dans `Infrastructure/Api/Dto`. La baie d'un casier porte son adresse (#94), ses durées minimale et maximale, sa majoration de dépassement et sa société (#77) ; la requête de la collection les charge par jointure. La société n'expose plus l'adresse de son siège : l'emplacement des casiers est l'adresse de la baie ; Une relation vers une autre ressource du module peut l'embarquer avec `#[ApiProperty(readableLink: true)]` ;
- seules les données utiles au client sont exposées : ni la carte ni la porte du casier, pas de SIRET, APE, téléphone ni utilisateurs de la société.

En écriture (`POST /api/payments/intents`), le casier est référencé par la chaîne `/api/lockers/{id}` (ou son id numérique). En lecture, le casier est embarqué (#77, voir [Lecture des réservations](#lecture-des-réservations-booking)).

## Recherche et disponibilité des baies (#94)

L'application mobile cherche les baies et lit leur stock en une requête, au lieu de charger tous les casiers.

### Endpoints

| Route | Rôle |
|---|---|
| `GET /api/locker_bays` | Recherche paginée des baies, avec leur stock |
| `GET /api/locker_bays/{id}` | Une baie avec son stock (mêmes paramètres de créneau, de taille et de recharge) |
| `GET /api/locker_bays/{id}/availability?startsAt=…&endsAt=…` | Chaque casier de la baie, par numéro : `available`, `unavailableReason` (`booked`, `out_of_service`, `duration_not_allowed`), `priceCents`, taille |

Une baie porte `address` (la sienne, voir plus bas), `distanceKm` (recherche géographique, sinon `null`), `lockers` (`total`, `available`, `minPriceCents`, `maxPriceCents`) et `sizes` (même stock par spécification, de la plus petite à la plus grande en volume). Les prix sont horaires, en centimes.

### Filtres

| Paramètre | Effet |
|---|---|
| `q` | Texte dans le nom de la baie, le nom de la société, la rue, le code postal ou la ville (insensible à la casse ; `%` et `_` sont littéraux) |
| `city` | Ville exacte de l'adresse de la baie (insensible à la casse) |
| `latitude`, `longitude`, `radius` | Baies à moins de `radius` km (10 par défaut, 100 au plus) du point, de la plus proche à la plus lointaine |
| `specificationId`, `rechargeable` | Ne compte que les casiers de cette taille, ou (non) rechargeables. Une baie sans casier correspondant n'est pas listée |
| `available=true` | Seulement les baies avec au moins un casier disponible sur le créneau |
| `startsAt`, `endsAt` | Créneau, ISO 8601 avec fuseau (`+` encodé en `%2B`). Sans créneau, la disponibilité est celle de l'instant présent |
| `page`, `itemsPerPage` | 30 baies par page, 100 au plus |

Comme ailleurs, un filtre invalide est ignoré, sauf le créneau : une seule borne, un format invalide ou un créneau refusé par les règles de réservation donnent un **422**, plutôt qu'un résultat calculé pour « maintenant » sans le dire. Tri : distance quand un point est donné, sinon nom puis id. Une baie sans aucun casier n'est jamais listée ; `GET /api/locker_bays/{id}` la renvoie avec un stock vide.

### Disponibilité : les règles de #73, lues via un port

Un casier est disponible sur un créneau quand la réservation de ce créneau passerait (`ReservationAvailabilityChecker`) :

- créneau valide : fin après le début, début au plus 5 minutes dans le passé et au plus 90 jours à l'avance (sinon 422) ;
- casier ni `OUT_OF_ORDER` ni `OFFLINE` (`out_of_service`) ;
- durée dans les bornes de la baie (`duration_not_allowed`), seulement pour un créneau explicite ;
- aucune réservation `PENDING`, `CONFIRMED` ou `ACTIVE` qui chevauche (`booked`).

`Catalog` ne réécrit pas ces règles. Il les lit via son port `Catalog/Domain/Port/LockerAvailabilityInterface`, implémenté par `Booking/Application/CatalogLockerAvailability`, qui s'appuie sur `ReservationAvailabilityChecker` (validité du créneau, statuts refusés) et sur `HeldSlotsInterface` (`ReservationRepository::lockerIdsHoldingSlot()`, même condition de chevauchement que `findOverlapping()`). La règle de durée est `LockerBay::acceptsDuration()`, utilisée par la réservation et par la recherche. Seul endroit où elle est réécrite : en SQL dans `LockerBayCatalogQuery`, pour filtrer et paginer en base.

La réponse est une photographie, sans verrou : un casier annoncé libre peut être pris avant la réservation, qui contrôle à nouveau sous verrou (409).

### Requêtes et index

- `LockerBayCatalogQuery` (SQL via DBAL) agrège en base : une requête pour le total, une pour la page (comptes, prix, distance), une pour les tailles des baies de la page, puis les baies et leur société par id. Avec la lecture des créneaux pris et le client authentifié, une page coûte **6 requêtes** quelle que soit sa taille (`LockerBaySearchTest`).
- Les créneaux pris sont lus en une requête pour tous les casiers (`SELECT DISTINCT locker_id`, index `(status, ends_at)` de #73) : au plus un id par casier, puis `NOT IN` dans la requête de recherche.
- Distance : filtre sur un rectangle englobant (index `idx_locker_bay_coordinates (latitude, longitude)`), puis haversine exacte. Ville : index `idx_locker_bay_city`.

### Adresse de la baie

`LockerBay` porte sa propre adresse (`LockerBayAddress`, embarquée : colonnes `address_*` de `locker_bay`, avec code postal). La migration reprend l'adresse de la société pour les baies existantes, ce que l'application affichait jusque-là. Dans l'API admin, `POST /api/admin/locker-bays` accepte `address` (l'adresse de la société si absente) et `PATCH` la remplace en entier. Une réservation embarque aussi l'adresse de la baie (`locker.lockerBay.address`).

## API admin (#108)

L'API du back office, sous `/api/admin/*`, remplace le back office Twig (#109). Elle suit le [modèle de référence](#modèle-dapi-référence--identity) : chaque module expose ses ressources admin dans `Infrastructure/Api/Resource/Admin` (DTO, providers et processors dans les sous-dossiers `Admin` correspondants), et les écritures passent par des cas d'usage d'`Application`.

### Rôles et périmètre (#61)

| Rôle | Qui | Périmètre |
|---|---|---|
| `ROLE_ADMIN` | administrateur de la plateforme | toutes les sociétés |
| `ROLE_OPERATOR` | tout compte back office (implicite, `User::getRoles()`) | sa société uniquement |

- **Le périmètre est appliqué dans les requêtes, pas endpoint par endpoint.** `Identity/Application/AdminScope` donne la société du compte (`company()`, `null` pour un `ROLE_ADMIN`). Chaque provider ou processor admin la passe à la requête Doctrine de son module (`paginateForAdmin()`, `findOneForAdmin()`, `AdminDashboardQuery`, `AdminLockerActivityQuery`), qui filtre sur `lockerBay.company`. Un enregistrement d'une autre société est donc **introuvable (404)**, jamais « interdit » : son existence n'est pas révélée.
- **Ce qui est réservé à `ROLE_ADMIN`** (403 pour un opérateur) : sociétés, création et modification des baies et des casiers, cartes (enrôlement, configuration, secret, câblage, suppression) et spécifications (#89), écriture sur les clients, utilisateurs back office. Un opérateur ouvre à distance les casiers de sa société (#89). Déclaré par `security: "is_granted('ROLE_ADMIN')"` sur l'opération.
- **Clients** : un opérateur lit les clients qui ont au moins une réservation sur un casier de sa société, en lecture seule.
- **Statut d'un casier** : jamais saisi, sauf la mise hors service (`outOfOrder`, #72). Les autres statuts suivent les réservations et la présence de la carte (voir [locker-websocket.md](locker-websocket.md#ce-que-le-serveur-enregistre)).
- **Prix, durées et majoration** : un opérateur fixe le prix (en centimes) des casiers de sa société et les durées et la majoration de ses baies ; un admin aussi, sur toutes les baies (#89).
- La liste complète des routes et de leurs règles d'accès est dans la PR #108 et dans la documentation OpenAPI.

### Conventions

- **Pagination** sur toutes les listes : `PaginatedCollection` (paramètre `page`, 30 éléments ; `itemsPerPage` jusqu'à 100, réglé pour toute l'API dans `api_platform.defaults`, #89). Les réponses JSON-LD portent `totalItems` et `view` ; le JSON simple ne renvoie que le tableau.
- **Filtres** lus dans `$context['filters']` et documentés par un `Parameter` OpenAPI (`q`, `companyId`, `lockerBayId`, `lockerId`, `status`, `period`, `deleted`). Une valeur invalide est ignorée.
- **Prix en centimes** (`priceCents`, entier). Plus aucun montant saisi en euros n'est analysé.
- **Requêtes d'une page** (#97) : les casiers comptés pour chaque baie (`lockers`) sont chargés pour toute la page en une requête (`LockerBayRepository::loadLockers()`, comme les cartes avec `devicesOf()`), `AdminCatalogApiTest` vérifie que le nombre de requêtes ne grandit pas avec la page. Le nombre de baies d'une société (`lockerBayCount`) est un `COUNT` SQL (collection `EXTRA_LAZY`), sans charger les baies. Les entités ne sont jamais sérialisées : seules les ressources DTO le sont.
- **Écritures** : `POST` pour créer (201), `PATCH` partiel (`null` ou absent = inchangé, `application/merge-patch+json` ou `application/json`), `PUT` pour remplacer un sous-ensemble cohérent (`/settings` d'une baie, `/price` d'un casier), `POST …/deactivate` et `…/reactivate` sans corps (200). Champs inconnus refusés (400, `allow_extra_attributes: false`).
- **Erreurs métier** : `CatalogHttpErrors` et `IdentityHttpErrors` traduisent `DuplicateCatalogEntry` et `EmailAlreadyInUse` en 409, `UnknownCatalogReference` (société, baie ou spécification inexistante) et `InvalidDurationRange` en 422, `CannotDeactivateOwnAccount` en 409, `CustomerAnonymized` en 409 (un client anonymisé par #66 ne peut plus être modifié ni réactivé).
- **Unicité** : SIRET et SIREN d'une société, nom d'une baie dans sa société, numéro d'un casier dans sa baie : vérifiés par les index uniques, traduits en `DuplicateCatalogEntry` par `save()`.
- **Documentation séparée** : chaque opération admin porte l'extension `x-apiplatform-tag: admin`. `GET /api/docs?filter_tags[]=admin` ou `bin/console api:openapi:export --filter-tags=admin` ne donne que l'API admin. Les tags d'affichage sont les `shortName` (`AdminCompany`, `AdminLocker`…).
- **Tableau de bord** (`GET /api/admin/dashboard`) : lecture multi-modules dans `Booking/Infrastructure/Doctrine/Admin/AdminDashboardQuery`, qui n'utilise que les entités (`Domain`) des autres modules.
- **Tests** : `tests/Functional/Admin/*` (deux sociétés, un opérateur et un client chacune, un admin) couvrent chaque règle d'accès : sans jeton, jeton client, opérateur d'une autre société, opérateur de la société, admin.

### Opérations sur les casiers (#89)

| Route | Accès | Rôle |
|---|---|---|
| `POST /api/admin/lockers/{id}/open` | opérateur (sa société) | ouverture à distance, corps `{"reason": "…"}` obligatoire (3 à 500 caractères) |
| `GET /api/admin/locker-actions?remote=true` | opérateur | ouvertures à distance seulement (`reason`, `requestedBy`) |
| `GET /api/admin/lockers`, `/{id}` | opérateur | état en direct : `online`, `lastSeenAt`, `doorState`, `doorStateChangedAt` ; filtre `?doorState=open` ; spécification détaillée (dimensions) |
| `GET /api/admin/locker-bays`, `/{id}` | opérateur | `devices` (`total`, `online`, `lastSeenAt`) et `lockers.openDoors` |
| `GET /api/admin/locker-devices`, `/{id}` | opérateur | `channelCount`, `online`, `doors` (chaque canal et le casier câblé, avec l'état de sa porte) |
| `POST /api/admin/locker-devices` | admin | enrôlement, `channelCount` facultatif (8 par défaut, 64 au plus) |
| `PATCH /api/admin/locker-devices/{id}` | admin | `channelCount` (pas sous un canal câblé, 409), `lockerBayId` (seulement sans casier câblé, 409) |
| `DELETE /api/admin/locker-devices/{id}` | admin | seulement sans casier câblé (409) ; la carte est déconnectée |
| `GET /api/admin/specifications`, `/{id}` | opérateur (toutes, elles sont communes) | `lockerCount` : casiers qui l'utilisent |
| `POST`, `PATCH`, `DELETE /api/admin/specifications…` | admin | nom unique (409) ; suppression refusée si un casier l'utilise (409) |
| `GET /api/admin/audit-log`, `/{id}` | opérateur (actions de sa société) | journal d'audit, filtres `actorId`, `companyId`, `resource`, `resourceId`, `since`, `until` |

Décisions :

- **Ouverture à distance** (`Device/Application/OpenLockerRemotely`) : réservée au périmètre de l'opérateur (404 sinon), sans aucune règle de réservation ni de statut (un casier hors service s'ouvre pour la maintenance, un casier occupé pour un client bloqué). Le motif est obligatoire (422 sinon). Chaque tentative est une `LockerAction` avec `requestedByUser` et `reason`, quelle que soit l'issue : succès 201 (l'action créée), carte en échec 502, sans réponse 504, avec l'id de l'action dans `detail`. Elle ne change ni la réservation ni le statut du casier. Pas de limite de débit : les opérateurs sont authentifiés et chaque ouverture est tracée deux fois (action et journal d'audit).
- **État en direct** : le serveur WebSocket enregistre chaque changement d'état d'une porte sur le casier câblé (`Locker.doorState`, `doorStateChangedAt`, cas d'usage `RecordDoorState`), y compris le premier `heartbeat` après une connexion (qui ne crée pas d'événement de porte). L'état est `unknown` tant que la carte ne l'a pas donné, et redevient `unknown` quand le casier change de porte. Une carte est `online` si elle a un secret et a envoyé un message depuis moins de `LOCKER_DEVICE_OFFLINE_AFTER` secondes (`DevicePresence`, même seuil que la détection hors ligne de #72) ; un casier non câblé n'est jamais en ligne. L'état de porte d'une carte hors ligne est le dernier connu : il faut le lire avec `online`. Le `status` du casier reste celui de #72 (`offline` posé par le serveur WebSocket) ; `Booking` peut lire `Locker::getDoorState()` et `DevicePresence::isOnline()`.
- **Cartes** : l'identifiant n'est pas modifiable (il est flashé avec le secret) : on enregistre une nouvelle carte. Le nombre de portes (`channelCount`) borne le câblage (`PUT /api/admin/lockers/{id}/door` refuse un canal au-delà, 422).
- **Spécifications** : communes à toutes les sociétés (comme avant), donc lisibles par tous les opérateurs et gérées par les seuls admins. Dimensions intérieures en centimètres, de 1 à 1000. Modifier une spécification modifie tous les casiers qui l'utilisent.
- **Pagination** : toutes les listes (admin et publiques) acceptent `itemsPerPage` (100 au plus).
- **Prix, durées et majoration** : inchangé depuis #108 (voir [Rôles et périmètre](#rôles-et-périmètre-61)).

### Journal d'audit (#89)

Module `Audit`. `AdminAuditListener` (`kernel.response`) enregistre une `AuditLogEntry` pour **chaque écriture réussie** (`POST`, `PUT`, `PATCH`, `DELETE`, réponse 2xx) d'un compte back office sous `/api/admin`, quel que soit le module : les endpoints de #88 et des autres tickets sont couverts sans code de leur part. Lectures, échecs (4xx, 5xx) et requêtes anonymes (connexion, mot de passe oublié) ne sont pas enregistrés.

- **Contenu** : date, utilisateur (id et email copiés), société de l'utilisateur (`null` pour un admin : il agit pour la plateforme), méthode, chemin, opération API Platform, ressource (`shortName`) et id (celui de l'URI, ou celui de la ressource créée), statut, IP, et le **corps de la requête**, ce qui dit « quoi » (le nouveau prix, le motif d'une ouverture…). Les clés contenant `password`, `secret` ou `token` sont masquées (`***`) à toute profondeur ; un corps de plus de 8 Ko est remplacé par la liste de ses clés. La réponse n'est pas stockée (le secret d'une carte n'y apparaît donc jamais).
- **Copie, pas de relation** : une entrée ne pointe vers aucune entité ; elle survit sans changement à la suppression ou à la modification du compte ou de la ressource.
- **Lecture** : un opérateur lit les entrées des comptes de sa société, un admin toutes. Pas d'écriture : le journal n'est ni modifiable ni supprimable par l'API.
- **Ne bloque jamais** : une erreur d'écriture du journal est journalisée (`error`), la réponse part quand même.
- **Différence avec le canal de log `audit`** (#95, [operations.md](operations.md#journal-daudit-canal-audit)) : celui-ci couvre toute l'API, sans aucune donnée personnelle, pour l'exploitation ; le journal en base sert à rendre des comptes sur les actions des opérateurs.

### Gestion des réservations (#88)

Le back office gère les réservations de sa société (périmètre #61 : une réservation d'une autre société est introuvable, 404, y compris pour les actions).

| Route | Effet |
|---|---|
| `GET /api/admin/reservations` | Liste paginée. Filtres : `q` (numéro `RES-…` ou id, email ou nom du client), `status` (une valeur ou une liste séparée par des virgules), `companyId`, `lockerBayId`, `lockerId`, `customerId`, `from` et `to` (créneau qui chevauche l'intervalle), `period` (`current`, `upcoming`, `past`), `overtimeOutstanding`, `disputed`, `openIncident`. |
| `GET /api/admin/reservations/{id}` | Détail : société, paiement (`paymentId`, `refundAmountCents`, `refundableAmountCents`, `refundId`), dépassement (`overtimePaymentId`, `overtimeChargeAttempts`, `overtimeOutstanding`), litige. |
| `GET /api/admin/reservations/{id}/timeline` | Chronologie : cycle de vie, journal d'audit, actions sur le casier (#58), incidents (#99), du plus ancien au plus récent. |
| `GET /api/admin/reservations/export` | Export CSV (`Accept: text/csv`) avec les mêmes filtres, sans pagination, 10 000 lignes au plus. |
| `POST /api/admin/reservations/{id}/cancel` | `reason` obligatoire ; `refund` : `policy` (défaut, règle client de #76), `full`, `partial` (avec `refundAmountCents`) ou `none`. `PENDING` ou `CONFIRMED` seulement, 409 sinon : une réservation `ACTIVE` se clôture. |
| `POST /api/admin/reservations/{id}/refund` | `reason` obligatoire, `amountCents` facultatif (le reste remboursable par défaut). Sur toute réservation payée, y compris annulée ou terminée. |
| `POST /api/admin/reservations/{id}/close` | `reason` obligatoire ; `waiveOvertime: true` clôture sans dépassement. Même règles que la clôture client (#75), heure serveur. |
| `POST /api/admin/reservations/{id}/overtime-reminder` | Dépassement impayé : nouveau débit hors session si le client y a consenti (#92) et que le débit est relançable (`failed`, `canceled`, `requires_payment_method`), sinon renvoi de l'email `overtime_charged`. 409 s'il n'y a rien de dû. |

Les actions répondent 200 avec la réservation. Champs inconnus refusés (400), `reason` de 3 à 1 000 caractères.

**Remboursements** (`Booking/Application/ReservationRefunder`, partagé avec l'annulation et les incidents) :

- Seul le paiement initial est remboursable, jamais le dépassement. Le cumul des remboursements est plafonné au montant payé (`refundableAmountCents`) : 422 au-delà, 409 s'il ne reste rien.
- Remboursement partiel via le port `PaymentGatewayInterface::refund()` de `Payment`, qui accepte désormais un montant (`null` = total). Chaque remboursement a sa clé d'idempotence : `refund-{id}`, puis `refund-{id}-{n}` (`refundRequests` sur la réservation).
- Un refus de Stripe est enregistré (`refundStatus = failed`) et renvoyé en 502, ou 503 avec `Retry-After` si Stripe est injoignable ; il n'est jamais compté dans le total.
- Le total remboursé est recalé par le webhook `charge.refunded` (`amount_refunded`, total chez Stripe). Les événements `refund.*` ne mettent plus à jour que le statut. Limite connue : un remboursement accepté puis refusé plus tard par la banque reste compté jusqu'au `charge.refunded` suivant.
- Le client reçoit `reservation_refunded` pour un remboursement seul, `reservation_cancelled` pour une annulation.

**Journal d'audit de la réservation** (`ReservationAuditEntry`, table `reservation_audit_entry`) : complète le [journal d'audit générique](#journal-daudit-89), qui enregistre déjà chaque écriture admin. Chaque action du back office et chaque incident écrit une ligne avec l'action, l'acteur (compte back office ou client, et une copie de son email qui survit à sa suppression), le motif, des détails JSON (mode et montant du remboursement, casiers d'origine et d'arrivée…) et la date. Il couvre aussi les actions du client sur ses incidents et garde le résultat métier (montant réellement remboursé, casier attribué), que le journal générique ne voit pas. Lu par la chronologie.

### Incidents (#99)

Un client signale un problème sur une réservation ; le support le traite. Entité `Booking/Domain/Entity/Incident`, table `incident`.

**Côté client :**

| Route | Effet |
|---|---|
| `POST /api/reservations/{id}/incidents` | `type` : `locker_wont_open`, `door_wont_close`, `locker_damaged`, `other` ; `description` facultative (2 000 caractères). Réservation payée `CONFIRMED` ou `ACTIVE`, ou terminée depuis moins de 24 heures (409 sinon). 201, ou 200 avec l'incident existant si le même problème est déjà signalé et non résolu. |
| `GET /api/incidents`, `GET /api/incidents/{id}` | Incidents du client (`reservationId` en filtre). `fallbackAvailable` dit si le recours en libre-service est possible. |
| `POST /api/incidents/{id}/fallback` | `action` : `reassign` (autre casier libre de la même baie et de la même spécification, même créneau, même prix) ou `refund` (annulation avec remboursement total, même après le début du créneau). L'incident est résolu. |
| `GET /api/support` | Public : `email` et `phone` du support (`SUPPORT_EMAIL`, `SUPPORT_PHONE`). |
| `POST /api/reservations/{id}/open` | Nouvelle tentative d'ouverture (#58), inchangée. |

**Recours en libre-service** (`IncidentFallbackPolicy`) : seulement pour `locker_wont_open`, sur une réservation `CONFIRMED` payée (jamais ouverte), dans sa fenêtre d'ouverture (15 minutes avant le début jusqu'à la fin), et **si la plateforme confirme la panne** (`LockerDiagnostics::failureConfirmed()`) : casier `offline` ou `out_of_order` (#129), casier sans carte, ou dernière tentative d'ouverture en échec. Sinon 409 avec la raison : le client réessaie ou attend le support. Ainsi, un client ne peut pas se faire rembourser un créneau qui fonctionne.

À la création, un instantané du diagnostic est gardé sur l'incident (`diagnostics` : statut du casier, carte et dernière connexion, tentatives d'ouverture et événements de porte des dernières 24 heures, lus dans `Device` par `DoctrineLockerDiagnostics`). Les exploitants de la société et `SUPPORT_EMAIL` reçoivent l'email `incident_reported` (en français, lien vers `BACKOFFICE_APP_URL/incidents/{id}`).

**Côté back office :**

| Route | Effet |
|---|---|
| `GET /api/admin/incidents` | Non résolus d'abord. Filtres : `status`, `type`, `companyId`, `lockerBayId`, `lockerId`, `reservationId`. |
| `GET /api/admin/incidents/{id}` | Détail avec le diagnostic, le client, la réservation, qui a pris en charge et résolu. |
| `POST /api/admin/incidents/{id}/acknowledge` | Prise en charge (idempotente). |
| `POST /api/admin/incidents/{id}/resolve` | `resolution` : `refunded` (`refundAmountCents` facultatif ; annule une réservation pas encore ouverte, sinon rembourse seulement), `reassigned` (`lockerId` facultatif, un casier de la société), `extended` (`extensionMinutes`, 1 440 au plus, prolongation gratuite si le casier est libre), `remote_opened` (enregistrement seul : l'ouverture se fait avec `POST /api/admin/lockers/{id}/open`, #89), `no_action` (`note` obligatoire). 409 si déjà résolu ; un remboursement refusé laisse l'incident ouvert. Le client reçoit l'email et le push `incident_resolved`. |

Pas de création automatique d'incident quand un casier passe hors ligne : la détection (#129) met à jour le statut du casier, qui suffit à confirmer la panne au moment du signalement.

## Dates et fuseaux horaires (#85)

Une date ne dépend jamais du fuseau du serveur, du client ni de la base.

### Décisions

- **Tout instant est en UTC** : stockage, calculs (créneaux, expiration, dépassement, rappels, ouverture, tâches planifiées) et réponses de l'API.
- **Le fuseau des casiers (`APP_TIMEZONE`, `Europe/Paris`) ne sert qu'à l'affichage et aux périodes calendaires** : dates des emails, des push et des factures, année de la série des factures, mois des reversements, jours du chiffre d'affaires admin. Un seul fuseau pour toutes les baies : elles sont toutes en France métropolitaine. Un fuseau par baie viendra si une baie s'ouvre ailleurs.
- **Entrée : ISO 8601 avec décalage obligatoire** (`Z` ou `±hh:mm`, `±hhmm` accepté), secondes et fractions facultatives, `T` obligatoire : `2026-12-24T10:00:00+01:00`, `2026-12-24T09:00:00Z`. Une date sans décalage (`2026-12-24T10:00:00`), une date seule, un format relatif (`tomorrow`), un timestamp ou une date impossible (`2026-02-30`, `24:00`) sont refusés. Le décalage dit à quel instant le client pense ; le serveur ne devine jamais.
- **Erreur** : 422 dans un corps, violation sur le champ (#84, `message` : `startsAt must be an ISO 8601 date and time with an offset (Z or ±hh:mm), e.g. 2026-12-24T10:00:00+01:00; "2026-12-24T10:00:00" given.`), 400 dans les filtres admin (`from`, `to`, `since`, `until`, qui ne sont plus ignorés quand ils sont invalides), 422 dans la recherche des baies (même code que les autres erreurs de créneau, #94). Dans une query string, `+` s'encode en `%2B` ; un `+` arrivé en espace est remis.
- **Sortie : UTC, ISO 8601 avec décalage** `+00:00` (`2026-12-24T09:00:00+00:00`), quel que soit le décalage envoyé. Le client convertit pour l'affichage.
- **Date calendaire** (date de naissance) : `AAAA-MM-JJ` en entrée et en sortie, sans heure ni fuseau (`#[Context([DateTimeNormalizer::FORMAT_KEY => '!Y-m-d'])]`).
- **Cartes des casiers** : les horodatages du protocole (`serverTime`, `expiresAt`) sont des timestamps Unix, sans fuseau ; les événements sont horodatés par le serveur à la réception (voir [locker-websocket.md](locker-websocket.md)).
- **Pas de reprise de données** : rien n'est en production et PHP tournait déjà en UTC dans les images ; le type de colonne ne change pas, aucune migration n'est nécessaire.

### Mise en œuvre

| Couche | Élément | Rôle |
|---|---|---|
| PHP | `date.timezone = UTC` (`docker/apache/php.ini`, `docker/prod/php.ini`), `App\Kernel::boot()`, `tests/bootstrap.php` | `new \DateTimeImmutable()` et l'horloge sont en UTC, même sur un PHP sans la configuration des images. |
| Base | `UtcDateTimeImmutableType` (remplace `datetime_immutable` dans `doctrine.yaml`) | Convertit en UTC avant l'écriture et lit les colonnes `DATETIME` comme de l'UTC : une date en `+02:00` ne peut pas être stockée avec son heure locale. Le type `date_immutable` (dates calendaires) ne change pas. |
| Base | `UtcSessionMiddleware` (middleware DBAL) | `SET time_zone = '+00:00'` à chaque connexion : `NOW()` et `CURRENT_TIMESTAMP` sont en UTC. |
| Domaine | `Shared\Domain\Time\Utc` | `parse()` (ISO 8601 avec décalage, sinon `InvalidDateTime`), `of()` (même instant en UTC), `format()`. `Reservation` garde son créneau en UTC (`setStartsAt()`, `setEndsAt()`, `extendUntil()`, `complete()`). |
| API | `UtcDateTimeNormalizer` (remplace le `DateTimeNormalizer` de Symfony) | Entrée stricte, sortie en UTC. Une propriété qui déclare son format garde le comportement de Symfony, en UTC. |
| API | `DenormalizationErrorListener` | API Platform remplace l'erreur d'un champ d'un DTO d'entrée par « The input data is misformatted. » : quand l'erreur est écrite pour le client, son message devient le `detail` du 400. |
| API | `PaginatedCollection::dateTimeFilter()` | Filtres de date des listes admin. |

Les durées se calculent en secondes écoulées (`getTimestamp()`) ou par `modify('±N minutes')` sur des dates UTC : une réservation de 01:00 à 04:00 (heure de Paris) le jour du passage à l'heure d'été dure 2 heures et coûte 2 heures. Les périodes calendaires partent de minuit dans `APP_TIMEZONE` et sont converties en UTC pour les requêtes : mars commence le 28 février à 23:00 UTC et finit le 31 mars à 22:00 UTC (`PayoutPeriod`).

### Tests

`UtcTest`, `UtcDateTimeImmutableTypeTest`, `UtcDateTimeNormalizerTest` (unitaires), `DaylightSavingTimeTest` (prix, dépassement, rappels et ouverture autour des changements d'heure du 29 mars et du 25 octobre 2026), `PayoutPeriodTest`, `ReservationMaintenanceScheduleTest` et `TimezoneSafeDatesTest` (fonctionnel : session MariaDB, stockage et sortie en UTC, 422 sans décalage).

## Vérification avec deptrac

- Configuration : [`deptrac.yaml`](../deptrac.yaml). Une couche deptrac par couple module/couche (`Booking_Domain`, `Booking_Application`…), plus `DataFixtures` et `Http` (types `HttpFoundation` et exceptions `HttpKernel`).
- Baseline : [`deptrac.baseline.yaml`](../deptrac.baseline.yaml), qui listait les violations existantes au moment de #102. Elle est vide depuis #105.
- Vérification **en local, avant chaque push**, par `make deptrac` (inclus dans `make check`, voir [quality.md](quality.md)) : il n'y a pas de CI automatique. deptrac échoue sur toute violation absente de la baseline.

En local :

```bash
docker compose exec apache vendor/bin/deptrac analyse
```

### Règle de la baseline

La baseline ne doit que **diminuer**. Un sous-ticket qui corrige une violation retire l'entrée correspondante. Une PR ne doit jamais ajouter d'entrée pour faire passer du nouveau code. Pour la régénérer après une correction :

```bash
docker compose exec apache vendor/bin/deptrac analyse --formatter=baseline --output=deptrac.baseline.yaml
```

Puis vérifier dans le diff que seules des lignes ont été retirées.

## Écarts connus

La baseline contenait 14 dépendances interdites au moment de #102. #103 en a retiré 4 (`Customer` → contrôleurs, `ReservationPostProcessor` → `CustomerRepository`), #104 en a retiré 1 (`ApiStripePaymentController` → `LockerRepository`), #105 a retiré les 9 dernières (processors référencés par `#[ApiResource]` sur `Reservation`, services `Booking/Application` dépendant de Doctrine, de `StripeClient` ou d'exceptions HTTP, contrôleur de paiement dépendant du repository Doctrine de `Booking`). **La baseline est vide** : toute nouvelle violation fait échouer deptrac.

Le lien entité → repository (`repositoryClass`, 8 entités) n'est pas dans la baseline : c'est une exception permanente, déclarée dans `deptrac.yaml` (voir la règle 6).

Autres écarts non détectables par deptrac :

- `Booking` lit et verrouille les casiers via `Domain/Repository/LockerLookupInterface` (implémentation Doctrine dans `Booking/Infrastructure`), plutôt que via `LockerRepositoryInterface` de `Catalog`, pour garder le verrou pessimiste dans la transaction de réservation.
- Une réservation `ACTIVE` non clôturée bloque l'ouverture du casier par la réservation suivante (409) jusqu'à sa clôture automatique, 2 heures après sa fin (#74).
- API admin (#108) : #88 (gestion des réservations), #99 (incidents) et #89 (ouverture à distance, état temps réel, cartes, spécifications, journal d'audit) sont livrés, voir [Gestion des réservations](#gestion-des-réservations-88) et [Opérations sur les casiers](#opérations-sur-les-casiers-89). L'API admin ne propose ni la création ni la suppression de clients, ni la suppression de sociétés, de baies ou de casiers, ni la saisie manuelle de `lastSeenAt` (hors liste de #108).
- Incidents (#99) : la résolution `remote_opened` n'ouvre rien, elle enregistre une ouverture faite par `POST /api/admin/lockers/{id}/open` (#89). L'email `reservation_cancelled` d'une annulation admin sans remboursement reprend le texte « non remboursable » de #76.

## Configuration liée à la structure

| Fichier | Rôle |
|---|---|
| `config/packages/doctrine.yaml` | Un mapping par module (`Identity`, `Catalog`, `Booking`, `Payment`, `Device`) pointant sur `src/<Module>/Domain/Entity` |
| `config/packages/api_platform.yaml` | `mapping.paths` : uniquement les dossiers `Infrastructure/Api/Resource` des modules qui exposent une API (`Device` n'en a plus) |
| `config/routes.yaml` | Un import d'attributs par dossier `Infrastructure/Controller` (`Payment`, seul module qui garde un contrôleur : le webhook Stripe) |
| `config/packages/rate_limiter.yaml` | Limiteurs des endpoints publics du compte, de confirmation par mot de passe, de création de paiement et d'ouverture de casier (voir [Limitation de débit](#limitation-de-débit-62)) |
| `config/packages/mailer.yaml`, `messenger.yaml`, `translation.yaml` | Envoi des emails, worker et langues (voir [emails.md](emails.md)) |
| `compose.yml` (service `scheduler`) | Worker des tâches planifiées du cycle de vie des réservations (`scheduler_reservations`) |
| `config/services.yaml` | Autoconfiguration de `src/` (sauf les objets du serveur WebSocket construits sur la boucle d'événements), alias des ports `LockerGatewayInterface` (faux en mémoire en `when@test`), `PaymentGatewayInterface` (adapter Stripe) et `PayoutGatewayInterface` (Stripe Connect, #98), clés Stripe (`StripeClientProvider`, `StripeWebhookVerifier`), versions des documents légaux (`app.legal_documents`, #92) |
| `config/packages/security.yaml` | Providers sur `App\Identity\Domain\Entity\User` et `Customer`, firewalls client et admin, hiérarchie de rôles (voir [Authentification](#authentification)) |

## Ajouter du code

- Une nouvelle entité va dans `src/<Module>/Domain/Entity`. Si elle appartient à un module qui n'a pas encore d'entité (`Shared`), ajouter le mapping Doctrine correspondant.
- Un nouveau cas d'usage va dans `src/<Module>/Application/<CasDUsage>/`, une classe par cas d'usage avec sa commande, sans type HTTP.
- Un nouvel endpoint suit le [modèle de référence](#modèle-dapi-référence--identity) : ressource DTO, DTO d'entrée validé, provider ou processor qui appelle le cas d'usage.
- Un appel à un système externe passe par une interface dans `Domain/Port` et une implémentation dans `Infrastructure`.
- Avant chaque push : `make check` (voir [quality.md](quality.md)).
