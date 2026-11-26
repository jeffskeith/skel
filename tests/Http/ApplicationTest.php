<?php

declare(strict_types=1);

namespace Tests\Http;

use App\AppFactory;
use App\Config\Project;
use App\Config\Settings;
use LogicException;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Slim\Psr7\Factory\ServerRequestFactory;

final class ApplicationTest extends TestCase
{
    public function testHomeRendersApplicationLayout(): void
    {
        self::assertSame('testing', getenv('APP_ENV'));
        $settings = Settings::load(__DIR__);
        $request = (new ServerRequestFactory())->createServerRequest('GET', '/');
        $response = AppFactory::create($settings)->handle($request);
        $appName = htmlspecialchars($settings->get('APP_NAME', Project::NAME), ENT_QUOTES, 'UTF-8');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('text/html; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertStringContainsString("<title>Home · {$appName}</title>", (string) $response->getBody());
        self::assertStringContainsString('Your application is running', (string) $response->getBody());
        self::assertStringContainsString('href="/css/app.css"', (string) $response->getBody());
    }

    public function testHealthReturnsUncachedJson(): void
    {
        $request = (new ServerRequestFactory())->createServerRequest('GET', '/health');
        $response = AppFactory::create(Settings::load(__DIR__))->handle($request);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame(['status' => 'ok'], json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR));
    }

    public function testUnknownRouteReturns404(): void
    {
        $request = (new ServerRequestFactory())->createServerRequest('GET', '/missing');
        $response = AppFactory::create(Settings::load(__DIR__))->handle($request);

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('text/html; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertStringContainsString('404 Not Found', (string) $response->getBody());
    }

    public function testUnsupportedMethodReturns405WithAllowHeader(): void
    {
        $request = (new ServerRequestFactory())->createServerRequest('POST', '/health');
        $response = AppFactory::create(Settings::load(__DIR__))->handle($request);

        self::assertSame(405, $response->getStatusCode());
        self::assertSame('text/html; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame('GET', $response->getHeaderLine('Allow'));
        self::assertStringContainsString('405 Method Not Allowed', (string) $response->getBody());
    }

    #[DataProvider('errorModes')]
    public function testUnexpectedFailureReturns500AndKeepsSensitiveDataOutOfResponseAndLog(
        string $mode,
        bool $showsDiagnostics,
    ): void {
        $app = AppFactory::create(Settings::load(__DIR__, $mode));
        $app->post('/failure', function (): never {
            throw new RuntimeException('fixture-exception-secret', 0, new LogicException('fixture-cause-secret'));
        });

        $logger = $app->getContainer()->get(LoggerInterface::class);
        self::assertInstanceOf(Logger::class, $logger);

        $logStream = fopen('php://memory', 'w+b');
        self::assertIsResource($logStream);
        $logger->setHandlers([new StreamHandler($logStream, Level::Error)]);

        try {
            $request = (new ServerRequestFactory())->createServerRequest('POST', '/failure?key=fixture-query-secret')
                ->withHeader('Authorization', 'Bearer fixture-header-secret')
                ->withCookieParams(['session' => 'fixture-cookie-secret'])
                ->withParsedBody(['password' => 'fixture-body-secret']);
            $response = $app->handle($request);
            rewind($logStream);
            $log = stream_get_contents($logStream);
        } finally {
            fclose($logStream);
        }

        $body = (string) $response->getBody();
        self::assertSame(500, $response->getStatusCode());
        self::assertSame('text/html; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertStringContainsString('500 Internal Server Error', $body);
        self::assertSame($showsDiagnostics, preg_match('/RuntimeException at ApplicationTest\.php:\d+/', $body) === 1);
        self::assertMatchesRegularExpression(
            '/app\.ERROR: Application request failed\. \{"type":"RuntimeException","file":"ApplicationTest\.php","line":\d+\}/',
            $log,
        );

        $output = $body . json_encode($response->getHeaders(), JSON_THROW_ON_ERROR) . $log;
        foreach (['exception', 'cause', 'query', 'header', 'cookie', 'body'] as $source) {
            self::assertStringNotContainsString("fixture-{$source}-secret", $output);
        }
        self::assertStringNotContainsString(__FILE__, $output);
        self::assertStringNotContainsStringIgnoringCase('stack trace', $output);
    }

    public static function errorModes(): array
    {
        return [
            'production' => ['production', false],
            'testing' => ['testing', false],
            'development' => ['development', true],
        ];
    }
}
