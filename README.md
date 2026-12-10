# Locked In — backend

API des casiers connectés Locked In : application mobile des clients, back
office des sociétés et cartes électroniques des casiers.

Symfony 7.4, API Platform 4.4, PHP 8.3, MariaDB 11.8, Redis, Apache, le tout
lancé par Docker Compose. Le code est un monolithe modulaire (`Identity`,
`Catalog`, `Booking`, `Payment`, `Device`, `Notification`, `Audit`, `Shared`).
Le backend ne sert que des API : pas de page web, `/` répond 404.

## Démarrage rapide

Prérequis : [Docker](https://docs.docker.com/engine/install/) avec le plugin
Compose, `git` et **`make`**. `make` n'est pas toujours installé
(`sudo apt install make` sous Debian/Ubuntu). Sans lui, chaque cible du
[`Makefile`](Makefile) est une simple commande `docker compose` à recopier.

```bash
git clone https://github.com/Enzobu/locked-in-backend.git
cd locked-in-backend
make setup
```

`make setup` construit les images, démarre la stack, lance `composer install`,
génère les clés JWT de dev (`config/jwt/`, ignorées par Git), puis crée la base
par les migrations et charge les fixtures. Comptez quelques minutes la première
fois. Aucun `.env.local` n'est nécessaire : `.env` contient toutes les valeurs
de développement. Pendant le premier `composer install`, `messenger-worker` et
`scheduler` redémarrent en boucle (`vendor/` est vide) : c'est normal, ils
repartent seuls ensuite.

Vérifier :

```bash
curl http://localhost:15436/health                 # {"status":"ok"}
curl -H 'Content-Type: application/json' \
     -d '{"email":"customer1@openinnov.com","password":"password"}' \
     http://localhost:15436/api/login              # {"token":"…","refreshToken":"…"}
```

| Quoi | Adresse |
|---|---|
| API | http://localhost:15436/api |
| Documentation de l'API (Swagger UI) | http://localhost:15436/api/docs |
| Santé | http://localhost:15436/health |
| Serveur WebSocket des casiers | ws://localhost:15437 (santé : http://localhost:15437/health) |

Comptes de test (mot de passe `password`) : `customer1@openinnov.com` (client),
`superadmin@openinnov.com` (back office), voir
[docs/test-accounts.md](docs/test-accounts.md).

Le développement au quotidien (emails avec Mailpit, Stripe en local,
phpMyAdmin, téléphone ou carte sur le réseau local, tests) est décrit dans
[docs/development.md](docs/development.md).

## Commandes courantes

| Commande | Effet |
|---|---|
| `make up` / `make down` | Démarre / arrête la stack (la base est conservée) |
| `make logs` | Journaux de tous les services |
| `make exec` | Shell dans le conteneur `apache` |
| `make db-migrate` | Applique les nouvelles migrations (après un `git pull`) |
| `make db-reset` | Recrée la base de dev : migrations, puis fixtures |
| `make test` | Suite PHPUnit |
| `make check` | Toutes les vérifications avant push (voir plus bas) |
| `make pma` | phpMyAdmin |
| `make down-volumes CONFIRM=yes` | Arrête la stack et **supprime sa base** |

## Une stack par worktree

Chaque checkout (clone ou `git worktree`) peut faire tourner sa propre stack,
avec ses conteneurs et son volume de base, à côté des autres. Il suffit de lui
donner un nom de projet Compose et des ports libres, dans chaque terminal :

```bash
export COMPOSE_PROJECT_NAME=locked-in-96 \
       APACHE_PORT=27636 LOCKER_WS_PORT=27637 PMA_PORT=27635 MAILPIT_UI_PORT=27638
make setup        # puis make up, make test, make check… comme d'habitude
```

- `COMPOSE_PROJECT_NAME` préfixe les conteneurs, les réseaux et le volume de la
  base (`locked-in-96_database_data`). Sans cette variable, le projet est
  `locked-in`, avec les ports 15436 (API), 15437 (WebSocket), 15435
  (phpMyAdmin) et 15438 (Mailpit).
- Toutes les cibles de dev du `Makefile` (y compris `make down-volumes`)
  n'agissent que sur le projet de la variable : arrêter ou vider une stack ne
  touche pas aux autres.
- Le code est monté depuis le checkout : chaque stack exécute le code de son
  worktree, avec son propre `vendor/` et ses propres clés JWT.
- Pour libérer la machine : `docker compose down -v` (avec la même variable
  exportée) supprime les conteneurs et la base de ce worktree.

## Vérifications avant push : `make check`

Il n'y a **pas de CI automatique**. Avant chaque push :

```bash
make up
make check
```

`make check` lance dans le conteneur `apache`, et s'arrête au premier échec :
PHP CS Fixer, deptrac (frontières entre modules), `lint:container`, PHPStan,
reconstruction de la base de test par les migrations et `schema:validate`,
PHPUnit, `composer audit`. Il demande `make` ; sans lui, lancer une à une les
commandes `docker compose exec -T apache …` des cibles `tools`, `cs`,
`deptrac`, `lint-container`, `phpstan`, `db-check`, `phpunit` et `audit` du
`Makefile`. Détail : [docs/quality.md](docs/quality.md).

## Les API

| Préfixe | Pour qui | Connexion |
|---|---|---|
| `/api/*` | Application mobile (clients) | `POST /api/login` |
| `/api/admin/*` | Back office (administrateurs, opérateurs des sociétés) | `POST /api/admin/login` |
| `wss://<domaine>/locker-ws` | Cartes des casiers | Secret de la carte, voir [docs/locker-websocket.md](docs/locker-websocket.md) |
| `/api/stripe/webhook` | Stripe | Signature du webhook |
| `/health` | Supervision | Aucune |

Les deux connexions renvoient un JWT (15 minutes, en-tête
`Authorization: Bearer …`) et un refresh token. La liste complète, avec les
corps et les réponses, est dans la **documentation OpenAPI** :
`/api/docs` sur une stack de dev (désactivée en production). Vue d'ensemble par
domaine et export de la spécification : [docs/api.md](docs/api.md).

## Documentation

| Document | Contenu |
|---|---|
| [docs/development.md](docs/development.md) | Environnement local : variables, Stripe, emails, fixtures, réseau local, tests |
| [docs/api.md](docs/api.md) | Vue d'ensemble des endpoints, authentification, documentation OpenAPI |
| [docs/architecture.md](docs/architecture.md) | Modules, couches, règles, cycle de vie des réservations, paiement, API admin |
| [docs/database.md](docs/database.md) | Schéma, migrations |
| [docs/quality.md](docs/quality.md) | `make check` : style, deptrac, PHPStan, tests, audit |
| [docs/locker-websocket.md](docs/locker-websocket.md) | Casiers connectés : serveur WebSocket, protocole des cartes, signature |
| [docs/emails.md](docs/emails.md) | Emails transactionnels, Mailpit, fournisseur et DNS |
| [docs/notifications.md](docs/notifications.md) | Notifications push (Firebase Cloud Messaging) |
| [docs/invoicing.md](docs/invoicing.md) | Factures, avoirs, TVA, reversements Stripe Connect |
| [docs/security.md](docs/security.md) | HTTPS, CORS, en-têtes, secrets, règles de la stack de dev |
| [docs/deployment.md](docs/deployment.md) | Guide de déploiement : image et stack de production, staging, retour arrière |
| [docs/operations.md](docs/operations.md) | Guide d'exploitation : journaux, Sentry, sauvegardes, supervision, astreinte |
| [docs/test-accounts.md](docs/test-accounts.md) | Comptes des fixtures |
| [tests/README.md](tests/README.md) | Organisation des tests et doubles |

Conventions : code, commentaires et messages de commit en anglais ;
documentation, tickets et descriptions de PR en français.
