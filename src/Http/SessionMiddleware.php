<?php

declare(strict_types=1);

namespace App\Http;

use App\Config\Project;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;

final class SessionMiddleware implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $startedHere = session_status() !== PHP_SESSION_ACTIVE;
        // PHP's session warnings can include the storage path and session ID.
        if ($startedHere && !@session_start([
            'name' => Project::SESSION_COOKIE ?? session_name(),
            'use_strict_mode' => true,
            'use_only_cookies' => true,
            'use_trans_sid' => false,
            'cookie_path' => '/',
            'cookie_domain' => '',
            'cookie_lifetime' => 0,
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'cookie_secure' => $request->getUri()->getScheme() === 'https',
            'cache_limiter' => '',
        ])) {
            throw new RuntimeException('Could not start the session.');
        }

        try {
            return $handler->handle($request->withAttribute(Session::class, new Session($_SESSION)))
                ->withHeader('Cache-Control', 'no-store');
        } finally {
            if ($startedHere && !@session_write_close()) {
                throw new RuntimeException('Could not close the session.');
            }
        }
    }
}
