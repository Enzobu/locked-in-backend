# Tests

Suite PHPUnit, lancée par `make test` (ou `make check`, avec les autres
vérifications, voir [docs/quality.md](../docs/quality.md)).

```bash
make test
docker compose exec apache php vendor/bin/phpunit tests/Unit
docker compose exec apache php vendor/bin/phpunit tests/Functional/ReservationGuardTest.php
docker compose exec apache php vendor/bin/phpunit --filter testCancellationFreesTheSlotAndCancelsThePendingPayment
```

## Organisation

- `Unit/` : règles du domaine et cas d'usage, sans base ni HTTP, rangés comme
  `src/` (`Unit/Booking/Application/…`).
- `Functional/` : requêtes HTTP traitées dans le processus par le client de
  test d'API Platform (`AbstractApiTestCase`), sur la base `app_test`. Chaque
  test crée ses données ; la base est vidée avant chaque test. `Functional/Admin/`
  couvre l'API admin, avec chaque règle d'accès (sans jeton, client, opérateur
  d'une autre société, opérateur de la société, administrateur).
- `Double/` : doubles en mémoire des ports et dépôts.

## Prérequis

La base `app_test` est créée au premier démarrage de MariaDB
(`docker/database/init/`). Les tests appliquent eux-mêmes les migrations en
attente ; `make test-init` reconstruit la base de test de zéro. Les clés JWT
sont celles du dev (`make jwt`, inclus dans `make setup`).

`Functional/LockerWebSocketServerTest` lance le vrai serveur WebSocket et
utilise Redis (base `1`) ; il est ignoré si Redis est injoignable.

## Systèmes externes

Aucun test n'appelle Stripe, Firebase ou un serveur SMTP :

- Stripe : `InMemoryPaymentGateway` enregistre chaque appel et peut échouer à
  la demande. Un test fonctionnel l'installe ainsi :

  ```php
  static::getContainer()->set(PaymentGatewayInterface::class, new InMemoryPaymentGateway());
  ```

- Casiers : en environnement de test, `LockerGatewayInterface` est un double
  en mémoire (`Double/Device/InMemoryLockerGateway`).
- Emails : le transport `async` est `in-memory://` ; `Double/SentEmailRecorder`
  garde les emails envoyés (`AbstractApiTestCase::sentEmails()`,
  `lastEmailTo()`, `tokenInEmail()`).
- Limiteurs de débit : `Double/RateLimiterClock` déplace leur horloge, pour
  tester une fenêtre sans attendre.
