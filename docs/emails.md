# Emails transactionnels

Mis en place par #90 (socle et emails du compte), utilisé par #62, #63 et #64.

## Envoi

- **Symfony Mailer**, configuré par `MAILER_DSN`. L'expéditeur de tous les emails est `MAILER_FROM` (`config/packages/mailer.yaml`).
- **Asynchrone** : `SendEmailMessage` est routé vers le transport Messenger `async` (`config/packages/messenger.yaml`), stocké en base (table `messenger_messages`). Une requête HTTP n'attend jamais le serveur SMTP.
- **Worker** : `php bin/console messenger:consume async`. En dev, le service `messenger-worker` de `compose.yml` le lance et Docker le relance (il s'arrête de lui-même après une heure ou 128 Mo, pour repartir propre). En production, le même processus doit être supervisé (service Compose `restart: unless-stopped`, systemd ou Supervisor), et relancé à chaque déploiement (`messenger:stop-workers`) : la stack de production est traitée par #80 et #81.
- **Relance et file d'échec** : 3 nouvelles tentatives (après 1, 2 puis 4 secondes), puis le message part dans la file `failed`. `messenger:failed:show` liste les échecs, `messenger:failed:retry` les renvoie, `messenger:failed:remove` les supprime.
- **Tests** : le transport `async` est `in-memory://` ; `tests/Double/SentEmailRecorder` garde les emails de toutes les requêtes d'un test (`AbstractApiTestCase::sentEmails()`, `lastEmailTo()`, `tokenInEmail()`).

## En développement : Mailpit

Par défaut `MAILER_DSN=null://null` : les emails sont jetés. Pour les lire :

```bash
docker compose --profile mail up -d            # démarre aussi mailpit
echo 'MAILER_DSN=smtp://mailpit:1025' >> .env.local
```

L'interface est sur `http://localhost:${MAILPIT_UI_PORT:-15438}`. Mailpit est optionnel (profil `mail`) : sans le profil, il n'est pas démarré et ne prend aucun port.

## Fournisseur et délivrabilité (décision #90)

- **Fournisseur** : n'importe quel relais SMTP, sans paquet dédié (`MAILER_DSN=smtp://user:pass@host:587`). Recommandation : **Brevo** (société française, données dans l'UE, offre gratuite suffisante au lancement). Changer de fournisseur ne demande que de changer `MAILER_DSN`.
- **Domaine d'envoi** : un sous-domaine dédié (ex. `mail.<domaine>`), pour isoler sa réputation du domaine principal. `MAILER_FROM` utilise ce domaine.
- **DNS, à configurer chez l'hébergeur du domaine avec les valeurs données par le fournisseur** :
  - SPF : enregistrement TXT `v=spf1 include:<domaine SPF du fournisseur> ~all` ;
  - DKIM : les enregistrements (CNAME ou TXT) de signature fournis ;
  - DMARC : `_dmarc` en TXT, `v=DMARC1; p=quarantine; rua=mailto:<adresse de rapports>` une fois SPF et DKIM vérifiés (commencer par `p=none` pendant quelques jours).
- Ces réglages se font hors du dépôt ; ils restent à faire avant la mise en production.

## Gabarits et langues

- Gabarits Twig dans `templates/email/` : `layout.{html,txt}.twig`, puis un gabarit HTML et un gabarit texte par email, rangés par module (`identity/`).
- Textes dans `translations/emails.<locale>.yaml` pour `fr`, `en`, `de` et `it`. `PasswordResetTest::testEveryLanguageHasEveryText` vérifie que chaque langue a toutes les clés.
- **Langue** : `Customer::locale` (`fr` par défaut), choisie à l'inscription (`locale`, sinon l'en-tête `Accept-Language`, sinon `fr`) et modifiable par `PATCH /api/customers`. Les comptes back office reçoivent leurs emails en français (pas encore de langue sur `User`).
- **Liens** : `CUSTOMER_APP_URL` (lien profond de l'app mobile, `lockedin://app` par défaut) et `BACKOFFICE_APP_URL` (front du back office). Chemins : `/verify-email?token=…` et `/reset-password?token=…`. L'app appelle ensuite l'API avec le jeton.
- Chaque email porte l'en-tête `X-Locked-In-Email` (son type), utile pour les tests et le support.

## Emails envoyés

| Email | Déclencheur | Module |
|---|---|---|
| `verify_email` (bienvenue et confirmation de l'adresse) | inscription, `POST /api/register/resend-verification` | Identity |
| `account_exists` (lien pour choisir un nouveau mot de passe) | inscription avec une adresse qui a déjà un compte | Identity |
| `password_reset` | `POST /api/password/forgot`, `POST /api/admin/password/forgot` | Identity |
| `password_changed` | changement ou réinitialisation du mot de passe, mot de passe fixé par un admin | Identity |
| `email_changed` (envoyé à l'ancienne adresse) | changement d'email du profil | Identity |

Restent à écrire, dans le module `Booking` (#90) : confirmation de réservation avec reçu, rappel avant la fin, dépassement facturé, annulation et remboursement. Ils suivent le même modèle : un port `Domain/Port/*MailerInterface` dans le module, un adapter `Infrastructure/Mailer` qui envoie un `TemplatedEmail`.

## Plafonds

Les endpoints publics qui envoient un email sont limités par IP (voir [architecture.md](architecture.md#authentification)). En plus, une même adresse reçoit au plus 3 emails par heure de ces endpoints (`account_email_address`, `AccountEmailThrottle`) : au-delà, rien n'est envoyé mais la réponse reste la même, pour qu'on ne puisse pas s'en servir pour inonder une boîte ni pour savoir si l'adresse a un compte.
