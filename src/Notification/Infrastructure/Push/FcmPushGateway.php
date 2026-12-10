<?php

namespace App\Notification\Infrastructure\Push;

use App\Notification\Domain\Port\PushDelivery;
use App\Notification\Domain\Port\PushGatewayInterface;
use App\Notification\Domain\Port\PushMessage;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Firebase Cloud Messaging adapter (HTTP v1 API, #93). FCM reaches Android
 * directly and iOS through APNs: the mobile app (Flutter, firebase_messaging)
 * gives an FCM token on both platforms.
 *
 * - Credentials: FCM_CREDENTIALS, the service account JSON of the Firebase
 *   project encoded in base64 (`base64 -w0 service-account.json`). Empty:
 *   push is disabled, nothing is sent (dev, tests).
 * - Authentication: OAuth 2 access token obtained with a JWT signed by the
 *   service account key (RS256), cached for 55 minutes (it lasts one hour).
 * - A token FCM no longer knows (UNREGISTERED, or rejected as invalid) is
 *   reported INVALID_TOKEN, so it is forgotten.
 */
final class FcmPushGateway implements PushGatewayInterface
{
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';
    private const DEFAULT_TOKEN_URI = 'https://oauth2.googleapis.com/token';
    private const ACCESS_TOKEN_TTL = 3300;

    /** @var array{project_id: string, client_email: string, private_key: string, token_uri: string}|null */
    private ?array $account = null;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly CacheInterface $cache,
        private readonly LoggerInterface $logger,
        #[Autowire(env: 'FCM_CREDENTIALS')]
        private readonly string $credentials,
    ) {
    }

    public function send(PushMessage $message): PushDelivery
    {
        if (trim($this->credentials) === '') {
            $this->logger->info('Push notification not sent: FCM_CREDENTIALS is empty.');

            return PushDelivery::DISABLED;
        }

        try {
            $account = $this->account();
            $response = $this->httpClient->request('POST', sprintf('https://fcm.googleapis.com/v1/projects/%s/messages:send', rawurlencode($account['project_id'])), [
                'auth_bearer' => $this->accessToken($account),
                'json' => ['message' => $this->payload($message)],
            ]);
            $status = $response->getStatusCode();
            if ($status === 200) {
                return PushDelivery::SENT;
            }

            $error = $response->toArray(false)['error'] ?? [];
        } catch (HttpClientException|\RuntimeException $e) {
            $this->logger->error('FCM unreachable: {error}', ['error' => $e->getMessage()]);

            return PushDelivery::FAILED;
        }

        if ($status === 401) {
            // Access token revoked or expired early: fetch a new one next time.
            $this->cache->delete($this->cacheKey($account));
        }

        if ($this->isInvalidToken($status, is_array($error) ? $error : [])) {
            return PushDelivery::INVALID_TOKEN;
        }

        $this->logger->error('FCM refused the notification ({status}): {error}', [
            'status' => $status,
            'error' => is_array($error) ? ($error['message'] ?? '') : '',
        ]);

        return PushDelivery::FAILED;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(PushMessage $message): array
    {
        $payload = [
            'token' => $message->token,
            'notification' => ['title' => $message->title, 'body' => $message->body],
            'android' => ['priority' => 'high', 'notification' => ['sound' => 'default']],
            'apns' => ['payload' => ['aps' => ['sound' => 'default']]],
        ];
        if ($message->data !== []) {
            $payload['data'] = array_map('strval', $message->data);
        }

        return $payload;
    }

    /**
     * @param array<mixed> $error
     */
    private function isInvalidToken(int $status, array $error): bool
    {
        $codes = [];
        foreach (is_array($error['details'] ?? null) ? $error['details'] : [] as $detail) {
            if (is_array($detail) && isset($detail['errorCode']) && is_string($detail['errorCode'])) {
                $codes[] = $detail['errorCode'];
            }
        }

        if ($status === 404 || in_array('UNREGISTERED', $codes, true)) {
            return true;
        }

        // INVALID_ARGUMENT is also used for a malformed message: only a token
        // error means the token must be forgotten.
        $text = is_string($error['message'] ?? null) ? strtolower($error['message']) : '';

        return $status === 400 && in_array('INVALID_ARGUMENT', $codes, true) && str_contains($text, 'registration token');
    }

    /**
     * @param array{project_id: string, client_email: string, private_key: string, token_uri: string} $account
     */
    private function accessToken(array $account): string
    {
        return $this->cache->get($this->cacheKey($account), function (ItemInterface $item) use ($account): string {
            $item->expiresAfter(self::ACCESS_TOKEN_TTL);

            $response = $this->httpClient->request('POST', $account['token_uri'], [
                'body' => [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => $this->signedAssertion($account),
                ],
            ]);
            $token = $response->toArray()['access_token'] ?? null;

            return is_string($token) && $token !== '' ? $token : throw new \RuntimeException('FCM: no access token in the OAuth response.');
        });
    }

    /**
     * @param array{project_id: string, client_email: string, private_key: string, token_uri: string} $account
     */
    private function signedAssertion(array $account): string
    {
        $now = time();
        $segments = [
            self::base64Url((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT'])),
            self::base64Url((string) json_encode([
                'iss' => $account['client_email'],
                'scope' => self::SCOPE,
                'aud' => $account['token_uri'],
                'iat' => $now,
                'exp' => $now + 3600,
            ])),
        ];

        $key = openssl_pkey_get_private($account['private_key']);
        if ($key === false || !openssl_sign(implode('.', $segments), $signature, $key, \OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('FCM: the service account private key cannot sign.');
        }
        $segments[] = self::base64Url($signature);

        return implode('.', $segments);
    }

    /**
     * @return array{project_id: string, client_email: string, private_key: string, token_uri: string}
     */
    private function account(): array
    {
        if ($this->account !== null) {
            return $this->account;
        }

        $decoded = json_decode((string) base64_decode(trim($this->credentials), true), true);
        if (!is_array($decoded)) {
            throw new \RuntimeException('FCM_CREDENTIALS is not a base64-encoded JSON service account.');
        }
        foreach (['project_id', 'client_email', 'private_key'] as $field) {
            if (!isset($decoded[$field]) || !is_string($decoded[$field]) || $decoded[$field] === '') {
                throw new \RuntimeException(sprintf('FCM_CREDENTIALS has no "%s".', $field));
            }
        }

        return $this->account = [
            'project_id' => $decoded['project_id'],
            'client_email' => $decoded['client_email'],
            'private_key' => $decoded['private_key'],
            'token_uri' => is_string($decoded['token_uri'] ?? null) ? $decoded['token_uri'] : self::DEFAULT_TOKEN_URI,
        ];
    }

    /**
     * @param array{client_email: string} $account
     */
    private function cacheKey(array $account): string
    {
        return 'fcm_access_token_'.hash('sha256', $account['client_email']);
    }

    private static function base64Url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
