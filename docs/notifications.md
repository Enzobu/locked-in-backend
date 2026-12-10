# Notifications push

Mises en place par #93. Les emails sont décrits dans [emails.md](emails.md).

## Fournisseur : Firebase Cloud Messaging (décision #93)

- L'application mobile est en Flutter et prévoit `firebase_messaging` (Enzobu/locked-in-mobile#75) : elle obtient un **jeton FCM** sur Android comme sur iOS (FCM passe par APNs pour iOS). Le backend n'a donc qu'un fournisseur, FCM, appelé par son **API HTTP v1**, sans SDK (`Notification/Infrastructure/Push/FcmPushGateway`, Symfony HttpClient).
- **Identifiants** : `FCM_CREDENTIALS`, le JSON du compte de service du projet Firebase encodé en base64 (`base64 -w0 service-account.json`). Vide (dev, tests) : aucun envoi, la tentative est journalisée en `info`.
- **Authentification** : jeton OAuth 2 obtenu avec un JWT signé par la clé du compte de service (RS256), gardé 55 minutes en cache (`cache.app`).
- La configuration iOS (clé APNs) se fait dans la console Firebase, hors du dépôt.

## Jetons des appareils

| Endpoint | Effet |
|---|---|
| `POST /api/push-devices` `{"token": "…", "platform": "android" \| "ios"}` | Enregistre le jeton de l'appareil pour le client connecté (201). Idempotent : à appeler à chaque lancement et quand FCM renouvelle le jeton. Un jeton déjà connu pour un autre compte passe au client connecté (même téléphone, autre compte). |
| `DELETE /api/push-devices/{token}` | Oublie le jeton (204), à appeler avant la déconnexion. Idempotent ; un jeton d'un autre client n'est pas touché. |

Un jeton est aussi oublié quand FCM le déclare invalide (`UNREGISTERED`, jeton refusé) et quand le compte est anonymisé (`AnonymizeCustomer`, suppression du compte ou purge).

## Préférences

`GET /api/notification-preferences` et `PATCH /api/notification-preferences` (`application/merge-patch+json` ou `application/json`, champ absent ou `null` : inchangé).

| Champ | Notifications | Défaut |
|---|---|---|
| `reservationReminders` | rappels de fin : 15 minutes avant, à la fin, dépassement en cours | `true` |
| `reservationUpdates` | paiement confirmé, annulation et remboursement | `true` |

Seul le push est concerné : les emails (reçu, rappel, dépassement, annulation) sont transactionnels et toujours envoyés.

## Notifications envoyées

| `data.type` | Déclencheur | Catégorie | Email associé |
|---|---|---|---|
| `reservation.confirmed` | premier paiement réussi | `reservation_updates` | `reservation_confirmed` |
| `reservation.cancelled` | annulation par le client ou le back office | `reservation_updates` | `reservation_cancelled` |
| `reservation.incident_resolved` | incident résolu (`data.incidentId` en plus) | `reservation_updates` | `incident_resolved` |
| `reservation.ending_soon` | 15 minutes avant `endsAt` | `reservation_reminders` | `reservation_ending_soon` |
| `reservation.ended` | à `endsAt` : la tolérance de 5 minutes commence | `reservation_reminders` | - |
| `reservation.overtime` | à `endsAt` + 5 minutes : le dépassement est facturé | `reservation_reminders` | - |

- Chaque notification a un titre et un texte dans la langue du client (`translations/push.<locale>.yaml`), et un `data` lu par l'app : `type`, `reservationId`, `category`.
- **Rappels** : seulement pour une réservation `ACTIVE` (casier ouvert), la seule qui peut dépasser. La commande `app:reservations:send-reminders` tourne chaque minute (`ReservationMaintenanceSchedule`). Le dernier rappel envoyé est gardé sur la réservation (`lastReminder`) : un rappel n'est jamais envoyé deux fois. Après un arrêt du planificateur, seul le dernier rappel dû est envoyé (pas de rafale de rappels périmés).

## Envoi

- `SendPushNotification` vérifie la préférence et la présence d'un appareil, puis met en file un `PushNotificationMessage` (Messenger, transport `async`, même worker que les emails).
- `DeliverPushNotification` (worker) envoie à chaque appareil du client.
- **Pas de relance** : un échec de FCM est journalisé (`warning`) et la notification est perdue. Une notification arrive trop tard pour être utile, et une relance renverrait la notification aux appareils qui l'ont déjà reçue. Ce qui ne doit pas être manqué passe aussi par email.
- Une notification ne fait jamais échouer l'opération qui la déclenche (voir `ReservationNotifier`).

## Tests

- `tests/Double/Notification/InMemoryPushGateway` remplace FCM dans les tests unitaires ; en test, le transport `async` est en mémoire et les notifications mises en file y sont lues (`BookingNotificationTest`).
- `FcmPushGatewayTest` vérifie la signature du JWT, l'appel HTTP v1, le cache du jeton d'accès et le traitement des erreurs.
