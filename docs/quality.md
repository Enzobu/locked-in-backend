# Vérifications avant push (#81)

Il n'y a **pas de CI automatique** : chaque développeur lance les vérifications
en local avant de pousser. Le workflow GitHub `CI` (`.github/workflows/ci.yml`)
reste en déclenchement manuel (`workflow_dispatch`) et lance la même cible.

```bash
make up          # stack de dev démarrée (apache, database, redis)
make check
```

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
- **Baseline** (`phpstan-baseline.neon`) : les erreurs présentes (78 au moment du merge) à
  l'introduction de PHPStan, pour ne pas modifier le code applicatif dans le
  même changement. Elle ne doit que diminuer : le nouveau code ne doit pas y
  ajouter d'entrée. Après avoir corrigé des erreurs, `make phpstan-baseline` la
  régénère. Principales familles : nullabilité des propriétés d'entités
  (`doctrine.columnType`), appels Faker dans les fixtures, types de tableaux du
  client Stripe.

## `composer audit` et l'exception API Platform (#68)

API Platform 4.2 fait l'objet de 7 avis de sécurité corrigés uniquement en
4.4.x. La montée de version est l'objet de #68. En attendant, ces avis sont
listés dans `composer.json` (`config.audit.ignore`), chacun avec sa raison :
`composer audit` les affiche comme ignorés sans échouer, et tout **nouvel** avis
fait échouer `make check`.

Deux d'entre eux ne s'appliquent pas à ce projet (mode worker : l'API tourne
sous Apache ; GraphQL : non activé). Les autres concernent la sérialisation et
restent à corriger par #68. **Quand #68 est traité, supprimer
`config.audit.ignore` de `composer.json`.**
