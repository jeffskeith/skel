<?php

declare(strict_types=1);

namespace App;

use App\Config\Settings;
use App\Http\ErrorHandler;
use DI\ContainerBuilder;
use Psr\Log\LoggerInterface;
use Slim\App;
use Slim\Factory\AppFactory as SlimAppFactory;
use Slim\Views\Twig;

final class AppFactory
{
    public static function create(?Settings $settings = null): App
    {
        $root = dirname(__DIR__);
        $settings ??= Settings::load($root);

        $builder = new ContainerBuilder();
        $builder->addDefinitions($root . '/config/container.php', [Settings::class => $settings]);
        $container = $builder->build();

        $app = SlimAppFactory::createFromContainer($container);
        $registerRoutes = require $root . '/config/routes.php';
        $registerRoutes($app);
        $app->addRoutingMiddleware();

        $logger = $container->get(LoggerInterface::class);
        $errors = $app->addErrorMiddleware($settings->isDevelopment(), true, true, $logger);
        $errors->setDefaultErrorHandler(new ErrorHandler(
            $app->getResponseFactory(),
            $container->get(Twig::class),
            $logger,
        ));

        return $app;
    }
}
