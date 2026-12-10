# Déploiement en production (#80)

Ce document décrit l'image de production, la stack qui la fait tourner et la
procédure de déploiement. L'environnement de développement (`compose.yml`,
`./Dockerfile`) n'est pas concerné.

## Vue d'ensemble

```
Internet ──► caddy (80/443, TLS Let's Encrypt)
               ├── /locker-ws (upgrade WebSocket) ──► locker-ws  (app:locker:ws-server)
               └── tout le reste ─────────────────► app        (Apache + mod_php, :8080)

réseau backend : app, worker, locker-ws, scheduler, cron, migrate ──► database (MariaDB 11.8)
réseau cache (interne) : app, worker, locker-ws, scheduler, cron ──► redis (file des commandes casiers)
```

Une seule image (`docker/prod/Dockerfile`) sert à tous les processus PHP ; seule
la commande change :

| Service | Commande | Rôle |
|---|---|---|
| `migrate` | `doctrine:migrations:migrate` | Étape dédiée : applique les migrations puis s'arrête. Tous les autres services PHP attendent son succès. |
| `app` | `apache2-foreground` (par défaut) | API HTTP, port 8080, sonde `GET /health`. |
| `worker` | `messenger:consume $MESSENGER_CONSUME_TRANSPORTS` | Worker Messenger générique (`async` par défaut). Redémarre toutes les heures ou à 128 Mo. |
| `locker-ws` | `app:locker:ws-server -vv` | Serveur WebSocket des cartes (#69). **Une seule instance.** Sonde `GET /health` interne. |
| `scheduler` | `messenger:consume scheduler_reservations` | Tâches du cycle de vie des réservations (Symfony Scheduler, `ReservationMaintenanceSchedule`). **Une seule instance.** |
| `cron` | `supercronic /etc/supercronic/crontab` | Commandes qu'aucun planning Symfony ne lance encore (`docker/prod/crontab`). **Une seule instance.** |
| `caddy` | — | Reverse proxy TLS, seul service exposé. |
| `database`, `redis` | — | MariaDB (volume `database_data`) et Redis (sans persistance, mot de passe, réseau interne). |

## L'image

`docker/prod/Dockerfile`, multi-étapes :

- **base** : `php:8.3.37-apache-bookworm`, extensions `intl opcache pcntl pdo_mysql redis`, [supercronic](https://github.com/aptible/supercronic) (somme de contrôle vérifiée), `php.ini-production` + `docker/prod/php.ini`.
- **build** : `composer install --no-dev`, autoloader `--classmap-authoritative`, `composer dump-env prod`, `cache:warmup` (prod), `assets:install` (Swagger UI). Aucun secret n'est nécessaire au build.
- **app** : code copié de l'étape build, possédé par root et en lecture seule ; seul `var/` appartient à `www-data`. Apache tourne en `www-data` (non root) et écoute sur 8080. `HEALTHCHECK` sur `/health`.

OPcache : `validate_timestamps=0` (le code ne change jamais dans l'image), préchargement de `config/preload.php` (liste générée par le cache prod), `enable_cli=0`.

Journaux : tout part sur stdout/stderr (Apache, PHP, Monolog en JSON), collecté par Docker (`json-file`, 5 × 10 Mo par conteneur). Format, journal d'audit et suivi d'erreurs (Sentry) : [operations.md](operations.md).

### Variables d'environnement

L'image contient `.env.local.php` (valeurs par défaut de `.env`, aucun secret).
Les vraies variables d'environnement du conteneur l'emportent toujours, y compris
sous Apache grâce à `variables_order = "EGPCS"`. Les DSN qui dépendent d'un
mot de passe (`DATABASE_URL`, `LOCKER_WS_REDIS_DSN`) sont construits par
`compose.prod.yml` à partir des mots de passe du fichier d'environnement.

`SUPPORT_EMAIL` (obligatoire) et `SUPPORT_PHONE` (facultatif) sont les
coordonnées du support, données au client par `GET /api/support` ; `SUPPORT_EMAIL`
reçoit aussi les alertes d'incident (#99).

Les mentions du vendeur sur les factures (`INVOICE_SELLER_*`, #91) sont
obligatoires : `compose.prod.yml` refuse de démarrer sans elles. Voir
[invoicing.md](invoicing.md#configuration).

### Route de santé

`GET /health` (publique, hors pare-feu) : `200 {"status":"ok"}` si PHP tourne et
que la base répond, `503 {"status":"unavailable"}` sinon. Utilisée par le
`HEALTHCHECK` de l'image, et disponible pour une supervision externe
(`https://<domaine>/health`). Le `/health` du serveur WebSocket n'est pas
transmis par Caddy.

## Préparer le serveur

1. Une VM Linux (Ubuntu 24.04 LTS, 2 vCPU, 4 Go de RAM suffisent au départ) avec
   Docker Engine et le plugin Compose, `git` et `make`. Ouvrir uniquement les
   ports 22, 80 et 443 (UDP 443 en plus pour HTTP/3).
2. Un enregistrement DNS `A`/`AAAA` du domaine de l'API vers la VM (Caddy en a
   besoin pour obtenir le certificat).
3. Cloner le dépôt, puis créer le fichier d'environnement **sur le serveur** :

   ```bash
   cp docker/prod/prod.env.dist docker/prod/prod.env
   chmod 600 docker/prod/prod.env
   # remplir : APP_SECRET, mots de passe (openssl rand -hex 32), domaine,
   # clés Stripe live, passphrase JWT...
   ```

4. Générer la paire de clés JWT (lisible par l'uid 33, `www-data` dans l'image) :

   ```bash
   mkdir -p docker/prod/jwt
   openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:4096 -aes256 \
       -pass env:JWT_PASSPHRASE -out docker/prod/jwt/private.pem
   openssl pkey -in docker/prod/jwt/private.pem -passin env:JWT_PASSPHRASE \
       -pubout -out docker/prod/jwt/public.pem
   sudo chown 33:33 docker/prod/jwt/*.pem && sudo chmod 400 docker/prod/jwt/*.pem
   ```

   (avec `JWT_PASSPHRASE` exportée, la même valeur que dans `prod.env`). Les
   clés sont montées en secrets Compose dans `/run/secrets/`.

5. Exploitation ([operations.md](operations.md)) : renseigner dans le fichier
   d'environnement le DSN Sentry, le dépôt et le mot de passe restic des
   sauvegardes et les URL Healthchecks, puis installer les tâches planifiées
   (supervision toutes les 5 minutes, sauvegarde quotidienne, test de
   restauration hebdomadaire) :

   ```bash
   sed -e "s#@DIR@#$PWD#" -e "s#@USER@#$USER#" \
       docker/prod/ops.cron | sudo tee /etc/cron.d/locked-in
   ```

`docker/prod/*.env` et `docker/prod/jwt/` sont ignorés par Git et exclus du
contexte de build Docker : ils ne quittent jamais le serveur.

La configuration de sécurité (HTTPS, CORS, en-têtes, proxies de confiance,
documentation de l'API désactivée) est décrite dans [security.md](security.md).

## Déployer

```bash
git fetch && git checkout <commit ou tag>
make prod-build          # image locked-in-backend:<commit> et :latest
make prod-up             # migrations (service migrate), puis app, worker, locker-ws, scheduler, cron, caddy
make prod-ps             # état et santé des services
make prod-logs           # journaux
```

`make prod-up` démarre la base et Redis, lance **d'abord les migrations seules**
(`run --rm migrate`) avec la nouvelle image, puis seulement remplace les
conteneurs. Si une migration échoue, `make` s'arrête et l'ancienne version
continue de servir (vérifié : un simple `docker compose up -d` recréerait `app`
puis le laisserait arrêté, d'où cette étape séparée). Les migrations doivent
rester compatibles avec le code précédent pendant la bascule.

Autres commandes : `make prod-migrate` (migrations seules),
`make prod-console CMD="messenger:failed:show"`, `make prod-down` (arrêt, volumes
conservés), `make prod-backup`, `make prod-backup-check` et `make prod-monitor`
(sauvegarde, test de restauration, supervision : [operations.md](operations.md)).

L'image enregistre le commit à partir duquel elle est construite (`SENTRY_RELEASE`) : les
erreurs envoyées à Sentry indiquent la version en cause.

**Retour arrière** : mettre `APP_IMAGE=locked-in-backend:<commit précédent>` dans
le fichier d'environnement et relancer `make prod-up`. Une migration déjà
appliquée n'est pas annulée automatiquement (`make prod-console
CMD="doctrine:migrations:migrate prev"` si elle est réversible).

**Coupure** : la recréation de `app` coupe le service quelques secondes (une seule
instance). La recréation de `locker-ws` déconnecte les cartes, qui se
reconnectent.

### Staging

Même procédure, sur une **seconde VM** (Caddy occupe les ports 80/443), avec
son propre fichier d'environnement : clés Stripe **de test**, autre domaine
(`staging-api...`), autres secrets.

```bash
make prod-build prod-up PROD_PROJECT=locked-in-staging PROD_ENV_FILE=docker/prod/staging.env
```

Ordre de mise en production : déployer un commit sur le staging, vérifier
(`/health`, parcours de réservation avec une carte de test Stripe), puis
déployer **le même commit** en production.

## Tâches périodiques

| Fréquence | Commande | Lancée par |
|---|---|---|
| toutes les 5 min | `app:reservations:expire` (réservations impayées) | `scheduler` (Symfony Scheduler, #126) |
| toutes les 5 min | `app:reservations:complete-ended` (réservations terminées) | `scheduler` |
| toutes les minutes | `app:reservations:send-reminders` (rappels de fin de réservation, #93) | `scheduler` |
| toutes les heures | `app:reservations:retry-overtime` (dépassements refusés) | `scheduler` |
| tous les jours | `app:payments:purge-processed-events` (déduplication du webhook Stripe, 30 jours) | `scheduler` |
| toutes les heures | `app:invoices:sync` (factures et avoirs manquants, emails non partis, #91) | `scheduler` |
| tous les jours | `app:payouts:run` (reversements Stripe Connect aux sociétés, #98) | `scheduler` |
| tous les jours à 3 h UTC | `app:customers:purge-deactivated` (RGPD) | `cron` (`docker/prod/crontab`) |

Le planning `reservations` est la source de vérité pour les réservations ; il
est *stateful* (cache applicatif) et rattrape une seule exécution manquée après
un arrêt. Ce cache vit dans le conteneur : après un redéploiement, il repart de
zéro, ce qui au pire relance une tâche plus tôt (elles sont idempotentes).

Une nouvelle tâche s'ajoute de préférence à un planning Symfony : un nouveau
planning `#[AsSchedule('x')]` demande un service qui consomme `scheduler_x`
(sur le modèle de `scheduler`). Le crontab ne sert qu'aux commandes sans
planning ; une commande déplacée dans un planning doit en être retirée, sinon
elle tourne deux fois.

## Worker Messenger

Le worker consomme `MESSENGER_CONSUME_TRANSPORTS` (`async` par défaut, où sont
routés les emails et les notifications push). Un nouveau transport s'ajoute à
cette variable, séparé par des espaces. Les messages en échec vont dans le
transport `failed` : `make prod-console CMD="messenger:failed:show"`.

Après un déploiement, le worker est recréé avec la nouvelle image ; il finit le
message en cours sur `SIGTERM` avant de s'arrêter.

## Décisions

- **Hébergement : une VM unique avec Docker Compose.** Le trafic attendu est
  faible, le serveur WebSocket ne peut tourner qu'en une instance (voir
  `docs/locker-websocket.md`) et l'équipe n'a pas d'outillage Kubernetes. Toute
  VM Linux convient (Hetzner, OVH, Scaleway...) ; rien n'est spécifique à un
  fournisseur.
- **Apache + mod_php**, comme en développement, plutôt que FrankenPHP ou
  PHP-FPM + Nginx : même comportement qu'en dev, un seul processus par
  conteneur, et pas de mode worker (concerné par des avis de sécurité d'API
  Platform, #68).
- **Caddy en reverse proxy** : certificats Let's Encrypt automatiques et
  renouvelés, WebSocket sans configuration particulière, configuration courte.
- **Docker comme gestionnaire de processus** : politiques `restart:
  unless-stopped` et sondes de santé ; `tini` (`init: true`) transmet `SIGTERM`
  aux processus PHP longs (l'image Apache utilise `SIGWINCH`).
- **Symfony Scheduler pour les réservations** (choix de #126, service
  `scheduler` identique au dev) ; **supercronic** seulement pour la purge RGPD,
  qui n'a pas de planning : cron pensé pour les conteneurs, sans root, journaux
  sur la sortie standard.
- **Migrations en étape dédiée** (service `migrate`) plutôt que dans le point
  d'entrée : une seule exécution par déploiement, même avec plusieurs
  conteneurs PHP, et échec visible avant le démarrage du nouveau code.
- **Secrets en variables d'environnement** depuis un fichier présent seulement
  sur le serveur (`chmod 600`), clés JWT en secrets Compose. Pas de coffre
  Symfony (`secrets:set`) : il faudrait de toute façon déposer sa clé de
  déchiffrement sur le serveur.
- **Build sur le serveur**, sans registre : pas de CI (#81) et un seul
  serveur par environnement. Pour builder ailleurs, pousser l'image sur un
  registre (GHCR) et mettre son nom dans `APP_IMAGE`.
- **Base de données dans la stack** (volume Docker). Une base managée reste
  possible : retirer le service `database` et pointer `DATABASE_URL` dessus.

## Reste à faire hors dépôt

- Créer les VM de staging et de production, les DNS et les fichiers d'environnement.
- Créer les comptes d'exploitation (projet Sentry, bucket des sauvegardes,
  checks Healthchecks.io), installer `docker/prod/ops.cron`, puis lancer une
  première sauvegarde et un test de restauration. La liste détaillée est dans
  [operations.md](operations.md#ce-qui-reste-à-faire-hors-du-dépôt). Les
  sauvegardes, le test de restauration et la supervision sont dans le dépôt
  (#95).
- Webhook Stripe : déclarer `https://<domaine>/api/stripe/webhook` dans le tableau de bord Stripe et reporter son secret dans `STRIPE_WEBHOOK_SECRET`, **avec la version d'API `2026-11-18.endive`** (celle épinglée par `StripeClientProvider::API_VERSION`, #83) et au moins les événements `payment_intent.succeeded`, `payment_intent.payment_failed`, `payment_intent.canceled`, `charge.refunded`, `refund.updated`, `refund.failed` et `charge.dispute.*` (#82). L'horloge du serveur doit être juste (NTP) : un événement signé à plus de 5 minutes d'écart est refusé.
- Documents légaux (#92) : `LEGAL_DOCUMENTS_BASE_URL` pointe sur les pages publiées des CGU, CGV et politique de confidentialité (`/terms-of-service`, `/terms-of-sale`, `/privacy-policy`). Une nouvelle version se publie en changeant sa date dans `app.legal_documents` (`config/services.yaml`), puis en déployant.
- Stripe Connect (#98) : activer Connect sur le compte Stripe de la plateforme (comptes Express, contrat `recipient`), renseigner le nom et l'icône affichés dans l'onboarding, et valider en mode test la création d'un compte et un virement (voir [invoicing.md](invoicing.md#limites-connues-et-suite)).
- Mentions légales du vendeur (`INVOICE_SELLER_*`) : SIREN, RCS, numéro de TVA et adresse réels avant la première facture.
- Transport d'email réel (`MAILER_DSN`, fournisseur et DNS SPF/DKIM, voir `docs/emails.md`).
