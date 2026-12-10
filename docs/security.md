# Sécurité de la configuration (#86, #87)

Ce document décrit la configuration de sécurité de l'API en production et les
règles de la stack de développement. Le déploiement est décrit dans
[deployment.md](deployment.md), l'exploitation dans [operations.md](operations.md).

## En production

### HTTPS

Caddy est le seul service exposé (ports 80 et 443). Il obtient et renouvelle
le certificat (Let's Encrypt) et **redirige tout le trafic HTTP vers HTTPS**
(308). L'API (`app:8080`) et le serveur WebSocket ne sont joignables que par
les réseaux Docker internes. HSTS (`max-age=31536000; includeSubDomains`, sans
`preload`) est envoyé par Caddy et par l'API.

Symfony ne force pas lui-même le HTTPS (`requires_channel`) : aucune requête
ne peut l'atteindre autrement que par Caddy en HTTPS, et la redirection
Symfony donnerait une boucle si l'en-tête `X-Forwarded-Proto` venait à manquer.

### Proxies de confiance (`TRUSTED_PROXIES`)

Valeur en production : `PRIVATE_SUBNETS` (défaut de `compose.prod.yml`).
L'API lit l'IP du client, le schéma (`https`) et l'hôte dans les en-têtes
`X-Forwarded-For`, `-Proto`, `-Host` et `-Port` envoyés par les adresses de
cette liste.

- Seul Caddy envoie des requêtes à l'API, depuis le réseau Docker `edge`
  (adresses privées). Les autres conteneurs (worker, cron...) sont aussi sur
  des réseaux privés, mais ils ne servent que du code de l'application.
- Caddy **remplace** les en-têtes `X-Forwarded-*` reçus d'Internet par les
  siens (comportement par défaut de Caddy, `trusted_proxies` non configuré dans
  le Caddyfile) : un client ne peut pas usurper son IP ou le schéma.
- Une adresse fixe (sous-réseau imposé pour `edge`) a été écartée : elle peut
  entrer en conflit avec les réseaux de la machine, pour un gain faible.
- `mod_remoteip` n'est plus utilisé (ni en dev ni en prod) : c'est Symfony qui
  interprète les en-têtes, d'après `TRUSTED_PROXIES`.

En dev, `.env` met `127.0.0.1` (aucun proxy). Les tests utilisent
`127.0.0.1,REMOTE_ADDR`.

`trusted_hosts` n'est pas configuré : Caddy ne sert que `API_DOMAIN`, donc
l'en-tête `Host` (ou `X-Forwarded-Host`) qui arrive à l'API vaut toujours ce
domaine. Les URL absolues des emails viennent de `DEFAULT_URI`,
`CUSTOMER_APP_URL` et `BACKOFFICE_APP_URL`, jamais de la requête.

### CORS

`config/packages/nelmio_cors.yaml`. Les en-têtes CORS ne sont envoyés que sous
`/api` (rien sur `/health` ni ailleurs), et seulement aux origines autorisées
(expressions régulières ancrées) :

| Chemin | Origines autorisées | Défaut en prod |
|---|---|---|
| `/api/admin/*` | `BACKOFFICE_CORS_ALLOW_ORIGIN` | obligatoire (front du back-office) |
| reste de `/api` | `CORS_ALLOW_ORIGIN` | `(?!)` : aucune origine |

L'application mobile n'a pas besoin de CORS : c'est un client HTTP natif, pas un
navigateur. Aucun front web n'appelle l'API client aujourd'hui, d'où une liste
vide par défaut. Pas de `allow_credentials` (l'API n'utilise pas de cookie :
le jeton JWT passe dans l'en-tête `Authorization`). En-têtes autorisés :
`Content-Type`, `Authorization`, `Accept`, `Accept-Language`. En dev et en test,
les deux variables autorisent `localhost` et `127.0.0.1` sur tout port.

### Documentation de l'API

En production, Swagger UI, ReDoc, la spécification OpenAPI (`/api/docs*`) et
le point d'entrée Hydra (`/api`) répondent **404** (`when@prod` dans
`config/packages/api_platform.yaml`, vérifié par `ProductionConfigurationTest`).
Les contextes JSON-LD restent servis : ils font partie des réponses.
La documentation est disponible sur une stack de dev (`/api/docs`) ou par
`php bin/console api:openapi:export`. Le staging tourne avec `APP_ENV=prod` et
ne la sert donc pas non plus.

### En-têtes de sécurité

Ajoutés à toutes les réponses de l'API, erreurs comprises
(`App\Shared\Infrastructure\Http\SecurityHeadersSubscriber`, testé par
`SecurityHardeningTest`), et par Caddy pour les réponses qu'il construit
lui-même :

| En-tête | Valeur |
|---|---|
| `Content-Security-Policy` | `default-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'` (réponses non HTML) |
| `X-Content-Type-Options` | `nosniff` |
| `X-Frame-Options` | `DENY` |
| `Referrer-Policy` | `no-referrer` |
| `Strict-Transport-Security` | `max-age=31536000; includeSubDomains` (HTTPS seulement) |

L'API ne renvoie que du JSON : la politique la plus stricte s'applique. Les
pages HTML (Swagger UI et profiler, en dev et en test seulement) n'ont pas de
CSP, qui bloquerait leurs scripts. Le bundle `nelmio/security-bundle` a été
écarté : pour ces cinq en-têtes, un abonné de 60 lignes testé suffit, sans
nouvelle dépendance. Caddy retire `Server` et `X-Powered-By`, et PHP ne
s'annonce pas (`expose_php = Off`).

### Cookies et sessions

L'API est sans état : `framework.session: false`, tous les pare-feux sont
`stateless`, et aucune réponse ne pose de cookie. Il n'y a donc pas de réglage
`cookie_secure` ou `cookie_samesite` à faire. La déconnexion (`POST
/api/logout`, `POST /api/admin/logout`) révoque le jeton de rafraîchissement ;
la question du CSRF ne se pose pas sans cookie. Si un cookie est ajouté un
jour, il devra être `Secure`, `HttpOnly` et `SameSite=Lax` au minimum.

### Secrets et `.env`

`.env` est complet et ne contient que des **valeurs de développement**,
commentées : un clone neuf démarre avec `make setup`, sans `.env.local`. En
production, chaque secret vient de l'environnement du conteneur
(`compose.prod.yml`, modèle `docker/prod/prod.env.dist`) et l'emporte sur les
valeurs compilées de `.env`. `compose.prod.yml` refuse de démarrer si un secret
obligatoire manque (`${VAR:?}`).

Les fixtures (comptes de test au mot de passe `password`, voir
[test-accounts.md](test-accounts.md)) ne peuvent pas être chargées en
production : le bundle de fixtures est une dépendance de dev, absente de
l'image (`doctrine:fixtures:load` n'existe pas en prod).

## Stack de développement (#87)

- **Ports liés à `127.0.0.1`** : l'API, le serveur WebSocket, phpMyAdmin et
  Mailpit ne sont joignables que depuis la machine. Pour tester avec un
  téléphone ou une carte de casier sur le réseau local :
  `export DEV_BIND_ADDRESS=0.0.0.0` avant `docker compose up -d` (API et
  WebSocket seulement ; phpMyAdmin et Mailpit restent locaux). La base et
  Redis n'ont aucun port publié.
- **phpMyAdmin** est optionnel (profil `tools`, `make pma`) et demande une
  connexion (identifiants de `.env`) : plus de connexion automatique.
- **Mots de passe** : `compose.yml` ne contient plus de valeur par défaut. Les
  identifiants de dev sont définis une fois, dans `.env` (lu par Compose et par
  Symfony), et ne servent qu'en local. Les valeurs n'ont pas changé, pour ne
  pas casser les volumes de base existants.
- **stripe-cli** est optionnel (profil `stripe`) : il redémarrait en boucle sans
  clé de test.
- **Postman** : les environnements versionnés ne contiennent plus ni mot de
  passe ni URL de serveur réel. Renseigner la valeur *courante* (non
  partagée) de `customerPassword` dans Postman.
- **Makefile** : les cibles qui pouvaient détruire des données hors du projet
  ont été supprimées (`prune` : `docker system prune --volumes` sur toute la
  machine ; `rm-symfony` : suppression du code ; `init`/`init-symfony`, restes du
  modèle de départ). `make down-volumes CONFIRM=yes` supprime la base de **ce**
  projet Compose seulement, après confirmation explicite.
