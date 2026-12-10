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
- **Expiration.** `expiresAt` correspond à la fin de l'attente de l'API (5 s). Le serveur jette une commande expirée au lieu de la livrer : un casier ne s'ouvre jamais après que le client a reçu un 504 (voir aussi #71).
- **Appareil absent.** Si la carte visée n'est pas connectée, le serveur répond tout de suite `{"type":"error","error":"device_offline"}` : l'API renvoie l'échec sans attendre les 5 s.

## Protocole

Messages JSON en trames texte. Le firmware actuel est décrit dans Enzobu/locked-in-iot#4 ; l'alignement complet (canal de porte, erreurs structurées) est l'objet de #70.

| Sens | Message | Rôle |
|---|---|---|
| carte → serveur | `{"type":"identify","deviceId":"…","ip":"…"}` | Premier message, obligatoire sous 10 s, sinon la connexion est fermée (1008). |
| serveur → carte | `{"type":"welcome","deviceId":"…"}` | Identification acceptée. |
| serveur → carte | `{"type":"command","action":"open","locker":<id>,"correlationId":"…"}` | Commande d'ouverture. |
| carte → serveur | `{"type":"command_result","locker":<id>,"status":"opened"\|"already_open"\|"failed","correlationId":"…"}` | Réponse, transmise telle quelle à l'API. |
| carte → serveur | `{"type":"error","error":"…","correlationId":"…"}` | Refus de la carte, transmis à l'API (issue `FAILED`). |
| serveur → carte | `{"type":"ping"}` toutes les 30 s | La carte répond `{"type":"pong"}`. Sans aucun message pendant 90 s, la connexion est fermée (1001). |
| serveur → carte | `{"type":"error","error":"not_identified"\|"invalid_message"\|"identify_rejected"}` | Erreur de protocole. |

Règles appliquées par `LockerHub` :

- seule la carte à qui la commande a été envoyée peut y répondre ;
- une nouvelle connexion avec un `deviceId` déjà connecté remplace l'ancienne (fermée avec le code 4000) : la carte se reconnecte souvent avant que le serveur ne voie la coupure de l'ancienne connexion ;
- n'importe quel chemin d'URL est accepté pour l'upgrade (le chemin est configurable dans le firmware) ; `GET /health` sans upgrade renvoie l'état du serveur (connexions, appareils, commandes en attente).

## Ce que le serveur enregistre

- **`LockerEvent`** (cas d'usage `RecordLockerEvent`) sur le casier de la commande : `command_sent`, `command_result` (réponse de la carte, y compris `error`), `command_expired`, `command_undeliverable` (appareil absent).
- **`Locker.lastSeenAt`** (cas d'usage `RecordDeviceSeen`) des casiers pilotés par la carte, à l'identification puis au plus une fois par minute tant qu'elle envoie des messages. Même résolution de l'appareil que la passerelle : un casier sans `deviceId` est piloté par `LOCKER_WS_DEFAULT_DEVICE_ID` (jusqu'à #70).
- La **`LockerAction`** reste écrite par `OpenLocker`, côté API.

Une erreur de base de données est journalisée sans arrêter le serveur ni la livraison des commandes (`DoctrineDeviceActivityRecorder`).

## Lancer en local

`compose.yml` contient les services `redis` (mot de passe, réseau interne `locker_ws_network`, aucun port publié) et `locker-ws` (le serveur, redémarré par Docker s'il s'arrête).

```bash
docker compose up -d                       # ou : docker compose up -d database apache redis locker-ws
docker compose logs -f locker-ws           # journaux du serveur (canal monolog "locker_ws")
curl http://localhost:15437/health         # port publié : LOCKER_WS_PORT (15437 par défaut)
```

Le conteneur `locker-ws` lit la même configuration qu'Apache (`.env`, `.env.local`) : `DATABASE_URL` et `TRUSTED_PROXIES` doivent y être définis comme pour Apache.

Simuler une carte, depuis le conteneur Apache :

```bash
docker compose exec apache php tests/Double/Device/fake-locker-device.php ws://locker-ws:8080/ dev-device opened
```

Le faux appareil affiche chaque message reçu. Une carte réelle sur le réseau local se connecte à `ws://<ip-de-la-machine>:<LOCKER_WS_PORT>/`.

Sans Docker : `php bin/console app:locker:ws-server -vv [--listen=0.0.0.0:8080]` ; `-vv` affiche les journaux `info` sur la sortie. Le serveur ne recharge pas le code : le redémarrer après une modification (`docker compose restart locker-ws`).

En dev, le serveur tourne en mode debug : avec `--no-debug`, Symfony ne vérifie jamais si le conteneur compilé est à jour et le serveur démarrerait avec une configuration périmée après un changement de code ou de dépendances. Pour que la collecte des requêtes et des journaux du mode debug ne fasse pas grossir la mémoire, les services sont remis à zéro (`services_resetter`) après chaque écriture en base, comme le fait `messenger:consume` entre deux messages.

### Variables

| Variable | Défaut | Rôle |
|---|---|---|
| `LOCKER_WS_REDIS_PASSWORD` | `redis_dev_password` | Mot de passe du service `redis` (compose) |
| `LOCKER_WS_REDIS_DSN` | `redis://:${LOCKER_WS_REDIS_PASSWORD}@redis:6379` | Redis de l'API et du serveur. Format `redis://:<mot de passe>@<hôte>:<port>[/<base>]` |
| `LOCKER_WS_LISTEN` | `0.0.0.0:8080` | Adresse d'écoute du serveur dans son conteneur |
| `LOCKER_WS_PORT` | `15437` | Port publié sur l'hôte (compose), à changer par worktree |
| `LOCKER_WS_DEFAULT_DEVICE_ID` | vide | Appareil des casiers sans `deviceId` (#70 le supprimera) |

### Tests

- Unitaires : `tests/Unit/Device/Infrastructure/WebSocket` (protocole du `LockerHub` avec une horloge simulée, enveloppe, passerelle), `tests/Unit/Device/Application`.
- Bout en bout : `tests/Functional/LockerWebSocketServerTest` lance le vrai serveur et le faux appareil dans des processus séparés, et passe par `OpenLocker` et la vraie passerelle. Il utilise la base Redis `1` (`.env.test`) pour ne pas se faire voler ses commandes par le serveur de dev, et il est ignoré si Redis est injoignable.

## Production (#80)

Ce que l'image et l'hébergement de production devront prévoir :

- **Un processus permanent supervisé** : un conteneur dédié avec la même image que l'API, commande `php bin/console app:locker:ws-server -vv`, `APP_ENV=prod` et `APP_DEBUG=0` (cache réchauffé au build de l'image), politique de redémarrage, et `GET /health` comme sonde. Sans Docker : une unité systemd (`Restart=always`) ou supervisord.
- **Arrêt propre** : le serveur ferme les connexions (code 1001) sur `SIGTERM`/`SIGINT`, ce qui demande `ext-pcntl` (ajoutée au `Dockerfile`). Si l'image part de `php:*-apache`, remettre `STOPSIGNAL SIGTERM` (l'image Apache envoie `SIGWINCH`), et utiliser un init (`tini`, `init: true`) pour transmettre le signal.
- **Une seule instance** du serveur par base Redis : la file d'entrée est partagée, une deuxième instance prendrait des commandes destinées à des cartes connectées à la première et répondrait `device_offline`. Pour monter en charge, il faudra router par appareil (une file par instance et une table `deviceId → instance` dans Redis).
- **Redis** avec mot de passe, non exposé publiquement, sans persistance nécessaire (les commandes vivent quelques secondes). `LOCKER_WS_REDIS_DSN` en secret.
- **TLS** : les cartes doivent se connecter en `wss://` ; la terminaison TLS se fait au reverse proxy, qui transmet l'upgrade WebSocket (en-têtes `Upgrade`/`Connection`, délai d'inactivité supérieur aux 30 s du ping), mais pas `/health`. C'est une tâche de #71.
- **Journaux** : canal monolog `locker_ws`. Avec la configuration `prod` actuelle, `-vv` envoie les messages `info` sur la sortie standard (handler `console`) et les erreurs partent aussi sur la sortie d'erreur en JSON (handler `nested`).

## Décisions

- **Image Redis : `redis` officielle (8.x).** Sa licence (RSALv2, SSPLv1 ou AGPLv3, au choix) n'impose rien pour un usage interne sans modification et sans revente de Redis comme service, ce qui est notre cas. Si la licence devient un problème, Valkey (BSD) la remplace sans changer de code (même protocole, mêmes clients).
- **`GET /health` reste sans authentification** : il ne renvoie que des compteurs, sans identifiant d'appareil. En production, le reverse proxy ne transmet aux cartes que l'upgrade WebSocket, et la sonde interroge `/health` depuis le réseau privé ou le conteneur (#80).
- **Une connexion en double remplace l'ancienne** : sans authentification, refuser la nouvelle connexion bloquerait une vraie carte qui se reconnecte avant que le serveur ait vu la coupure. #71 pourra la refuser une fois les cartes authentifiées.

## Hors périmètre, porte laissée ouverte

- **Authentification des cartes (#71)** : aujourd'hui `DeclaredDeviceAuthenticator` accepte tout `deviceId` bien formé ; n'importe qui atteignant le port peut se faire passer pour une carte. #71 remplacera cette implémentation de `DeviceAuthenticator` (secret par appareil vérifié à l'`identify`) sans toucher au reste ; il pourra aussi signer `message` dans l'enveloppe et refuser les connexions en double.
- **Protocole firmware (#70)** : le serveur transmet `message` sans l'interpréter et renvoie la réponse de la carte telle quelle. Ajouter un `channel` ou changer le format des erreurs se fait dans `WebSocketLockerGateway`, pas dans le serveur.
