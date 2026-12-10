# Base de données : schéma et migrations

Le schéma est construit **uniquement par les migrations Doctrine** de
`migrations/`. Ne jamais utiliser `doctrine:schema:update --force` ni
`doctrine:schema:create`, dans aucun environnement : un changement absent des
migrations n'arrive pas en production.

- Moteur : MariaDB 11.8 (service `database` de `compose.yml`, `server_version`
  dans `config/packages/doctrine.yaml`).
- Dates : les colonnes `DATETIME` contiennent de l'UTC (#85). Le type
  `datetime_immutable` est remplacé par `UtcDateTimeImmutableType`, qui
  convertit en UTC à l'écriture et lit en UTC, et chaque session tourne en
  `time_zone = '+00:00'` (`UtcSessionMiddleware`). Voir [Dates et fuseaux horaires](architecture.md#dates-et-fuseaux-horaires-85).
- `Version20261210110833` est le schéma initial : toutes les tables mappées par
  l'ORM, plus `messenger_messages` (transport Doctrine de Symfony Messenger,
  configuré avec `auto_setup=0`, donc jamais créé à la volée). Les migrations
  suivantes s'appliquent par-dessus.

## Créer une base

Base de dev (`DATABASE_URL` de `.env`, construite avec les identifiants de la
stack Compose), avec les fixtures :

```bash
make db-reset    # drop, create, doctrine:migrations:migrate, fixtures
make db-migrate  # seulement les migrations en attente (après un pull)
```

Base de test (`app_test`, créée au premier démarrage de MariaDB par
`docker/database/init/`) :

```bash
make test-init   # drop, create, doctrine:migrations:migrate --env=test
make test
```

Les tests fonctionnels lancent aussi `doctrine:migrations:migrate` une fois
par exécution (`AbstractApiTestCase`) : une migration récupérée par un pull ne
demande aucune action, et `DatabaseSchemaTest` échoue si le schéma construit
par les migrations diffère du mapping.

## Ajouter une migration

1. Modifier les entités.
2. Générer la migration sur une base à jour des migrations (jamais sur une
   base modifiée par `schema:update`) :

   ```bash
   docker compose exec apache php bin/console doctrine:migrations:migrate -n
   docker compose exec apache php bin/console doctrine:migrations:diff --formatted
   ```

3. Relire le fichier généré : lui donner une description, vérifier le SQL (un
   renommage est généré comme suppression + ajout et perd les données), ajouter
   les mises à jour de données nécessaires. Écrire le `down()`, ou expliquer
   dedans pourquoi la migration n'est pas réversible.
4. L'appliquer, puis vérifier :

   ```bash
   make db-migrate
   make db-check    # base de test vide, migrations seules, schema:validate
   make test
   ```

`make db-check` (inclus dans `make check`) prouve que les migrations
reproduisent le schéma : `doctrine:schema:validate` doit être vert, et
`doctrine:migrations:diff` doit ensuite répondre `No changes detected in your
mapping information`.

## En production

Les migrations tournent à chaque déploiement, dans une étape dédiée (service
`migrate` de `compose.prod.yml`), avant que le nouveau code ne serve le
trafic : `make prod-up` s'arrête si elles échouent, et l'ancienne version
continue de tourner. Elles doivent donc rester compatibles avec le code
précédent pendant la bascule. Voir [deployment.md](deployment.md#déployer) ;
sauvegardes et restauration : [operations.md](operations.md#sauvegardes-de-la-base).
