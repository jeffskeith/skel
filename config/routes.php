<?php

declare(strict_types=1);

use App\Controllers\ComponentsController;
use App\Controllers\HomeController;
use App\Http\CsrfMiddleware;
use App\Http\SessionMiddleware;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\App;
use Slim\Interfaces\RouteCollectorProxyInterface;
use Slim\Middleware\BodyParsingMiddleware;

return static function (App $app): void {
    $app->get('/', HomeController::class)->setName('home');

    $app->get('/health', function (ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $response->getBody()->write('{"status":"ok"}');

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Cache-Control', 'no-store');
    })->setName('health');

    $app->group(ComponentsController::PATH, function (RouteCollectorProxyInterface $group): void {
        $group->get('', [ComponentsController::class, 'index']);
        $group->post('', [ComponentsController::class, 'create']);
        $group->get('/{id:[1-9][0-9]*}/remove', [ComponentsController::class, 'confirmRemove']);
        $group->post('/{id:[1-9][0-9]*}/remove', [ComponentsController::class, 'remove']);
    })->add(CsrfMiddleware::class)
        ->add(new BodyParsingMiddleware())
        ->add(SessionMiddleware::class);
};
