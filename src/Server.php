<?php

declare(strict_types=1);

namespace BipSimple;

use JsonException;
use stdClass;

final class Server
{
    public const int MAX_MESSAGE_BODY_BYTES = 16 * 1024;

    private readonly string $wantUserHash;
    private readonly string $wantPassHash;

    public function __construct(
        private readonly JsonStore $store,
        private readonly Config $config,
        private readonly string $senderUiPath,
    ) {
        $this->wantUserHash = hash('sha256', $this->config->senderUser, true);
        $this->wantPassHash = hash('sha256', $this->config->senderPass, true);
    }

    public function handle(Request $request): Response
    {
        $path = $request->path;
        $method = $request->method;

        return match ($path) {
            '/' => $method === 'GET' || $method === 'HEAD'
                ? $this->handleSenderUi()
                : Response::error(405, 'method not allowed', ['Allow' => 'GET, HEAD']),

            '/healthz' => $method === 'GET' || $method === 'HEAD'
                ? $this->handleHealthz()
                : Response::error(405, 'method not allowed', ['Allow' => 'GET, HEAD']),

            '/api/me' => $method === 'GET'
                ? $this->requireBasicAuth($request, fn (): Response => $this->handleMe())
                : Response::error(405, 'method not allowed', ['Allow' => 'GET']),

            '/api/message' => match ($method) {
                'GET' => $this->requireAllowedIp($request, fn (): Response => $this->handleGetMessage()),
                'PUT', 'POST' => $this->requireBasicAuth($request, fn (): Response => $this->handleUpdateMessage($request)),
                default => Response::error(405, 'method not allowed', ['Allow' => 'GET, PUT, POST']),
            },

            default => Response::error(404, 'not found'),
        };
    }

    private function handleSenderUi(): Response
    {
        if (!is_file($this->senderUiPath) || !is_readable($this->senderUiPath)) {
            return Response::error(500, 'sender UI not found');
        }
        $html = @file_get_contents($this->senderUiPath);
        if ($html === false) {
            return Response::error(500, 'failed to read sender UI');
        }
        return Response::html(200, $html);
    }

    private function handleHealthz(): Response
    {
        return Response::json(200, ['status' => 'ok']);
    }

    private function handleMe(): Response
    {
        $current = null;
        try {
            $current = $this->store->get();
        } catch (NotFoundException) {
            $current = null;
        } catch (StoreException) {
            return Response::error(500, 'failed to read message');
        }

        return Response::json(200, [
            'username' => $this->config->senderUser,
            'message' => $current,
        ]);
    }

    private function handleGetMessage(): Response
    {
        try {
            $message = $this->store->get();
        } catch (NotFoundException) {
            return Response::error(404, 'no message yet');
        } catch (StoreException) {
            return Response::error(500, 'failed to read message');
        }

        return Response::json(200, $message);
    }

    private function handleUpdateMessage(Request $request): Response
    {
        if ($request->bodyTooLarge || strlen($request->body) > self::MAX_MESSAGE_BODY_BYTES) {
            return Response::error(400, 'invalid JSON body');
        }

        try {
            $decoded = json_decode($request->body, false, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return Response::error(400, 'invalid JSON body');
        }

        if (!$decoded instanceof stdClass) {
            return Response::error(400, 'invalid JSON body');
        }

        /** @var array<string, mixed> $input */
        $input = (array) $decoded;

        try {
            $message = Message::fromInput($input);
        } catch (ValidationException $e) {
            return Response::error(400, $e->getMessage());
        }

        try {
            $saved = $this->store->save($message);
        } catch (StoreException) {
            return Response::error(500, 'failed to save message');
        }

        return Response::json(200, $saved);
    }

    /**
     * @param callable(): Response $next
     */
    private function requireBasicAuth(Request $request, callable $next): Response
    {
        $creds = $request->basicAuth();
        $gotUser = $creds[0] ?? '';
        $gotPass = $creds[1] ?? '';

        $gotUserHash = hash('sha256', $gotUser, true);
        $gotPassHash = hash('sha256', $gotPass, true);

        $userMatch = hash_equals($this->wantUserHash, $gotUserHash);
        $passMatch = hash_equals($this->wantPassHash, $gotPassHash);

        if ($creds === null || !$userMatch || !$passMatch) {
            return Response::error(401, 'unauthorized', ['WWW-Authenticate' => 'Basic realm="bip"']);
        }

        return $next();
    }

    /**
     * @param callable(): Response $next
     */
    private function requireAllowedIp(Request $request, callable $next): Response
    {
        if (trim($this->config->allowedIp) !== '*') {
            $ip = IpMatcher::clientIp($request, $this->config->trustProxy);
            if (!IpMatcher::isAllowed($ip, $this->config->allowedIp)) {
                return Response::error(403, 'forbidden');
            }
        }

        return $next();
    }
}
