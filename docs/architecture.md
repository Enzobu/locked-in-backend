# Architecture du backend

Le backend est un **monolithe modulaire** avec un découpage hexagonal léger. Le code est rangé par contexte métier (module), puis par couche. La cible et les décisions sont décrites dans l'epic #101 ; ce document décrit la structure en place et les règles à respecter.

> **État de transition.** La structure a été posée par #102, par un déplacement mécanique sans changement de comportement. Plusieurs écarts à la cible restent volontairement en place ; ils sont listés dans [Écarts connus](#écarts-connus) et seront résorbés par les sous-tickets #103 à #109.

## Modules

| Module | Responsabilité | Contenu actuel |
|---|---|---|
| `Identity` | Comptes, authentification, JWT | `User`, `Customer`, `Address`, user checker, handler d'échec de login, contrôleurs client (`me`, mise à jour, mot de passe, inscription) |
| `Catalog` | Offre de casiers | `Company`, `LockerBay`, `Locker`, `Specification`, `LockerStatus`, filtre de collection des casiers |
| `Booking` | Réservations | `Reservation`, `ReservationStatus`, tarification, disponibilité, cycle de vie, synchronisation du statut des casiers, processors API, commande d'expiration |
| `Payment` | Paiement Stripe | `StripeClient`, contrôleur paiements / clôture / webhook |
| `Device` | Pilotage physique des casiers | `LockerAction`, `LockerEvent`, `LockerActionStatus`, port `LockerGatewayInterface`, passerelle WebSocket |
| `Shared` | Briques communes (horloge, exceptions, types) | vide pour l'instant |

Hors modules :

- `src/BackOffice/` : back office Twig (contrôleurs `Admin*`, `HomeController`, formulaires). **Provisoire**, déplacé tel quel et supprimé par #109. Les templates restent dans `templates/`.
- `src/DataFixtures/` : fixtures de développement, qui touchent toutes les entités.
- `src/Kernel.php`.

## Couches

Chaque module contient trois couches :

```
src/<Module>/
  Domain/            entités Doctrine, enums, règles métier pures, interfaces des ports
    Entity/
    Enum/
    Port/            interfaces vers les systèmes externes (ex. LockerGatewayInterface)
    Service/         règles métier sans dépendance technique (ex. ReservationPricingService)
  Application/       cas d'usage : un cas d'usage par classe à terme
  Infrastructure/
    Api/             ressources API Platform (DTO), providers, processors
    Controller/      contrôleurs HTTP écrits à la main (seul le webhook Stripe restera)
    Doctrine/        repositories, extensions de requête API Platform
    Console/         commandes Symfony
    Security/        user checkers, handlers d'authentification
    Stripe/, WebSocket/ …  adapters vers les systèmes externes
```

Une couche sans contenu contient un `.gitkeep`.

## Règles

1. `Domain` ne dépend ni d'`Application` ni d'`Infrastructure`.
2. `Application` ne dépend pas d'`Infrastructure`.
3. Un module n'utilise d'un autre module que son `Domain` et son `Application` (cas d'usage publics). L'`Infrastructure` d'un module est privée.
4. `Shared` ne dépend d'aucun module ; tous les modules peuvent utiliser `Shared`.
5. Aucun type HTTP (`Request`, `Response`, exceptions `HttpKernel\Exception\*`) dans `Domain` ni `Application`. Les cas d'usage lèvent des exceptions métier, traduites en HTTP dans `Infrastructure`.
6. Les entités gardent leurs attributs Doctrine : on ne sépare pas modèle de domaine et mapping. Conséquence assumée : `#[ORM\Entity(repositoryClass: …)]` fait pointer chaque entité vers son repository, dans `Infrastructure/Doctrine`. Cette dépendance est autorisée explicitement dans `deptrac.yaml` (`skip_violations`), uniquement pour le couple entité → son propre repository.
7. Cible (pas encore appliquée) : aucune entité ne porte `#[ApiResource]` ; l'API expose des DTO dédiés, via des providers et processors qui appellent un cas d'usage. Seule exception : le webhook Stripe, qui reste un contrôleur.
8. Les ports (interfaces dans `Domain/Port`) sont réservés aux systèmes externes : paiement, casiers, email, push.

Les règles 1 à 5 sont vérifiées automatiquement par [deptrac](https://github.com/deptrac/deptrac).

## Vérification avec deptrac

- Configuration : [`deptrac.yaml`](../deptrac.yaml). Une couche deptrac par couple module/couche (`Booking_Domain`, `Booking_Application`…), plus `BackOffice`, `DataFixtures` et `Http` (types `HttpFoundation` et exceptions `HttpKernel`).
- Baseline : [`deptrac.baseline.yaml`](../deptrac.baseline.yaml), qui liste les violations existantes au moment de #102.
- Vérification **en local, avant chaque push** : la CI n'est plus déclenchée automatiquement. Le workflow [`.github/workflows/ci.yml`](../.github/workflows/ci.yml) (tests, deptrac, php-cs-fixer) reste lançable à la main depuis l'onglet Actions. deptrac échoue sur toute violation absente de la baseline.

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

La baseline contient 14 dépendances interdites au moment de #102, regroupées par cause :

| Cause | Violations | Résorbé par |
|---|---|---|
| Les entités `Customer` et `Reservation` référencent des contrôleurs et processors API Platform dans leurs attributs `#[ApiResource]` | 5 | Passage aux DTO (#103 à #108) |
| Services `Booking/Application` qui utilisent des repositories Doctrine, `StripeClient` sans interface, ou lèvent des exceptions HTTP | 6 | Sous-tickets Booking et Payment |
| Contrôleur de paiement et processor de réservation qui utilisent les repositories d'autres modules | 3 | Sous-tickets Booking et Payment |

Le lien entité → repository (`repositoryClass`, 8 entités) n'est pas dans la baseline : c'est une exception permanente, déclarée dans `deptrac.yaml` (voir la règle 6).

Autres écarts non détectables par deptrac :

- Toutes les entités portent encore `#[ApiResource]` ; `api_platform.mapping.paths` pointe donc sur les dossiers `Domain/Entity`.
- `LockerCommandResult` (port `Device`) transporte un code de statut HTTP sous forme d'entier.
- `ApiStripePaymentController` regroupe paiement, clôture de réservation et webhook ; il a été déplacé d'un bloc dans `Payment`.
- `ReservationPostProcessor` re-parse le JWT à la main.
- `src/BackOffice` est autorisé à dépendre de tout, en attendant sa suppression par #109.

## Configuration liée à la structure

| Fichier | Rôle |
|---|---|
| `config/packages/doctrine.yaml` | Un mapping par module (`Identity`, `Catalog`, `Booking`, `Device`) pointant sur `src/<Module>/Domain/Entity` |
| `config/packages/api_platform.yaml` | `mapping.paths` sur les mêmes dossiers, tant que les entités portent `#[ApiResource]` |
| `config/routes.yaml` | Un import d'attributs par dossier `Infrastructure/Controller`, plus `src/BackOffice/Controller` |
| `config/services.yaml` | Autoconfiguration de `src/`, alias du port `LockerGatewayInterface`, tags des extensions Doctrine |
| `config/packages/security.yaml` | Providers sur `App\Identity\Domain\Entity\User` et `Customer` |

## Ajouter du code

- Une nouvelle entité va dans `src/<Module>/Domain/Entity`. Si elle appartient à un module qui n'a pas encore d'entité (`Payment`, `Shared`), ajouter le mapping Doctrine correspondant.
- Un nouveau cas d'usage va dans `src/<Module>/Application`, une classe par cas d'usage, sans type HTTP.
- Un appel à un système externe passe par une interface dans `Domain/Port` et une implémentation dans `Infrastructure`.
- Avant chaque push : `make test` et `docker compose exec apache vendor/bin/deptrac analyse`.
