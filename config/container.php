<?php

declare(strict_types=1);

use App\Config\Project;
use App\Config\Settings;
use App\Database\PdoFactory;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;
use Psr\Log\LoggerInterface;
use Slim\Views\Twig;

use function DI\factory;

return [
    Twig::class => factory(static function (Settings $settings): Twig {
        $view = Twig::create(dirname(__DIR__) . '/templates');
        $view->getEnvironment()->addGlobal('app_name', $settings->get('APP_NAME', Project::NAME));

        return $view;
    }),
    LoggerInterface::class => factory(static fn (): Logger => new Logger('app', [
        new StreamHandler('php://stderr', Level::Error),
    ])),
    PDO::class => factory([PdoFactory::class, 'create']),
    ClientInterface::class => factory(static fn (): Client => new Client(['timeout' => 10.0])),
];
