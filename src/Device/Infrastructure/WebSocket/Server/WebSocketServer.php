<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\WebSocket\Server;

use GuzzleHttp\Psr7\HttpFactory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Ratchet\RFC6455\Handshake\RequestVerifier;
use Ratchet\RFC6455\Handshake\ServerNegotiator;
use React\EventLoop\LoopInterface;
use React\Http\HttpServer;
use React\Http\Message\Response;
use React\Socket\SocketServer;
use React\Stream\CompositeStream;
use React\Stream\ThroughStream;

/**
 * HTTP server accepting the WebSocket upgrade of the locker boards
 * (react/http for HTTP, ratchet/rfc6455 for the handshake and the frames).
 *
 * Any path is accepted for the upgrade (the firmware path is configurable).
 * A plain GET /health answers with the number of connected devices, for the
 * container health check and monitoring.
 */
final class WebSocketServer
{
    private int $nextConnectionId = 1;

    public function __construct(
        private readonly LockerHub $hub,
    ) {
    }

    public function listen(string $address, LoopInterface $loop): SocketServer
    {
        $negotiator = new ServerNegotiator(new RequestVerifier(), new HttpFactory());
        $http = new HttpServer($loop, fn (ServerRequestInterface $request): ResponseInterface => $this->handle($request, $negotiator));

        $socket = new SocketServer($address, [], $loop);
        $http->listen($socket);

        return $socket;
    }

    private function handle(ServerRequestInterface $request, ServerNegotiator $negotiator): ResponseInterface
    {
        if ($request->getHeaderLine('Upgrade') === '') {
            if ($request->getMethod() === 'GET' && $request->getUri()->getPath() === '/health') {
                return Response::json([
                    'status' => 'ok',
                    'connections' => $this->hub->connectionCount(),
                    'devices' => \count($this->hub->connectedDevices()),
                    'pendingCommands' => $this->hub->pendingCount(),
                ]);
            }

            return Response::plaintext("WebSocket endpoint for locker devices.\n")->withStatus(Response::STATUS_UPGRADE_REQUIRED);
        }

        $handshake = $negotiator->handshake($request);
        if ($handshake->getStatusCode() !== Response::STATUS_SWITCHING_PROTOCOLS) {
            return new Response($handshake->getStatusCode(), $handshake->getHeaders(), (string) $handshake->getBody(), '1.1', $handshake->getReasonPhrase());
        }

        $outgoing = new ThroughStream();
        $incoming = new ThroughStream();
        $stream = new CompositeStream($outgoing, $incoming);

        $remoteAddress = $request->getServerParams()['REMOTE_ADDR'] ?? null;
        $connection = new Rfc6455Connection(
            $this->nextConnectionId++,
            \is_string($remoteAddress) ? $remoteAddress : null,
            $outgoing,
            $incoming,
            $this->hub,
        );

        $this->hub->onOpen($connection);
        // Closed by either side: the HTTP server closes the body when the TCP connection drops.
        $stream->on('close', function () use ($connection): void {
            $this->hub->onClose($connection);
        });

        $headers = $handshake->getHeaders();
        unset($headers['X-Powered-By']);

        return new Response(Response::STATUS_SWITCHING_PROTOCOLS, $headers, $stream);
    }
}
