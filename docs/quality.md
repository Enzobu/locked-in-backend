# Vérifications avant push (#81)

Il n'y a **pas de CI automatique** : chaque développeur lance les vérifications
en local avant de pousser. Le workflow GitHub `CI` (`.github/workflows/ci.yml`)
ne se déclenche qu'à la main (onglet Actions, `workflow_dispatch`) et lance la
même cible sur un runner GitHub.

```bash
make up          # stack de dev démarrée (apache, database, redis)
make check
```

`make check` demande que **`make` soit installé** (`sudo apt install make`
sous Debian/Ubuntu). Sans lui, lancer à la main, dans l'ordre, les commandes
`docker compose exec -T apache …` des cibles du tableau ci-dessous (elles sont
dans le [`Makefile`](../Makefile)). Avec une stack par worktree, exporter
d'abord `COMPOSE_PROJECT_NAME` et les ports (voir le
[README](../README.md#une-stack-par-worktree)) : les vérifications tournent
alors dans la stack de ce worktree.

`make check` s'exécute dans le conteneur `apache` et s'arrête au premier échec :

| Étape | Cible seule | Ce qui est vérifié |
|---|---|---|
| Outils | `make tools` | Installe PHPStan et PHP CS Fixer (`tools/*/`) |
| Style | `make cs` (`make cs-fix` corrige) | PHP CS Fixer en dry-run, règles de `.php-cs-fixer.php` |
| Architecture | `make deptrac` | Dépendances entre modules et couches (`deptrac.yaml`) |
| Conteneur | `make lint-container` | Câblage des services (environnement de test) |
| Analyse statique | `make phpstan` | PHPStan niveau 6 sur `src/`, avec la baseline |
| Schéma | `make db-check` | Base de test reconstruite par les migrations, puis `doctrine:schema:validate` |
| Tests | `make phpunit` | Toute la suite PHPUnit |
| Dépendances | `make audit` | `composer audit --locked` |

## Outils hors des dépendances de l'application

PHPStan et PHP CS Fixer sont installés chacun dans leur propre projet Composer
(`tools/phpstan/`, `tools/php-cs-fixer/`, avec leur `composer.lock`), pas dans le
`composer.json` racine : leurs dépendances (composants Symfony notamment)
n'entrent pas en conflit avec celles de l'application, et une mise à jour de
ces outils ne touche pas au `composer.lock` racine. Les versions sont figées
par ces lock files (PHP CS Fixer 3.94.x, la version du binaire qui était
versionné à la racine et qui a été supprimé).

## PHPStan

- **Niveau 6** : types de retour et de paramètres, types des itérables
  (`array<string, mixed>`...). Le code est déjà largement typé ; le niveau 8
  (nullabilité stricte) ajouterait surtout des alertes sur les entités Doctrine,
  à traiter plus tard.
- Extensions `phpstan-symfony` (lit le conteneur compilé par `lint:container`)
  et `phpstan-doctrine`.
- **Baseline** (`phpstan-baseline.neon`) : les erreurs présentes à
  l'introduction de PHPStan, pour ne pas modifier le code applicatif dans le
  même changement. Elle ne doit que diminuer : le nouveau code ne doit pas y
  ajouter d'entrée. Après avoir corrigé des erreurs, `make phpstan-baseline` la
  régénère. Principales familles : nullabilité des propriétés d'entités
  (`doctrine.columnType`), appels Faker dans les fixtures (les entrées du
  client Stripe maison ont disparu avec lui, #83).
- **Mémoire** : `phpunit.dist.xml` relève `memory_limit` à 512M : la suite
  dépasse les 128M par défaut du CLI depuis l'ajout du SDK Stripe (#83).

## `composer audit` et version de PHP (#68)

`composer audit --locked` doit passer **sans aucune exception** : `composer.json`
n'a pas de section `config.audit.ignore`. Un avis de sécurité se corrige en
montant la dépendance concernée, pas en l'ignorant. Les 7 avis d'API Platform
4.2 ont été corrigés par le passage en 4.4 (#68) ; le test
`CustomerProfileTest::testDottedKeysAreNotFollowedAsPropertyPaths` couvre le plus
pertinent (clés pointées dans un DTO d'entrée).

Les paquets **abandonnés** sont listés sans faire échouer l'audit
(`config.audit.abandoned: report`) : depuis Composer 2.11, ils le font échouer par
défaut, or `doctrine/common` est abandonné mais requis par
`api-platform/doctrine-common` lui-même, sans remplaçant. Les avis de sécurité,
eux, font toujours échouer `make audit`.

Une seule version de PHP partout : **8.3.37**, l'image de dev (`Dockerfile`),
l'image de prod (`docker/prod/Dockerfile`), et `config.platform.php` de
`composer.json`, qui fait résoudre les dépendances pour cette version même si
`composer update` est lancé avec un autre PHP. Le workflow manuel lance
`make check` dans l'image de dev. Pour changer de version, modifier ces trois
endroits ensemble.
