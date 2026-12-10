# Exploitation : journaux, erreurs, sauvegardes, supervision (#95)

Ce document complète [deployment.md](deployment.md) (installation et
déploiement) et [security.md](security.md). Tout ce qui est décrit ici tourne
sur le serveur, à partir du dépôt ; les comptes externes à créer sont listés
à la fin.

## Vue d'ensemble

| Besoin | Outil | Dans le dépôt |
|---|---|---|
| Journaux applicatifs | Monolog, JSON sur stderr, collectés par Docker | `config/packages/monolog.yaml`, `ApiAuditLogSubscriber` |
| Suivi d'erreurs | Sentry (ou GlitchTip) | `config/packages/sentry.yaml`, `SentryEventFilter` |
| Sauvegardes chiffrées | restic, dépôt hors du serveur (bucket S3) | `docker/prod/backup.sh`, services `backup` et `restore-test` |
| Test de restauration | restauration hebdomadaire dans une MariaDB jetable | `docker/prod/backup.sh check` |
| Supervision | script toutes les 5 min, depuis le serveur | `docker/prod/monitor.sh` |
| Alertes | Healthchecks.io (dead man's switch) + règles d'alerte Sentry | `docker/prod/ops.cron` |

## Journaux

Tous les processus écrivent sur stdout/stderr, collectés par Docker
(`json-file`, 5 × 10 Mo par conteneur) : `make prod-logs`, ou `$PROD logs app`
avec, dans le shell du serveur (les commandes de ce document l'utilisent) :

```bash
PROD="docker compose -p locked-in-prod --env-file docker/prod/prod.env -f compose.prod.yml"
```

En production, Monolog écrit **un objet JSON par ligne** :

- canaux `app` (code applicatif : paiements, remboursements, réservations),
  `audit`, `locker_ws` (serveur WebSocket : connexions des cartes, commandes,
  porte restée ouverte) et `messenger` (worker, planificateur) : **toujours
  écrits**, à partir du niveau `info` ;
- autres canaux (framework, sécurité, Doctrine) : rien tant qu'il n'y a pas
  d'erreur, puis l'erreur avec les 50 lignes qui la précèdent
  (`fingers_crossed`) ;
- Apache écrit son journal d'accès (format texte, IP du client en tête) et Caddy
  le sien (JSON).

### Journal d'audit (canal `audit`)

Une ligne par action reçue par l'API (`App\Shared\Infrastructure\Http\ApiAuditLogSubscriber`) :
toute requête `POST`, `PUT`, `PATCH` ou `DELETE` sous `/api` (connexions,
inscriptions, réservations, ouvertures de casier, paiements, webhooks Stripe,
actions du back-office) et toute réponse 5xx. Exemple :

```json
{"message":"API request POST api_reservations_open answered 200.","context":{"method":"POST","route":"api_reservations_open","path":"/api/reservations/42/open","status":200,"duration_ms":183,"account_type":"customer","account_id":17},"level":200,"level_name":"INFO","channel":"audit","datetime":"2026-12-10T13:07:25.354769+00:00","extra":{}}
```

Niveaux : `INFO` (succès), `NOTICE` (4xx), `WARNING` (5xx ; l'exception est
déjà journalisée et envoyée à Sentry par le framework).

Ce journal technique ne remplace pas le **journal d'audit en base** des
actions des opérateurs (#89, `GET /api/admin/audit-log`, voir
[architecture.md](architecture.md#journal-daudit-89)), qui garde le compte,
l'IP et le corps des écritures de l'API admin.

**Aucune donnée sensible** : ni corps de requête, ni chaîne de requête, ni
en-têtes, ni email, ni IP. Le compte est identifié par son id interne et son
type (`customer` ou `backoffice`). L'IP du client figure dans le journal
d'accès de Caddy et d'Apache (intérêt légitime : sécurité). Les autres
messages de l'application suivent la même règle : identifiants techniques
seulement.

Exemples de recherche :

```bash
# Ouvertures de casier de la dernière heure
$PROD logs --since 1h --no-log-prefix app | grep '"route":"api_reservations_open"'
# Webhooks Stripe refusés
$PROD logs --since 24h --no-log-prefix app | grep '"route":"api_stripe_webhook"' | grep -v '"status":200'
# Événements des cartes de casier
$PROD logs --since 1h --no-log-prefix locker-ws | grep '"channel":"locker_ws"'
```

La rétention des journaux est celle de Docker (environ 50 Mo par conteneur).
Pour une rétention plus longue ou une recherche centralisée, brancher plus
tard un collecteur (Loki, Better Stack...) sur le pilote de journaux Docker :
le format JSON y est prêt.

## Suivi d'erreurs : Sentry

`sentry/sentry-symfony`, chargé dans l'image de production seulement.
`SENTRY_DSN` vide : rien n'est envoyé.

Sont envoyés :

- les exceptions non rattrapées des requêtes HTTP et des commandes console ;
- les messages Messenger en échec, y compris ceux qui seront retentés (emails,
  tâches du planificateur) ;
- tout message journalisé de niveau `error` ou plus **sans exception** (par
  exemple « Refund failed for reservation 42 » ou « Locker door left open »),
  par le gestionnaire Monolog `LogToSentryIssueHandler`. Les messages avec
  exception sont déjà capturés et ne sont pas envoyés deux fois.

Ne sont **pas** envoyés : les erreurs client (4xx : 404, validation, 401,
403, 429), filtrées par `SentryEventFilter` ; les données personnelles
(`send_default_pii: false`, pas de corps de requête, utilisateur réduit à son id,
pas de cookie ni d'IP). Le *tracing* de performance est désactivé.

Chaque événement porte l'environnement (`SENTRY_ENVIRONMENT` : `production` ou
`staging`) et la version (`SENTRY_RELEASE`, le commit de `make prod-build`,
inscrit dans l'image).

**Choix de Sentry** : standard de fait pour PHP/Symfony, intégration officielle
(HTTP, console, Messenger, Monolog), offre gratuite suffisante au départ, région
UE disponible (sentry.io, hébergement à Francfort). Le même SDK fonctionne avec
un Sentry auto-hébergé ou GlitchTip (open source, compatible) si l'on veut
garder les données chez soi : seul le DSN change.

## Sauvegardes de la base

`docker/prod/backup.sh backup` (ou `make prod-backup`), chaque nuit à 2 h 30
(heure du serveur, UTC conseillé) :

1. `mariadb-dump --single-transaction` dans le conteneur `database` :
   sauvegarde cohérente, sans verrou, avec routines, triggers et événements ;
2. le flux part directement dans [restic](https://restic.net) (service
   `backup`, profil `ops`), qui le **chiffre** (AES-256, clé dérivée de
   `RESTIC_PASSWORD`), le déduplique et l'envoie dans `RESTIC_REPOSITORY`. Rien
   n'est écrit en clair sur le disque ;
3. rétention : 7 sauvegardes quotidiennes, 5 hebdomadaires, 12 mensuelles
   (`BACKUP_KEEP_*`), puis `prune` ;
4. ping de `BACKUP_HEARTBEAT_URL` (succès), ou de son `/fail` en cas d'échec.

Le dépôt restic est **hors du serveur** : un bucket compatible S3 (Scaleway,
OVH, Backblaze B2...), dans une autre région que la VM, avec le versionnement
ou l'*object lock* activé et une clé d'accès dédiée, limitée à ce bucket. Sans
`RESTIC_REPOSITORY`, restic utilise un volume Docker local : à réserver aux
tests, il disparaît avec le serveur.

`RESTIC_PASSWORD` doit être conservé **hors du serveur** (gestionnaire de mots
de passe de l'équipe) : sans lui, aucune sauvegarde n'est lisible. Le mot de
passe root de MariaDB ne quitte pas le conteneur `database`.

Objectifs : perte maximale de 24 h de données (RPO), restauration en moins
d'une heure (RTO). Pour réduire le RPO, lancer la sauvegarde plus souvent
(toutes les heures coûte peu grâce à la déduplication).

### Test de restauration

`docker/prod/backup.sh check` (ou `make prod-backup-check`), chaque dimanche à
4 h :

1. `restic check` : intégrité du dépôt ;
2. démarre une MariaDB jetable (`restore-test` : même image que la prod, sans
   port, réseau isolé) ;
3. y restaure la dernière sauvegarde ;
4. vérifie qu'elle contient des tables et des migrations, compare le nombre de
   migrations à la base en service, affiche le nombre de lignes par table ;
5. supprime la MariaDB jetable, puis ping `RESTORE_CHECK_HEARTBEAT_URL`.

Vérifié sur une stack de test : sauvegarde, restauration, détection d'échec.

### Restaurer la production

En cas de perte de la base (procédure à dérouler calmement, à deux si possible) :

```bash
make prod-backup                     # si la base répond encore : dernière sauvegarde
docker/prod/backup.sh list           # choisir l'instantané (ID ou "latest")
$PROD stop app worker locker-ws scheduler cron
$PROD --profile ops run --rm -T backup dump <ID> /app.sql \
  | $PROD exec -T database sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb -uroot'
make prod-up                         # rejoue les migrations manquantes puis redémarre tout
```

(`/app.sql` : `/<MARIADB_DATABASE>.sql`.)

Le dump contient `CREATE DATABASE` et recrée chaque table (`DROP TABLE IF
EXISTS`). Sur un serveur neuf : installer la stack (deployment.md), démarrer
`database`, restaurer, puis `make prod-up`.

## Supervision

`docker/prod/monitor.sh` (ou `make prod-monitor`), toutes les 5 minutes, depuis
le serveur. Une ligne `OK` ou `FAIL` par vérification, code de sortie 1 si une
vérification échoue :

| Vérification | Échec si |
|---|---|
| `https://<API_DOMAIN>/health` | pas de 200 (DNS, certificat, Caddy, Apache, PHP ou base en panne) |
| services `app`, `worker`, `locker-ws`, `scheduler`, `cron`, `caddy`, `database`, `redis` | arrêté, ou sonde de santé en échec (`app`, `locker-ws`, `database`, `redis`) |
| file `failed` de Messenger | au moins un message (email ou tâche en échec après ses tentatives) |
| baies hors ligne | une carte active (non révoquée, déjà vue) silencieuse depuis plus de `LOCKER_DEVICE_OFFLINE_AFTER` secondes |
| webhooks Stripe | au moins un webhook refusé (statut ≠ 200 dans le journal d'audit) sur `MONITOR_WEBHOOK_WINDOW` |

Le rapport est envoyé à `MONITOR_HEARTBEAT_URL` (succès) ou à son `/fail`.

### Alertes

**Healthchecks.io** (offre gratuite, ou instance auto-hébergée, open source)
porte les alertes. Trois *checks*, un par URL de ping :

| Check | Période | Délai de grâce | Variable |
|---|---|---|---|
| `monitor` | 5 min | 10 min | `MONITOR_HEARTBEAT_URL` |
| `backup` | 1 jour | 2 h | `BACKUP_HEARTBEAT_URL` |
| `restore-check` | 7 jours | 6 h | `RESTORE_CHECK_HEARTBEAT_URL` |

Healthchecks alerte quand un script signale un échec (`/fail`, avec le rapport
dans l'alerte) **et quand il ne donne plus de nouvelles** : serveur éteint,
cron arrêté, disque plein. Il n'alerte qu'au changement d'état (pas une alerte
toutes les 5 minutes). Canaux : email de l'astreinte, plus Slack, Discord ou SMS
selon l'équipe.

**Sentry** : une règle d'alerte « nouvelle issue » et « issue qui
réapparaît » vers les mêmes canaux, environnement `production` seulement.

**Stripe** prévient aussi par email quand un endpoint de webhook échoue de
façon répétée (tableau de bord Stripe, compte de l'équipe).

Pourquoi ce choix : un dead man's switch couvre aussi la panne totale du
serveur, ce qu'un script local ne peut pas signaler ; la vérification de
`/health` depuis le serveur passe par le DNS public et le certificat. Pour une
vue extérieure en plus (latence, plusieurs régions), un moniteur HTTP externe
sur `/health` (UptimeRobot, Better Stack) s'ajoute sans rien changer ici.

### Installer les tâches planifiées

```bash
sed -e 's#@DIR@#/opt/locked-in-backend#' -e 's#@USER@#deploy#' \
    docker/prod/ops.cron | sudo tee /etc/cron.d/locked-in
journalctl -t locked-in-ops -f     # sortie des scripts
```

`@USER@` doit pouvoir lancer Docker (groupe `docker`) et lire le fichier
d'environnement. Sur le staging, préfixer chaque commande par
`PROD_PROJECT=locked-in-staging PROD_ENV_FILE=docker/prod/staging.env`
(checks Healthchecks distincts).

## Astreinte

Une personne d'astreinte par semaine reçoit les alertes (email + téléphone).
Elle accuse réception dans Healthchecks ou Sentry, puis suit la fiche de
l'alerte ci-dessous. Si l'incident touche des clients (API indisponible,
paiements ou ouvertures en échec), elle prévient l'équipe et note l'incident
(heure, cause, action) pour le post-mortem.

| Alerte | Premières actions |
|---|---|
| `api: ... answers 000/502/503` | `make prod-ps` ; `make prod-logs` ; base saine (`$PROD logs database`) ; certificat (`$PROD logs caddy`) ; espace disque (`df -h`). Redémarrer le service en cause : `$PROD restart app`. |
| `service X: exited/unhealthy` | `$PROD logs --tail=200 X` ; `make prod-up` relance les services arrêtés. Le worker et le planificateur redémarrent seuls toutes les heures : un `exited` qui dure n'est pas normal. |
| `messenger: N failed message(s)` | `make prod-console CMD="messenger:failed:show -vv"` ; corriger la cause (SMTP, Stripe...) puis `messenger:failed:retry`. |
| `lockers: board(s) offline` | Les casiers de la baie sont déjà `OFFLINE` (plus réservables). Vérifier l'alimentation et le réseau sur place ; `$PROD logs locker-ws` pour la dernière connexion. Les clients en cours de réservation ne peuvent pas ouvrir : les prévenir et prolonger ou rembourser depuis le back-office. |
| `stripe: N webhook(s) refused` | `make prod-logs` (route `api_stripe_webhook`) ; tableau de bord Stripe, onglet Webhooks : secret `STRIPE_WEBHOOK_SECRET` à jour ? Stripe retente pendant 3 jours : une fois corrigé, rejouer les événements depuis le tableau de bord. |
| `backup` en échec ou en retard | `journalctl -t locked-in-ops` ; accès au bucket, `RESTIC_PASSWORD`, espace disque. Relancer `make prod-backup`. Deux jours sans sauvegarde : incident. |
| `restore-check` en échec | Traiter comme un incident : les sauvegardes ne sont peut-être pas restaurables. Relancer `make prod-backup-check` et lire la sortie. |
| Nouvelle issue Sentry | Lire la trace et le contexte (release, route). Paiement ou ouverture en échec : vérifier l'état de la réservation dans le back-office et dans Stripe. |

## Ce qui reste à faire hors du dépôt

- Créer le projet Sentry (région UE), reporter son DSN dans `SENTRY_DSN`
  (production et staging), créer les règles d'alerte.
- Créer le bucket des sauvegardes (autre région, versionnement ou object lock,
  clé limitée au bucket), renseigner `RESTIC_*`, ranger `RESTIC_PASSWORD` dans le
  gestionnaire de mots de passe de l'équipe.
- Créer les trois checks Healthchecks.io et leurs canaux, renseigner les URL de
  ping.
- Installer `docker/prod/ops.cron` sur chaque serveur.
- Lancer une première fois `make prod-backup` puis `make prod-backup-check` et
  vérifier les pings.
- Désigner l'astreinte et activer les notifications d'échec de webhook dans
  Stripe.
