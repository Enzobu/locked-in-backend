# Serveur WebSocket des casiers

Les cartes des casiers (firmware [`Enzobu/locked-in-iot`](https://github.com/Enzobu/locked-in-iot)) ouvrent une connexion WebSocket vers le backend et la gardent ouverte. Le backend leur envoie les commandes d'ouverture par cette connexion. Mis en place par #69.

## Vue d'ensemble

```
API (Apache, requête HTTP)                     Redis                       app:locker:ws-server             carte
OpenLocker -> WebSocketLockerGateway
  PendingCommandRegistry::dispatchAndWait
    RPUSH locker_ws:outbox  <enveloppe>  ───►  locker_ws:outbox  ───►  BLPOP (non bloquant pour la boucle)
                                                                       LockerHub::dispatch ──────────────►  {"type":"command",...}
                                                                                                             ouvre la porte
                                                                       LockerHub::onMessage ◄─────────────  {"type":"command_result",...}
    BLPOP locker_ws:response:<id> (5 s)  ◄───  locker_ws:response:<id> ◄── RPUSH + EXPIRE 15 s
```

- **Deux processus.** Apache ne peut pas garder des connexions WebSocket ouvertes ; le serveur WebSocket est un processus PHP séparé et permanent (boucle d'événements ReactPHP). Redis fait le lien entre les deux.
- **Une seule file d'entrée** (`locker_ws:outbox`), consommée par le serveur. L'API attend la réponse avec un `BLPOP` sur une liste propre à la commande : plus d'attente active (`usleep`) qui occupait un worker Apache.
- **Enveloppe.** L'API pousse `{correlationId, deviceId, expiresAt, lockerId, message}` (`CommandEnvelope`). Seul `message` + `correlationId` part vers la carte ; le reste sert au routage et au journal.
- **Horodatages** (#85). Tous les horodatages du protocole (`serverTime`, `expiresAt`) sont des timestamps Unix en secondes, sans fuseau. Les événements des cartes sont horodatés par le serveur à la réception, en UTC comme toutes les dates du backend.
- **Expiration.** `expiresAt` correspond à la fin de l'attente de l'API (5 s). Le serveur jette une commande expirée au lieu de la livrer : un casier ne s'ouvre jamais après que le client a reçu un 504 (voir aussi #71).
- **Appareil absent.** Si la carte visée n'est pas connectée, le serveur répond tout de suite `{"type":"error","error":"device_offline"}` : l'API renvoie l'échec sans attendre les 5 s.
- **File de contrôle** (`locker_ws:control`, #71). L'API y demande la déconnexion d'une carte dont le secret vient d'être changé ou révoqué ; le serveur la lit avant la file des commandes (même `BLPOP`).

## Protocole

Messages JSON en trames texte. Le contrat avec le firmware est défini ici (#70) ; le firmware s'aligne dans Enzobu/locked-in-iot#4.

### Cartes, portes et casiers (#70)

- Une **carte** (`LockerDevice`) est installée dans une baie et pilote plusieurs portes. Son `identifier` est le `deviceId` qu'elle envoie à l'`identify`. Une baie peut avoir plusieurs cartes.
- Un **casier** est câblé sur une porte d'une carte de sa baie : `Locker.device` + `Locker.channel` (index de porte sur la carte, à partir de 1). Un canal ne sert qu'à un casier par carte (index unique `uniq_locker_device_channel`).
- La commande porte le **`channel`**, jamais l'id du casier en base. Le firmware vérifie que le canal existe sur la carte (nombre de portes configurable côté firmware) et répond `invalid_channel` sinon.
- **Pas d'appareil par défaut** : un casier sans porte câblée n'est pas ouvert (issue `FAILED`, code `locker_not_wired`, aucune commande envoyée). `LOCKER_WS_DEFAULT_DEVICE_ID` est supprimée.
- **Saisie** dans l'API admin (réservée à `ROLE_ADMIN`, lecture pour les opérateurs de la société) : `POST /api/admin/locker-devices` (`identifier`, `lockerBayId`), `GET /api/admin/locker-devices[/{id}]`, `PUT /api/admin/lockers/{id}/door` (`deviceId`, `channel` ; les deux à `null` décâblent le casier). `GET /api/admin/lockers/{id}` expose `door`. Erreurs : 409 canal déjà pris ou identifiant déjà utilisé, 422 carte d'une autre baie ou inconnue.
- **`hardwareId` est supprimé** : la porte (carte + canal) identifie désormais le matériel. Il n'était utilisé par aucun échange et doublait cette information.

### Messages

| Sens | Message | Rôle |
|---|---|---|
| carte → serveur | `{"type":"identify","deviceId":"…","secret":"…","firmware":"…"}` | Premier message, obligatoire sous 10 s, sinon la connexion est fermée (1008). `firmware` est libre et facultatif. Secret faux, carte inconnue ou révoquée : `{"type":"error","error":"identify_rejected"}` puis fermeture 1008, sans dire ce qui était faux. |
| serveur → carte | `{"type":"welcome","deviceId":"…","protocol":1,"serverTime":<unix s>}` | Identification acceptée. `serverTime` permet à une carte sans NTP de caler son horloge pour vérifier `expiresAt`. |
| serveur → carte | `{"type":"command","correlationId":"…","action":"open","channel":<porte>,"expiresAt":<unix s>,"signature":"<hex>"}` | Commande d'ouverture de la porte `channel`, signée (voir plus bas). |
| carte → serveur | `{"type":"command_result","channel":<porte>,"status":"opened"\|"already_open"\|"failed","error":"<code>","correlationId":"…"}` | Réponse, transmise telle quelle à l'API. `error` (facultatif) précise un `failed` (`jammed`…). |
| carte → serveur | `{"type":"error","error":"<code>","correlationId":"…"}` | Refus d'une commande par la carte, transmis à l'API (issue `FAILED`). Codes attendus : `invalid_message`, `invalid_channel`, `invalid_signature`, `command_expired`, `command_replayed`. |
| carte → serveur | `{"type":"door_opened","channel":<porte>}` / `{"type":"door_closed","channel":<porte>}` | Changement d'état du capteur de porte (#72), commandé ou non. Un doublon (même état) est ignoré. |
| carte → serveur | `{"type":"heartbeat","doors":[{"channel":1,"state":"open"\|"closed"},…]}` | État de toutes les portes (#72), juste après `welcome` puis toutes les 30 s. Rattrape un événement perdu pendant une coupure. |
| serveur → carte | `{"type":"ping"}` toutes les 30 s | La carte répond `{"type":"pong"}`. Sans aucun message pendant 90 s, la connexion est fermée (1001). |
| serveur → carte | `{"type":"error","error":"not_identified"\|"invalid_message"\|"already_identified"}` | Erreur de protocole. |
| serveur → carte | `{"type":"error","error":"secret_rotated"\|"credentials_revoked"}` puis fermeture 4001 | Le secret de la carte a changé (#71) : elle doit se ré-identifier avec le nouveau. |

Codes de fermeture : 1001 arrêt du serveur ou carte muette, 1008 identification absente ou refusée, 4000 remplacée par une nouvelle connexion de la même carte, 4001 secret changé ou révoqué.

### Authentification et signature (#71)

- **Secret par carte.** 32 octets aléatoires en base64url sans remplissage (43 caractères), générés par le backend à l'enregistrement de la carte (`POST /api/admin/locker-devices`) ou à sa rotation, et **affichés une seule fois** dans la réponse (`secret`), à flasher dans la carte. Le backend n'en garde que le SHA-256 (hex), comparé à temps constant à l'`identify`. Un SHA-256 suffit : un secret aléatoire de 256 bits ne se devine pas, un hachage lent (bcrypt) n'apporterait rien et ralentirait le serveur.
- **Clé de signature.** `HMAC-SHA256(clé = secret, message = "locked-in/command-signing/v1")`, calculée par la carte à partir de son secret et stockée par le backend (hex) : la connaître ne permet pas de s'identifier comme la carte.
- **Signature d'une commande.** `signature = hex(HMAC-SHA256(clé = octets de la clé de signature, message = chaîne signée))`, où la chaîne signée est, champs séparés par `\n` :

  ```
  v1\n<deviceId>\n<correlationId>\n<action>\n<channel>\n<expiresAt>
  ```

  Le `deviceId` signé empêche de rejouer une commande vers une autre carte. La commande est signée par l'API (`WebSocketLockerGateway`, `CommandSigner`) avant d'entrer dans Redis : ni Redis ni le serveur WebSocket ne peuvent fabriquer une commande valide.
- **Ce que la carte doit vérifier**, dans cet ordre, en répondant `{"type":"error","error":<code>,"correlationId":…}` au premier échec : la signature (`invalid_signature`), `expiresAt` ≥ son heure (`command_expired`), un `correlationId` jamais vu (`command_replayed` ; garder au moins les identifiants des 60 dernières secondes, une commande expirée étant refusée de toute façon), puis le canal (`invalid_channel`).
- **Expiration.** `expiresAt` (secondes Unix, arrondi au supérieur) est la fin de l'attente de l'API (5 s). Le serveur ne livre pas une commande expirée ; la carte la refuse aussi, ce qui couvre une livraison tardive.
- **Vecteur de test** (vérifié par `DeviceCredentialsTest`, et par une implémentation indépendante) :

  | Donnée | Valeur |
  |---|---|
  | secret | `dev-device-fixture-secret` |
  | SHA-256 du secret (stocké) | `ba12c61906ba85a85a4e1cd127fd344a06545f21ab1c0dddc98a81d9c54b45a9` |
  | clé de signature | `549c1964e857a071a1ada117d623f83742dd175530c7003e60ff25532f2bdf37` |
  | commande | `deviceId` `dev-device`, `correlationId` `01939b7e-4a5c-7d2e-9f10-123456789abc`, `action` `open`, `channel` `2`, `expiresAt` `1796904005` |
  | signature | `48a143e9bc5c1ee07bec6dc31145a538798304917a64d49fcea8f4e65f80eb80` |

- **Rotation et révocation** (réservées à `ROLE_ADMIN`) : `POST /api/admin/locker-devices/{id}/rotate-secret` émet un nouveau secret (l'ancien cesse de marcher, la carte est déconnectée, renvoie le secret une seule fois ; réactive aussi une carte révoquée), `POST /api/admin/locker-devices/{id}/revoke` supprime le secret (carte perdue ou volée : déconnectée, ne peut plus se connecter, ses casiers ne s'ouvrent plus, code `device_without_credentials`). La ressource expose `hasCredentials`, `credentialsIssuedAt` et `revokedAt`, jamais le secret ni son hachage. Procédure côté carte : flasher le nouveau secret (Enzobu/locked-in-iot#5).
- **TLS.** Les cartes se connectent en `wss://` au reverse proxy, qui termine TLS et transmet l'upgrade au serveur en clair sur le réseau privé, avec `X-Forwarded-Proto: https`. Avec `LOCKER_WS_REQUIRE_TLS=1` (production), le serveur refuse (403) un upgrade sans cet en-tête : un proxy mal configuré qui laisserait passer `ws://` est détecté au lieu de dégrader silencieusement les cartes. Le port du serveur ne doit pas être joignable sans passer par le proxy (sinon l'en-tête peut être forgé). Exemple Caddy :

  ```
  locker-ws.example.com {
      respond /health 404 # /health reste privé
      reverse_proxy locker-ws:8080
  }
  ```

  Caddy transmet l'upgrade et positionne `X-Forwarded-Proto` d'office. Avec nginx : `proxy_http_version 1.1`, `proxy_set_header Upgrade $http_upgrade`, `proxy_set_header Connection "upgrade"`, `proxy_set_header X-Forwarded-Proto $scheme`, `proxy_read_timeout` au-delà de 90 s. La carte vérifie le certificat (CA épinglée ou empreinte, Enzobu/locked-in-iot#5).

Traduction de la réponse en issue métier (`WebSocketLockerGateway::translate()`, #70). Les codes d'erreur sont des identifiants (`[a-z0-9_]{1,64}`) ; un texte libre devient `unexpected_answer`. Le code est enregistré sur la `LockerAction`.

| Réponse | Issue | HTTP (`POST /api/reservations/{id}/open`) |
|---|---|---|
| `command_result` + `opened` / `already_open` | `OPENED` / `ALREADY_OPEN` | 200 |
| `command_result` + `failed` (+ `error`) | `FAILED`, code `error` ou `failed` | 502 |
| `error` de la carte | `FAILED`, code de la carte | 502 |
| `error` `device_offline` (serveur : carte non connectée) | `TIMEOUT`, code `device_offline` | 504, immédiat |
| aucune réponse en 5 s | `TIMEOUT`, code `timeout` | 504 |
| casier sans porte câblée (rien n'est envoyé) | `FAILED`, code `locker_not_wired` | 502 |
| carte sans secret, révoquée (rien n'est envoyé) | `FAILED`, code `device_without_credentials` | 502 |
| autre chose (statut inconnu, `type` absent) | `FAILED`, code `unexpected_answer` | 502 |

Règles appliquées par `LockerHub` :

- seule la carte à qui la commande a été envoyée peut y répondre ;
- une nouvelle connexion **authentifiée** avec un `deviceId` déjà connecté remplace l'ancienne (fermée avec le code 4000) : la carte se reconnecte souvent avant que le serveur ne voie la coupure de l'ancienne connexion (voir [Décisions](#décisions)) ;
- n'importe quel chemin d'URL est accepté pour l'upgrade (le chemin est configurable dans le firmware) ; `GET /health` sans upgrade renvoie l'état du serveur (connexions, appareils, commandes en attente).

## Ce que le serveur enregistre

- **`LockerEvent`** (cas d'usage `RecordLockerEvent`) sur le casier de la commande : `command_sent`, `command_result` (réponse de la carte, y compris `error`), `command_expired`, `command_undeliverable` (appareil absent).
- **`Locker.lastSeenAt`** (cas d'usage `RecordDeviceSeen`) des casiers pilotés par la carte, à l'identification puis au plus une fois par minute tant qu'elle envoie des messages. Seuls les casiers câblés sur la carte sont concernés ; `LockerDevice.lastSeenAt` est mis à jour en même temps.
- La **`LockerAction`** reste écrite par `OpenLocker`, côté API.
- **Portes** (#72, cas d'usage `RecordDoorEvent`, sur le casier câblé à la porte ; une porte sans casier est ignorée) : `door_opened` (`commanded` : une commande d'ouverture a été envoyée vers cette porte dans les 30 s ; `source` : `event` ou `heartbeat`) et `door_closed` (`openSeconds`). Le serveur garde l'état des portes de chaque connexion : le premier `heartbeat` après une connexion n'enregistre qu'une porte ouverte, sans alerte (l'ouverture peut précéder la connexion).
- **État des portes** (#89, cas d'usage `RecordDoorState`) : à chaque changement d'état d'une porte (événement ou `heartbeat`, le premier `heartbeat` après une connexion compris), `Locker.doorState` (`open`, `closed`, `unknown`) et `doorStateChangedAt` du casier câblé. Exposé en direct par l'API admin (`GET /api/admin/lockers`, avec `online` calculé depuis `LockerDevice.lastSeenAt`).
- **Alertes** (#72) : `alert_door_forced` (porte ouverte sans commande) et `alert_door_left_open` (porte ouverte depuis 5 min, une seule alerte par ouverture). Elles sont aussi journalisées en `error` (canal `locker_ws`), et listées par `GET /api/admin/locker-events?alerts=true` (ou `?type=…`).
- **Carte hors ligne** (#72, cas d'usage `DetectOfflineDevices`, lancé par le serveur toutes les minutes) : une carte avec secret qui n'a rien envoyé depuis `LOCKER_DEVICE_OFFLINE_AFTER` secondes (180 par défaut ; jamais vue et enregistrée depuis plus longtemps, aussi) passe ses casiers en `OFFLINE` (sauf `OUT_OF_ORDER`), avec un événement `device_offline` (statut précédent). Un casier `OFFLINE` ne se réserve plus. Dès que la carte se manifeste (`RecordDeviceSeen`, à l'identification), ses casiers `OFFLINE` reprennent le statut que leur donnent leurs réservations (`LockerStateService`), avec un événement `device_online`. Si le serveur WebSocket est arrêté, rien n'est détecté : sa sonde `/health` est à surveiller (#80).

Une erreur de base de données est journalisée sans arrêter le serveur ni la livraison des commandes (`DatabaseGuard`, utilisé par `DoctrineDeviceActivityRecorder` et `SecretDeviceAuthenticator` ; une erreur à l'`identify` refuse la carte, qui se reconnecte).

## Lancer en local

`compose.yml` contient les services `redis` (mot de passe, réseau interne `locker_ws_network`, aucun port publié) et `locker-ws` (le serveur, redémarré par Docker s'il s'arrête).

```bash
docker compose up -d                       # ou : docker compose up -d database apache redis locker-ws
docker compose logs -f locker-ws           # journaux du serveur (canal monolog "locker_ws")
curl http://localhost:15437/health         # port publié : LOCKER_WS_PORT (15437 par défaut)
```

Le conteneur `locker-ws` lit la même configuration qu'Apache (`.env`, puis `.env.local` s'il existe) : `DATABASE_URL` et `TRUSTED_PROXIES` ont leur valeur de dev dans `.env`. Le port n'écoute que sur `127.0.0.1` ; pour connecter une vraie carte depuis le réseau local, `export DEV_BIND_ADDRESS=0.0.0.0` avant `docker compose up -d` (voir [security.md](security.md)).

Simuler une carte, depuis le conteneur Apache :

```bash
docker compose exec apache php tests/Double/Device/fake-locker-device.php ws://locker-ws:8080/ dev-device opened [secret]
```

Les fixtures donnent à chaque carte le secret `<identifier>-fixture-secret` (`dev-device-fixture-secret` pour `dev-device`, la première carte de la première baie), utilisé par défaut par le faux appareil. Il vérifie la signature, l'expiration et le rejeu des commandes comme doit le faire le firmware, et affiche chaque message reçu. Une carte réelle sur le réseau local se connecte à `ws://<ip-de-la-machine>:<LOCKER_WS_PORT>/`.

Sans Docker : `php bin/console app:locker:ws-server -vv [--listen=0.0.0.0:8080]` ; `-vv` affiche les journaux `info` sur la sortie. Le serveur ne recharge pas le code : le redémarrer après une modification (`docker compose restart locker-ws`).

En dev, le serveur tourne en mode debug : avec `--no-debug`, Symfony ne vérifie jamais si le conteneur compilé est à jour et le serveur démarrerait avec une configuration périmée après un changement de code ou de dépendances. Pour que la collecte des requêtes et des journaux du mode debug ne fasse pas grossir la mémoire, les services sont remis à zéro (`services_resetter`) après chaque écriture en base, comme le fait `messenger:consume` entre deux messages.

### Variables

| Variable | Défaut | Rôle |
|---|---|---|
| `LOCKER_WS_REDIS_PASSWORD` | `redis_dev_password` | Mot de passe du service `redis` (compose) |
| `LOCKER_WS_REDIS_DSN` | `redis://:${LOCKER_WS_REDIS_PASSWORD}@redis:6379` | Redis de l'API et du serveur. Format `redis://:<mot de passe>@<hôte>:<port>[/<base>]` |
| `LOCKER_WS_LISTEN` | `0.0.0.0:8080` | Adresse d'écoute du serveur dans son conteneur |
| `LOCKER_WS_PORT` | `15437` | Port publié sur l'hôte (compose), à changer par worktree |
| `LOCKER_DEVICE_OFFLINE_AFTER` | `180` | Secondes sans message après lesquelles une carte et ses casiers sont hors ligne (#72) ; `0` désactive la détection |
| `LOCKER_WS_REQUIRE_TLS` | `0` | `1` en production : refuse un upgrade qui n'est pas arrivé au proxy en TLS (`X-Forwarded-Proto: https`, #71) |

### Tests

- Unitaires : `tests/Unit/Device/Infrastructure/WebSocket` (protocole du `LockerHub` avec une horloge simulée, enveloppe, passerelle), `tests/Unit/Device/Application`.
- Bout en bout : `tests/Functional/LockerWebSocketServerTest` lance le vrai serveur et le faux appareil dans des processus séparés, et passe par `OpenLocker` et la vraie passerelle. Il utilise la base Redis `1` (`.env.test`) pour ne pas se faire voler ses commandes par le serveur de dev, et il est ignoré si Redis est injoignable.

## Production (#80)

Mis en œuvre par `compose.prod.yml` (service `locker-ws`, URL des cartes : `wss://<domaine>/locker-ws`), voir [deployment.md](deployment.md). Exigences :

- **Un processus permanent supervisé** : un conteneur dédié avec la même image que l'API, commande `php bin/console app:locker:ws-server -vv`, `APP_ENV=prod` et `APP_DEBUG=0` (cache réchauffé au build de l'image), politique de redémarrage, et `GET /health` comme sonde. Sans Docker : une unité systemd (`Restart=always`) ou supervisord.
- **Arrêt propre** : le serveur ferme les connexions (code 1001) sur `SIGTERM`/`SIGINT`, ce qui demande `ext-pcntl` (ajoutée au `Dockerfile`). Si l'image part de `php:*-apache`, remettre `STOPSIGNAL SIGTERM` (l'image Apache envoie `SIGWINCH`), et utiliser un init (`tini`, `init: true`) pour transmettre le signal.
- **Une seule instance** du serveur par base Redis : la file d'entrée est partagée, une deuxième instance prendrait des commandes destinées à des cartes connectées à la première et répondrait `device_offline`. Pour monter en charge, il faudra router par appareil (une file par instance et une table `deviceId → instance` dans Redis).
- **Redis** avec mot de passe, non exposé publiquement, sans persistance nécessaire (les commandes vivent quelques secondes). `LOCKER_WS_REDIS_DSN` en secret.
- **TLS** : les cartes se connectent en `wss://` ; la terminaison TLS se fait au reverse proxy, qui transmet l'upgrade WebSocket (en-têtes `Upgrade`/`Connection`, `X-Forwarded-Proto`, délai d'inactivité supérieur aux 90 s sans message), mais pas `/health`. `LOCKER_WS_REQUIRE_TLS=1`. Voir [Authentification et signature](#authentification-et-signature-71).
- **Journaux** : canal monolog `locker_ws`. Avec la configuration `prod` actuelle, `-vv` envoie les messages `info` sur la sortie standard (handler `console`) et les erreurs partent aussi sur la sortie d'erreur en JSON (handler `nested`).

## Décisions

- **Image Redis : `redis` officielle (8.x).** Sa licence (RSALv2, SSPLv1 ou AGPLv3, au choix) n'impose rien pour un usage interne sans modification et sans revente de Redis comme service, ce qui est notre cas. Si la licence devient un problème, Valkey (BSD) la remplace sans changer de code (même protocole, mêmes clients).
- **`GET /health` reste sans authentification** : il ne renvoie que des compteurs, sans identifiant d'appareil. En production, le reverse proxy ne transmet aux cartes que l'upgrade WebSocket, et la sonde interroge `/health` depuis le réseau privé ou le conteneur (#80).
- **Une connexion en double remplace l'ancienne, même authentifiée (#71).** Le ticket proposait de la refuser ; ce n'est pas retenu. Seul le détenteur du secret peut ouvrir une connexion : un doublon est soit la vraie carte qui se reconnecte avant que le serveur ait vu la coupure (cas courant après une perte réseau), soit un secret volé. Refuser bloquerait la vraie carte jusqu'à 90 s dans le premier cas, et dans le second donnerait la main à celui qui s'est connecté en premier, l'attaquant compris. Remplacer laisse la vraie carte reprendre la main ; chaque remplacement est journalisé (`warning`), et un secret volé se traite par la révocation.
- **Secret haché en SHA-256, clé de signature dérivée stockée** (#71). Voir [Authentification et signature](#authentification-et-signature-71). Une fuite de la base donne la clé de signature mais pas le secret : elle ne permet pas de se faire passer pour une carte, et une commande forgée doit encore passer par le serveur (TLS, certificat épinglé par la carte).
- **Signature par l'API, pas par le serveur WebSocket** (#71) : la commande est signée avant d'entrer dans Redis, donc un accès à Redis ne suffit pas pour ouvrir un casier.
- **Une chaîne signée à champs fixes plutôt que du JSON canonique** : plus simple et plus sûr à implémenter sur l'ESP32.
- **Statut du casier dérivé, plus saisi** (#72). `OFFLINE` suit la présence de la carte ; `AVAILABLE`, `RESERVED` et `OCCUPIED` suivent les réservations (`LockerStateService`). Le seul état saisi est la mise hors service : `outOfOrder` (`true`/`false`) dans `POST /api/admin/lockers` et `PATCH /api/admin/lockers/{id}` remplace `status`, qui n'est plus accepté (400). Remettre en service recalcule le statut. Les événements de porte ne changent pas le statut : l'occupation vient de la réservation, la porte n'en dit rien (une porte ouverte peut être un client qui dépose ou reprend ses affaires).
- **Alertes enregistrées, pas encore notifiées** : elles sont dans le journal du casier et les journaux du serveur ; prévenir un opérateur (email, push) dépend des notifications, hors de ce périmètre.
