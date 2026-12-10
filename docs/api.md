# API : vue d'ensemble

La référence de l'API est la **documentation OpenAPI** générée par API
Platform : chaque route, ses paramètres, ses corps et ses réponses. Ce document
donne la carte des routes et renvoie vers les documents qui expliquent les
règles métier.

## Documentation OpenAPI

Servie par une stack de **dev** uniquement (la production répond 404, voir
[security.md](security.md#documentation-de-lapi)) :

| Adresse (port de dev par défaut) | Contenu |
|---|---|
| http://localhost:15436/api/docs | Swagger UI, avec « Authorize » pour coller un JWT |
| http://localhost:15436/api/docs?filter_tags[]=admin | API admin seule |
| http://localhost:15436/api/docs.jsonopenapi | Spécification OpenAPI (JSON) |

Export dans un fichier, par exemple pour l'importer dans Postman ou Insomnia
(*Import > OpenAPI*), ou pour générer un client :

```bash
docker compose exec apache php bin/console api:openapi:export --output=var/openapi.json
docker compose exec apache php bin/console api:openapi:export --yaml --output=var/openapi.yaml
docker compose exec apache php bin/console api:openapi:export --filter-tags=admin --output=var/openapi-admin.json
```

## Conventions

- **Formats** : JSON (`application/json`) ou JSON-LD (`application/ld+json`) ;
  `PATCH` accepte `application/merge-patch+json` ou `application/json`.
- **Authentification** : en-tête `Authorization: Bearer <JWT>`. Le JWT dure
  15 minutes ; le refresh token (à usage unique, 30 jours glissants) en donne
  un nouveau. Un compte client et un compte back office ont chacun leur
  connexion, leur rafraîchissement et leur déconnexion ; un jeton de l'un est
  refusé par l'autre. Détail : [architecture.md](architecture.md#authentification).
- **Pagination** : toutes les listes, 30 éléments par page (`page`),
  `itemsPerPage` jusqu'à 100.
- **Erreurs** : format API Platform (`application/problem+json`), message dans
  `detail`. Toute 422 porte `violations` (`propertyPath`, `message`, `code`),
  y compris une valeur du mauvais type et une règle métier ; messages dans la
  langue d'`Accept-Language`, sinon celle du client (#84, détail :
  [architecture.md](architecture.md#validation-des-entrées-84)). 429 avec
  `Retry-After` quand un limiteur refuse. Codes par cas :
  [architecture.md](architecture.md#format-des-erreurs-pour-le-mobile).
- **Montants** en centimes (`…Cents`, entiers).
- **Dates** (#85) : en entrée, ISO 8601 avec décalage obligatoire
  (`2026-12-24T10:00:00+01:00` ou `…Z`, `+` encodé en `%2B` dans une query
  string), sinon 422 sur le champ dans un corps, 400 dans un filtre ; en sortie, toujours en UTC
  (`2026-12-24T09:00:00+00:00`). Date de naissance : `AAAA-MM-JJ`. Détail :
  [architecture.md](architecture.md#dates-et-fuseaux-horaires-85).

## API client (`/api`, application mobile)

| Domaine | Routes | Détail |
|---|---|---|
| Compte | `POST /api/register`, `/register/verify`, `/register/resend-verification`, `POST /api/password/forgot`, `/password/reset` | [architecture.md](architecture.md#compte-client-et-mot-de-passe-60-62-63-64) |
| Session | `POST /api/login`, `/token/refresh`, `/logout` | [architecture.md](architecture.md#sessions--jeton-daccès-court-et-refresh-token-67) |
| Profil et RGPD | `GET`/`DELETE /api/customers/me`, `PATCH /api/customers`, `POST /api/customers/me/password`, `/me/email/confirm`, `GET /api/customers/me/export` | [architecture.md](architecture.md#suppression-de-compte-et-export-des-données-rgpd-66) |
| Documents légaux | `GET /api/legal/documents`, `GET`/`POST /api/customers/me/legal-acceptances` | [architecture.md](architecture.md#cgu-cgv-et-consentement-92) |
| Catalogue | `GET /api/locker_bays` (recherche), `/locker_bays/{id}`, `/locker_bays/{id}/availability`, `GET /api/lockers`, `GET /api/specifications` | [architecture.md](architecture.md#recherche-et-disponibilité-des-baies-94) |
| Réservation et paiement | `POST /api/payments/intents` (crée la réservation et le paiement), `GET /api/reservations[/{id}]`, `POST /api/reservations/{id}/cancel`, `/open`, `/close`, `/overtime-payment` | [architecture.md](architecture.md#cycle-de-vie-dune-réservation-73-à-76-59) |
| Incidents et support | `POST /api/reservations/{id}/incidents`, `GET /api/incidents[/{id}]`, `POST /api/incidents/{id}/fallback`, `GET /api/support` | [architecture.md](architecture.md#incidents-99) |
| Factures | `GET /api/invoices[/{id}]`, `/invoices/{id}/pdf` | [invoicing.md](invoicing.md) |
| Notifications | `POST /api/push-devices`, `DELETE /api/push-devices/{token}`, `GET`/`PATCH /api/notification-preferences` | [notifications.md](notifications.md) |

Parcours type d'une réservation : `GET /api/locker_bays?…&startsAt=…&endsAt=…`,
`GET /api/locker_bays/{id}/availability`, `POST /api/payments/intents` (la
feuille de paiement Stripe de l'app confirme le paiement, le webhook confirme
la réservation), `POST /api/reservations/{id}/open` au début du créneau, puis
`POST /api/reservations/{id}/close`.

## API admin (`/api/admin`, back office)

Rôles : `ROLE_ADMIN` (toutes les sociétés) et opérateur de société (sa société
seulement). Chaque écriture réussie est enregistrée dans le journal d'audit.
Règles d'accès : [architecture.md](architecture.md#api-admin-108).

| Domaine | Routes |
|---|---|
| Session et comptes | `POST /api/admin/login`, `/token/refresh`, `/logout`, `/password/forgot`, `/password/reset`, `GET /api/admin/me`, `/api/admin/users`, `/api/admin/customers` (lecture, modification, `deactivate`, `reactivate`) |
| Catalogue | `/api/admin/companies`, `/locker-bays` (+ `PUT …/settings`), `/lockers` (+ `PUT …/price`, `GET`/`PUT …/door`, `POST …/open`), `/specifications` |
| Cartes des casiers | `/api/admin/locker-devices` (+ `rotate-secret`, `revoke`), `GET /api/admin/locker-actions`, `/locker-events` |
| Réservations | `GET /api/admin/reservations` (+ `/export` CSV, `/{id}/timeline`), `POST …/{id}/cancel`, `/refund`, `/close`, `/overtime-reminder` |
| Incidents | `GET /api/admin/incidents[/{id}]`, `POST …/acknowledge`, `/resolve` |
| Facturation et reversements | `/api/admin/invoices` (+ `/pdf`, `/send`), `/payout-accounts` (+ `onboarding-link`, `refresh`, `commission`), `/payouts`, `GET /api/admin/revenue` |
| Pilotage | `GET /api/admin/dashboard`, `GET /api/admin/audit-log` |

## Hors API REST

| Route | Rôle | Détail |
|---|---|---|
| `POST /api/stripe/webhook` | Événements Stripe (paiements, remboursements, litiges) | [architecture.md](architecture.md#webhook-82) |
| `GET /health` | Santé de l'API et de la base (200 ou 503) | [deployment.md](deployment.md#route-de-santé) |
| `wss://<domaine>/locker-ws` (dev : `ws://localhost:15437/`) | Connexion des cartes des casiers | [locker-websocket.md](locker-websocket.md) |

Liste brute des routes d'une stack de dev :
`docker compose exec apache php bin/console debug:router`.
