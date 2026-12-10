# Emails transactionnels

Mis en place par #90 (socle et emails du compte, puis emails des réservations), utilisé par #62, #63, #64 et #76. Les notifications push sont décrites dans [notifications.md](notifications.md).

## Envoi

- **Symfony Mailer**, configuré par `MAILER_DSN`. L'expéditeur de tous les emails est `MAILER_FROM` (`config/packages/mailer.yaml`).
- **Asynchrone** : `SendEmailMessage` est routé vers le transport Messenger `async` (`config/packages/messenger.yaml`), stocké en base (table `messenger_messages`). Une requête HTTP n'attend jamais le serveur SMTP.
- **Worker** : `php bin/console messenger:consume async`. En dev, le service `messenger-worker` de `compose.yml` le lance et Docker le relance (il s'arrête de lui-même après une heure ou 128 Mo, pour repartir propre). En production, c'est le service `worker` de `compose.prod.yml` (`restart: unless-stopped`), recréé avec la nouvelle image à chaque `make prod-up` (voir [deployment.md](deployment.md)).
- **Relance et file d'échec** : 3 nouvelles tentatives (après 1, 2 puis 4 secondes), puis le message part dans la file `failed`. `messenger:failed:show` liste les échecs, `messenger:failed:retry` les renvoie, `messenger:failed:remove` les supprime.
- **Tests** : le transport `async` est `in-memory://` ; `tests/Double/SentEmailRecorder` garde les emails de toutes les requêtes d'un test (`AbstractApiTestCase::sentEmails()`, `lastEmailTo()`, `tokenInEmail()`).

## En développement : Mailpit

Par défaut `MAILER_DSN=null://null` : les emails sont jetés. Pour les lire :

```bash
docker compose --profile mail up -d            # démarre aussi mailpit
echo 'MAILER_DSN=smtp://mailpit:1025' >> .env.local
docker compose restart messenger-worker        # le worker relit .env.local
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

- Gabarits Twig dans `templates/email/` : `layout.{html,txt}.twig`, puis un gabarit HTML et un gabarit texte par email, rangés par module (`identity/`, `booking/`). Les emails des réservations partagent le récapitulatif `booking/_details.{html,txt}.twig`.
- Textes dans `translations/emails.<locale>.yaml` pour `fr`, `en`, `de` et `it`. `PasswordResetTest::testEveryLanguageHasEveryText` vérifie que chaque langue a toutes les clés ; `BookingNotificationTest::testEveryEmailRendersInEveryLanguage` rend chaque email des réservations dans chaque langue.
- **Dates et montants** (emails des réservations) : formatés dans la langue du client (`IntlDateFormatter`, `NumberFormatter`), dates dans le fuseau `APP_TIMEZONE` (`Europe/Paris` par défaut ; la base stocke l'UTC). Le contexte du gabarit ne contient que des scalaires (`ReservationPresenter`) : le message mis en file ne transporte aucune entité.
- **Langue** : `Customer::locale` (`fr` par défaut), choisie à l'inscription (`locale`, sinon l'en-tête `Accept-Language`, sinon `fr`) et modifiable par `PATCH /api/customers`. Les comptes back office reçoivent leurs emails en français (pas encore de langue sur `User`).
- **Liens** : `CUSTOMER_APP_URL` (lien profond de l'app mobile, `lockedin://app` par défaut) et `BACKOFFICE_APP_URL` (front du back office). Chemins : `/verify-email?token=…`, `/reset-password?token=…`, `/confirm-email-change?token=…` et `/reservations/{id}` (emails des réservations). L'app appelle ensuite l'API avec le jeton.
- Chaque email porte l'en-tête `X-Locked-In-Email` (son type), utile pour les tests et le support ; ceux des réservations portent aussi `X-Locked-In-Reservation` (`RES-{id}`).

## Emails envoyés

| Email | Déclencheur | Module |
|---|---|---|
| `verify_email` (bienvenue et confirmation de l'adresse) | inscription, `POST /api/register/resend-verification`, changement d'email par un admin | Identity |
| `account_exists` (lien pour choisir un nouveau mot de passe) | inscription avec une adresse qui a déjà un compte | Identity |
| `password_reset` | `POST /api/password/forgot`, `POST /api/admin/password/forgot` | Identity |
| `password_changed` | changement ou réinitialisation du mot de passe, mot de passe fixé par un admin | Identity |
| `confirm_email_change` (envoyé à la nouvelle adresse, lien de confirmation) | `PATCH /api/customers` avec un nouvel email | Identity |
| `email_changed` (envoyé à l'ancienne adresse) | changement d'email confirmé, ou fait par un admin | Identity |
| `reservation_confirmed` (confirmation avec reçu : casier, adresse, créneau, montant payé, politique d'annulation, prix du dépassement) | premier paiement réussi (webhook `payment_intent.succeeded`, ou paiement constaté par l'expiration) ; jamais renvoyé sur un événement rejoué | Booking |
| `reservation_ending_soon` (rappel avant la fin, avec le prix du dépassement) | 15 minutes avant la fin d'une réservation `ACTIVE` (`app:reservations:send-reminders`) | Booking |
| `overtime_charged` (dépassement facturé : durée, montant, débité, en cours ou à régler dans l'app) | clôture avec dépassement, par le client ou automatique | Booking |
| `reservation_cancelled` (annulation et remboursement : remboursé, en cours, non remboursable car commencée, échec signalé au support, ou rien à rembourser) | `POST /api/reservations/{id}/cancel`, `POST /api/admin/reservations/{id}/cancel`, recours `refund` d'un incident | Booking |
| `reservation_refunded` (remboursement total ou partiel, montant) | `POST /api/admin/reservations/{id}/refund`, résolution d'incident `refunded` sur une réservation déjà ouverte | Booking |
| `incident_resolved` (résolution de l'incident, note du support) | `POST /api/admin/incidents/{id}/resolve`, recours en libre-service | Booking |
| `incident_reported` (alerte, en français, aux comptes back office de la société et à `SUPPORT_EMAIL`, avec le diagnostic et un lien vers le back office) | `POST /api/reservations/{id}/incidents` | Booking |
| `late_payment_refunded` (remboursement d'un paiement arrivé après l'annulation ou l'expiration) | webhook, remboursement automatique réussi ou en cours | Booking |
| `invoice_issued` (facture, PDF en pièce jointe) | facture émise : paiement de la réservation ou du dépassement (webhook ou `app:invoices:sync`), renvoi par le back office (`POST /api/admin/invoices/{id}/send`) | Payment |
| `credit_note_issued` (avoir, PDF en pièce jointe) | remboursement réussi | Payment |

Les emails des réservations suivent le modèle d'`Identity` : port `Booking/Domain/Port/BookingMailerInterface`, adapter `Booking/Infrastructure/Mailer/BookingMailer`. Ils sont demandés par `Booking/Application/Notification/ReservationNotifier`, appelé par les cas d'usage une fois le changement enregistré :

- un échec d'envoi est journalisé et ne fait jamais échouer l'opération (webhook, annulation, tâche planifiée) ;
- un client anonymisé ne reçoit rien ;
- ces emails sont transactionnels : ils sont toujours envoyés, les préférences de notification ne concernent que le push.

Les emails des factures (#91) suivent le même modèle : port `Payment/Domain/Port/InvoiceMailerInterface`, adapter `Payment/Infrastructure/Mailer/InvoiceMailer`. Le corps est dans la langue du client ; le PDF joint est toujours en français (document comptable). Un envoi raté est retenté par `app:invoices:sync` (`emailedAt` vide). Voir [invoicing.md](invoicing.md).

## Plafonds

Les endpoints publics qui envoient un email sont limités par IP (voir [architecture.md](architecture.md#authentification)). En plus, une même adresse reçoit au plus 3 emails par heure de ces endpoints et des liens de changement d'email (`account_email_address`, `AccountEmailThrottle`) : au-delà, rien n'est envoyé mais la réponse reste la même, pour qu'on ne puisse pas s'en servir pour inonder une boîte ni pour savoir si l'adresse a un compte.
