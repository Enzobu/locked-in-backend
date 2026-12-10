# Développement local

L'installation (`make setup`) et le fonctionnement « une stack par worktree »
sont dans le [README](../README.md#démarrage-rapide). Ce document décrit le
reste de l'environnement de développement. Les commandes `make` supposent que
`make` est installé ; sans lui, recopier la commande `docker compose` de la
cible dans le [`Makefile`](../Makefile).

## La stack de dev

`compose.yml`, une seule image (`./Dockerfile`, PHP 8.3 + Apache) pour tous les
processus PHP, le code monté depuis le checkout :

| Service | Rôle | Port sur l'hôte |
|---|---|---|
| `apache` | API HTTP | `APACHE_PORT` (15436) |
| `database` | MariaDB 11.8, bases `app` (dev) et `app_test` (tests), volume `database_data` | aucun |
| `redis` | File des commandes entre l'API et le serveur WebSocket (réseau interne) | aucun |
| `locker-ws` | Serveur WebSocket des cartes des casiers (`app:locker:ws-server`) | `LOCKER_WS_PORT` (15437) |
| `messenger-worker` | Envoi des emails et des push en file (transport `async`) | aucun |
| `scheduler` | Tâches planifiées des réservations, factures, reversements | aucun |
| `phpmyadmin` (profil `tools`) | Interface de la base | `PMA_PORT` (15435) |
| `mailpit` (profil `mail`) | Capture des emails | `MAILPIT_UI_PORT` (15438) |
| `stripe-cli` (profil `stripe`) | Transfert des webhooks Stripe de test | aucun |

Les ports n'écoutent que sur `127.0.0.1`. Les processus longs
(`messenger-worker`, `scheduler`, `locker-ws`) ne rechargent pas le code ni
`.env.local` : après une modification, `docker compose restart
messenger-worker scheduler locker-ws`. Le worker et le planificateur
redémarrent aussi seuls toutes les heures.

Commandes Symfony : `docker compose exec apache php bin/console …`, ou
`make exec` puis `sc …` (alias de `symfony console` dans le conteneur, avec
`dfl` qui fait l'équivalent de `make db-reset`).

## Configuration : `.env` et `.env.local`

`.env` est versionné et complet : il contient toutes les variables, avec des
valeurs de **développement** seulement et un commentaire pour chacune. Les
réglages personnels (clé Stripe de test, Mailpit…) vont dans `.env.local`,
ignoré par Git. `.env.test` complète `.env` pour les tests. En production,
les variables viennent du fichier d'environnement du serveur
(`docker/prod/prod.env.dist`, voir [deployment.md](deployment.md)).

Les principales familles :

| Variables | Rôle | Détail |
|---|---|---|
| `MARIADB_*`, `DATABASE_URL` | Base de dev (lues aussi par Compose) | [database.md](database.md) |
| `JWT_*` | Clés et passphrase des JWT | ci-dessous |
| `STRIPE_SECRET_KEY`, `STRIPE_WEBHOOK_SECRET` | Paiements | ci-dessous |
| `MAILER_DSN`, `MAILER_FROM`, `CUSTOMER_APP_URL`, `BACKOFFICE_APP_URL`, `SUPPORT_*` | Emails et leurs liens | [emails.md](emails.md) |
| `FCM_CREDENTIALS` | Notifications push (vide : désactivées) | [notifications.md](notifications.md) |
| `LOCKER_WS_*`, `LOCKER_DEVICE_OFFLINE_AFTER` | Serveur WebSocket des casiers | [locker-websocket.md](locker-websocket.md) |
| `INVOICE_SELLER_*` | Mentions du vendeur sur les factures | [invoicing.md](invoicing.md) |
| `CORS_ALLOW_ORIGIN`, `BACKOFFICE_CORS_ALLOW_ORIGIN`, `TRUSTED_PROXIES` | Sécurité HTTP | [security.md](security.md) |
| `LEGAL_DOCUMENTS_BASE_URL` | Pages des CGU, CGV et politique de confidentialité | [architecture.md](architecture.md#cgu-cgv-et-consentement-92) |
| `SENTRY_*` | Suivi d'erreurs (image de production seulement) | [operations.md](operations.md) |
| `FIXTURES_MODE` (`.env.dev`) | Volume des fixtures : `light` ou `full` | [test-accounts.md](test-accounts.md) |

### Clés JWT

`make jwt` (inclus dans `make setup`) génère la paire de clés de dev et de test
dans `config/jwt/`, protégée par `JWT_PASSPHRASE` de `.env`. La commande ne
touche pas à une paire existante. Pour la régénérer (passphrase changée, clés
perdues) : supprimer `config/jwt/*.pem`, puis `make jwt`. En production, les
clés sont générées sur le serveur ([deployment.md](deployment.md#préparer-le-serveur)).

## Base de données et fixtures

```bash
make db-migrate   # après un git pull qui apporte des migrations
make db-reset     # repartir de zéro : drop, migrations, fixtures
```

Le schéma vient des migrations uniquement ([database.md](database.md)). Les
fixtures (`src/DataFixtures/AppFixtures.php`) créent sociétés, baies, casiers,
cartes, clients et réservations ; `FIXTURES_MODE=full` dans `.env.dev.local` (`.env.dev` l'emporte sur
`.env.local`) donne un jeu beaucoup plus gros. Comptes : [test-accounts.md](test-accounts.md).

phpMyAdmin : `make pma`, puis http://localhost:15435 avec les identifiants
`MARIADB_USER` / `MARIADB_PASSWORD` de `.env`.

## Emails : Mailpit

Par défaut (`MAILER_DSN=null://null`) les emails sont jetés. Pour les lire :

```bash
docker compose --profile mail up -d
echo 'MAILER_DSN=smtp://mailpit:1025' >> .env.local
docker compose restart messenger-worker      # le worker relit .env.local
```

Interface : http://localhost:15438. Exemple :
`POST /api/password/forgot` avec `{"email":"customer1@openinnov.com"}` fait
arriver un email de réinitialisation quelques secondes plus tard. Détail :
[emails.md](emails.md).

## Stripe en local

Sans clé, l'API démarre et fonctionne, mais la création d'un paiement
(`POST /api/payments/intents`) échoue (503). Pour tester le parcours de
paiement avec un compte Stripe **de test** :

1. Dans `.env.local` : `STRIPE_SECRET_KEY=sk_test_…` (tableau de bord Stripe,
   mode test, *Developers > API keys*). Ne jamais utiliser une clé `sk_live_`
   en dev.
2. Démarrer le transfert des webhooks. Compose ne lit pas `.env.local` : la
   clé doit être exportée dans le terminal.

   ```bash
   export STRIPE_SECRET_KEY=sk_test_…
   docker compose --profile stripe up -d stripe-cli
   docker compose logs stripe-cli     # « Your webhook signing secret is whsec_… »
   ```

3. Reporter ce secret dans `.env.local` (`STRIPE_WEBHOOK_SECRET=whsec_…`), puis
   `docker compose restart messenger-worker scheduler`.
4. Payer depuis l'application mobile (clé publiable de test du même compte),
   avec une [carte de test](https://docs.stripe.com/testing) (`4242 4242 4242
   4242`). `stripe-cli` transfère les événements vers
   `http://apache/api/stripe/webhook` ; `docker compose logs -f stripe-cli`
   montre chaque livraison et sa réponse.

L'API épingle la version d'API Stripe `2026-11-18.endive`
([architecture.md](architecture.md#paiement-stripe-83-82)). Les tests
n'appellent jamais Stripe : ils remplacent la passerelle par un double en
mémoire. Le webhook de production se déclare dans le tableau de bord
([deployment.md](deployment.md#reste-à-faire-hors-dépôt)) ; les reversements
Stripe Connect sont décrits dans [invoicing.md](invoicing.md).

## Téléphone ou carte de casier sur le réseau local

Les ports n'écoutent que sur `127.0.0.1`. Pour joindre l'API et le serveur
WebSocket depuis le réseau local (application sur un téléphone, vraie carte) :

```bash
export DEV_BIND_ADDRESS=0.0.0.0
make up
```

L'application pointe alors sur `http://<ip-de-la-machine>:15436`, la carte sur
`ws://<ip-de-la-machine>:15437/`. phpMyAdmin et Mailpit restent locaux.

Sans carte, un faux appareil se connecte au serveur WebSocket et répond aux
commandes d'ouverture :

```bash
docker compose exec apache php tests/Double/Device/fake-locker-device.php ws://locker-ws:8080/ dev-device opened
```

Protocole et secrets des cartes : [locker-websocket.md](locker-websocket.md).

## Tests

```bash
make test                                                          # toute la suite
docker compose exec apache php vendor/bin/phpunit tests/Unit       # une partie
docker compose exec apache php vendor/bin/phpunit --filter testName
```

Les tests fonctionnels utilisent la base `app_test`, créée au premier
démarrage de MariaDB (`docker/database/init/`), et appliquent eux-mêmes les
migrations en attente. Organisation et doubles : [tests/README.md](../tests/README.md).
Avant de pousser : `make check` ([quality.md](quality.md)).

## Postman, Insomnia

Il n'y a pas de collection versionnée : importer la spécification OpenAPI
exportée de la stack de dev, toujours à jour (voir [api.md](api.md#documentation-openapi)).
