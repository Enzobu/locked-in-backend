# Comptes de test

Créés par les fixtures (`src/DataFixtures/AppFixtures.php`, `make db-reset`).
Mot de passe de tous les comptes : `password`. Ils restent identiques après un
rechargement des fixtures.

**Dev et test uniquement.** Les fixtures ne peuvent pas être chargées en
production : le bundle de fixtures est une dépendance de dev, absente de
l'image de production (`doctrine:fixtures:load` n'y existe pas). Ne jamais
créer ces comptes ni ce mot de passe sur un serveur partagé.

## Back office (API admin)

Connexion : `POST /api/admin/login` (JSON `email` / `password`), puis le JWT
renvoyé sur `/api/admin/*`.

| Compte | Rôle | Mode `light` |
|---|---|---|
| `superadmin@openinnov.com` | Administrateur (toutes les sociétés) | oui |
| `admin@societe01.com` à `admin@societe20.com` | Opérateur de sa société | `01` et `02` seulement |

## Clients (API mobile)

Connexion : `POST /api/login`.

| Compte | Mode `light` |
|---|---|
| `customer1@openinnov.com` à `customer10@openinnov.com` | `customer1` et `customer2` seulement |

Les clients des fixtures ont une adresse confirmée et ont accepté les
documents légaux en vigueur. Un compte créé par `POST /api/register` ne peut
pas se connecter avant d'avoir confirmé son adresse : ouvrir le lien de
l'email (Mailpit en dev, voir [development.md](development.md#emails--mailpit))
ou appeler `POST /api/register/verify` avec son jeton.

## Volume des fixtures

`FIXTURES_MODE` (`.env.dev` : `light` ; surcharge dans `.env.dev.local`) :

| | `light` | `full` |
|---|---|---|
| Sociétés | 2 | 20 |
| Opérateurs (+ 1 administrateur) | 2 | 20 |
| Clients | 2 | 10 |
| Baies par société | 2 | 3 à 6 |
| Casiers par baie | 3 ou 4 | 10 à 30 |
| Réservations par casier | 0 à 4 | 1 à 20 |

Le jeu `full` est volumineux : le charger sans le mode debug, qui garde toutes
les requêtes en mémoire :

```bash
docker compose exec apache php bin/console doctrine:fixtures:load --no-debug -n
```
