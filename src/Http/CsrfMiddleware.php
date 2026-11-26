<?php

declare(strict_types=1);

namespace App\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Exception\HttpForbiddenException;

final class CsrfMiddleware implements MiddlewareInterface
{
    public const FIELD = '_csrf';
    private const SESSION_KEY = 'skel.csrf';

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $session = $request->getAttribute(Session::class);
        $token = $session->get(self::SESSION_KEY);
        if (!in_array($request->getMethod(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            $body = $request->getParsedBody();
            $submitted = is_array($body) ? ($body[self::FIELD] ?? null) : null;
            if (!is_string($submitted) || !is_string($token) || !hash_equals($token, $submitted)) {
                throw new HttpForbiddenException($request);
            }
        }

        if ($token === null) {
            $token = bin2hex(random_bytes(32));
            $session->set(self::SESSION_KEY, $token);
        }

        return $handler->handle($request->withAttribute(self::class, $token));
    }
}
