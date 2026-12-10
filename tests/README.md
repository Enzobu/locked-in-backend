# Tests

PHPUnit test suite for the business logic added around reservations and payments.

- `tests/Unit/` — fast unit tests for the pure domain services (pricing,
  availability rules, locker state), no database or HTTP.
- `tests/Functional/` — HTTP functional tests using the API Platform test
  client (`AbstractApiTestCase`). They hit the real endpoints in-process (no
  running web server), seed the data they need and reset the test database
  before each test.

## Setup (once)

The functional tests use a dedicated `app_test` database. The `app` MariaDB user
must be allowed to use it:

```bash
docker compose exec database mariadb -uroot -proot_password \
  -e "CREATE DATABASE IF NOT EXISTS app_test; GRANT ALL ON app_test.* TO 'app'@'%'; FLUSH PRIVILEGES;"

make test-init   # rebuilds the test schema from the migrations
```

The schema comes from the migrations only, never from `doctrine:schema:update`
(see [docs/database.md](../docs/database.md)). The functional tests apply the
pending migrations on their own, and `Functional/DatabaseSchemaTest.php` fails
when the migrated schema differs from the mapping.

JWT keys must exist (shared with the dev env):

```bash
docker compose exec apache php bin/console lexik:jwt:generate-keypair --skip-if-exists
```

## Run

```bash
make test
# or a single suite / file:
docker compose exec apache php vendor/bin/phpunit tests/Unit
docker compose exec apache php vendor/bin/phpunit tests/Functional/ReservationGuardTest.php
```

## What is covered

| Area | File |
|------|------|
| Anti double-booking, booking window (past start, 90 days ahead), min/max duration, unbookable lockers | `Functional/ReservationGuardTest.php` |
| Double booking under concurrency (parallel processes, locker row lock) | `Functional/ReservationConcurrencyTest.php` |
| Cancellation (`POST /api/reservations/{id}/cancel`) + illegal transitions | `Functional/ReservationLifecycleTest.php` |
| Auto-expiry command (payment cancelled at the provider) | `Functional/ReservationExpirationTest.php` |
| Automatic completion, overtime retries, schedule | `Functional/ReservationMaintenanceTest.php` |
| Stripe webhook (confirm/fail, locker sync, idempotency, signature, refunds, late payment refunded) | `Functional/StripeWebhookTest.php` |
| Payment idempotency | `Functional/PaymentIdempotencyTest.php` |
| Payment intent creation / reuse, close at server time with overtime charge, unpaid overtime blocking and settled in the app, refund (fake gateway) | `Functional/PaymentFlowTest.php` |
| Reservation write lockdown (no generic POST / PATCH / PUT / DELETE, owner filtering) | `Functional/ReservationWriteLockdownTest.php` |
| Password change | `Functional/CustomerPasswordTest.php` |
| Registration, embedded address, validation, rate limit | `Functional/RegistrationTest.php`, `Functional/RateLimitTest.php` |
| Booking emails (receipt, reminder, overtime, cancellation and refund) in every language, push notifications queued, reminders | `Functional/BookingNotificationTest.php`, `Unit/Booking/Application/SendReservationRemindersTest.php`, `Unit/Booking/Application/ReservationNotifierTest.php` |
| Push device tokens and notification preferences, FCM adapter | `Functional/PushNotificationApiTest.php`, `Unit/Notification/` |
| Profile read / update (`/api/customers/me`, `PATCH /api/customers`, phone, email change and its confirmation) | `Functional/CustomerProfileTest.php` |
| No generic Customer / Address endpoints, no customer leak in other resources | `Functional/CustomerResourceLockdownTest.php` |
| Identity use cases (`RegisterCustomer`, `UpdateCustomerProfile`) | `Unit/Identity/Application/*Test.php` |
| Locker opening (`POST /api/reservations/{id}/open`): ownership, payment, status, window, throttling, journal | `Functional/ReservationLockerOpeningTest.php` |
| Removed `GET /api/locker/{id}/open`, no `LockerAction` / `LockerEvent` endpoints | `Functional/LockerOpeningTest.php` |
| Device use case (`OpenLocker`) and WebSocket gateway | `Unit/Device/**/*Test.php` |
| Schema built by the migrations matches the mapping | `Functional/DatabaseSchemaTest.php` |
| Pricing / overtime / availability / locker state | `Unit/Service/*Test.php` |
| Reservation state transitions, locker access policy | `Unit/Booking/Domain/*Test.php` |
| Booking use cases (`CreateReservation`, `CancelReservation`, `CloseReservation`, `ExpireStaleReservations`, `OpenReservationLocker`) | `Unit/Booking/Application/*Test.php` |
| Payment use cases (`CreatePaymentIntent`, `HandlePaymentEvent`) and Stripe adapter | `Unit/Payment/**/*Test.php` |
| Admin API: companies, locker bays, lockers, access per role and company (#108, #61) | `Functional/Admin/AdminCatalogApiTest.php` |
| Admin API: reservations of a locker, locker actions and events, dashboard, pagination | `Functional/Admin/AdminOperationsApiTest.php` |
| Admin API: customers and back-office users | `Functional/Admin/AdminIdentityApiTest.php` |
| Admin OpenAPI documentation (`x-apiplatform-tag: admin`) | `Functional/Admin/AdminOpenApiTest.php` |
| Admin use cases (Catalog, back-office users, account activation) | `Unit/Catalog/Application/*Test.php`, `Unit/Identity/Application/AdminAccountUseCasesTest.php` |

## Test doubles

`tests/Double` holds in-memory fakes used by unit tests (`InMemoryReservationRepository`, `InMemoryLockerLookup`, `ImmediateTransactionManager`, `InMemoryPaymentGateway`, `Device/InMemoryLockerGateway`).
`InMemoryPaymentGateway` records every call and can be told to fail. A functional test replaces Stripe with it:

```php
static::getContainer()->set(PaymentGatewayInterface::class, new InMemoryPaymentGateway());
```

`Identity/InMemoryPaymentCustomerProfileSync` records the profiles copied to the Stripe customer; `CustomerProfileTest` installs it the same way for `PaymentCustomerProfileSyncInterface`.
