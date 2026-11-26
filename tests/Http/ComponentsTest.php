<?php

declare(strict_types=1);

namespace Tests\Http;

use App\AppFactory;
use App\Config\Settings;
use App\Http\Session;
use App\Http\SessionMiddleware;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;

final class ComponentsTest extends TestCase
{
    private App $app;

    protected function setUp(): void
    {
        $this->app = $this->createApp();
    }

    public function testListingSortsDataAndIdAndDoesNotExposeAnActionSort(): void
    {
        $response = $this->request('GET', '/components?sort=name&dir=desc&page=2');
        $html = (string) $response->getBody();

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('6–10 of 12', $html);
        self::assertStringContainsString('aria-sort="descending"', $html);
        self::assertStringContainsString('sort=name&amp;dir=asc&amp;page=1', $html);
        self::assertStringContainsString('sort=id&amp;dir=asc&amp;page=1', $html);
        self::assertStringContainsString('sort=status&amp;dir=asc&amp;page=1', $html);
        self::assertStringNotContainsString('sort=actions', $html);
        self::assertStringContainsString('>Actions</th>', $html);
        self::assertSame(['Grove', 'Fern', 'Ember', 'Delta', 'Cedar'], $this->listedNames($html));

        $byId = (string) $this->request('GET', '/components?sort=id&dir=desc')->getBody();
        self::assertSame(['Lumen', 'Kite', 'Juniper', 'Iris', 'Harbor'], $this->listedNames($byId));
        $byStatus = (string) $this->request('GET', '/components?sort=status')->getBody();
        self::assertSame(['Cedar', 'Harbor', 'Lumen', 'Beacon', 'Ember'], $this->listedNames($byStatus));
    }

    public function testSearchCombinesWithFiltersAndRendersAnEmptyState(): void
    {
        $html = (string) $this->request('GET', '/components?q=e&status=ready&sort=name&dir=asc')->getBody();
        self::assertSame(['Delta', 'Fern', 'Kite'], $this->listedNames($html));
        self::assertStringContainsString('value="ready" selected', $html);
        self::assertStringContainsString('q=e&amp;status=ready&amp;sort=name&amp;dir=desc&amp;page=1', $html);

        $html = (string) $this->request('GET', '/components?q=Atlas&status=archived')->getBody();
        self::assertStringContainsString('No matching records', $html);
        self::assertStringContainsString('Clear filters', $html);
        self::assertSame([], $this->listedNames($html));
    }

    public function testValidSubmissionRedirectsEscapesUserInputAndShowsFlashOnce(): void
    {
        $token = $this->token($this->request('GET', '/components'));
        $response = $this->request('POST', '/components', ['_csrf' => $token, 'name' => '<b>Sample</b>', 'status' => 'ready']);

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        $location = $response->getHeaderLine('Location');
        $html = (string) $this->request('GET', $location)->getBody();
        self::assertStringContainsString('Sample record added.', $html);
        self::assertStringContainsString('&lt;b&gt;Sample&lt;/b&gt;', $html);
        self::assertStringNotContainsString('<b>Sample</b>', $html);
        self::assertStringNotContainsString('Sample record added.', (string) $this->request('GET', $location)->getBody());
    }

    public function testInvalidSubmissionKeepsValuesAndAssociatesErrorsWithTheField(): void
    {
        $token = $this->token($this->request('GET', '/components'));
        $response = $this->request('POST', '/components?status=ready', [
            '_csrf' => $token, 'name' => 'Keep this name', 'status' => ['ready'],
        ]);
        $html = (string) $response->getBody();

        self::assertSame(422, $response->getStatusCode());
        self::assertStringContainsString('value="Keep this name"', $html);
        self::assertStringContainsString('aria-invalid="true" aria-describedby="record-status-error"', $html);
        self::assertStringContainsString('Choose an available option.', $html);
        self::assertStringContainsString('1–5 of 5', $html);
        self::assertNotContains('Keep this name', $this->listedNames($html));
    }

    public function testMissingInvalidAndCrossSessionTokensDoNotMutateRecords(): void
    {
        $token = $this->token($this->request('GET', '/components'));
        $otherApp = $this->createApp();
        $this->token($this->request('GET', '/components', app: $otherApp));

        self::assertSame(403, $this->request('POST', '/components/1/remove')->getStatusCode());
        self::assertSame(403, $this->request('POST', '/components/1/remove', ['_csrf' => [$token]])->getStatusCode());
        self::assertSame(403, $this->request('POST', '/components/1/remove', ['_csrf' => $token], $otherApp)->getStatusCode());
        self::assertSame(403, $this->request('POST', "/components/1/remove?_csrf={$token}")->getStatusCode());
        self::assertSame(200, $this->request('GET', '/components/1/remove')->getStatusCode());
    }

    public function testConfirmationLinksAndFallbackPageOnlyRemoveOnValidPost(): void
    {
        $listing = $this->request('GET', '/components');
        $token = $this->token($listing);
        $html = (string) $listing->getBody();
        self::assertStringContainsString('href="/components/1/remove" data-confirm-dialog="remove-record"', $html);
        self::assertStringContainsString('<dialog id="remove-record"', $html);

        $confirmation = $this->request('GET', '/components/1/remove');
        self::assertSame(200, $confirmation->getStatusCode());
        self::assertStringContainsString('Remove Atlas?', (string) $confirmation->getBody());
        self::assertSame($token, $this->token($confirmation));
        self::assertContains('Atlas', $this->listedNames((string) $this->request('GET', '/components')->getBody()));

        $response = $this->request('POST', '/components/1/remove', ['_csrf' => $token]);
        self::assertSame(303, $response->getStatusCode());
        $html = (string) $this->request('GET', '/components')->getBody();
        self::assertNotContains('Atlas', $this->listedNames($html));
        self::assertStringContainsString('Sample record removed.', $html);
        self::assertSame(404, $this->request('POST', '/components/1/remove', ['_csrf' => $token])->getStatusCode());
    }

    private function createApp(): App
    {
        $app = AppFactory::create(Settings::load(__DIR__));
        $app->getContainer()->set(SessionMiddleware::class, new class implements MiddlewareInterface {
            private array $state = [];

            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                return $handler->handle($request->withAttribute(Session::class, new Session($this->state)))
                    ->withHeader('Cache-Control', 'no-store');
            }
        });

        return $app;
    }

    private function request(string $method, string $path, array $form = [], ?App $app = null): ResponseInterface
    {
        $request = (new ServerRequestFactory())->createServerRequest($method, $path);
        parse_str($request->getUri()->getQuery(), $query);
        if ($form !== []) {
            $request = $request->withHeader('Content-Type', 'application/x-www-form-urlencoded');
            $request->getBody()->write(http_build_query($form));
            $request->getBody()->rewind();
        }

        return ($app ?? $this->app)->handle($request->withQueryParams($query));
    }

    private function token(ResponseInterface $response): string
    {
        self::assertSame(1, preg_match('/name="_csrf" value="([a-f0-9]{64})"/', (string) $response->getBody(), $matches));

        return $matches[1];
    }

    private function listedNames(string $html): array
    {
        preg_match_all('/data-confirm-item="([^"]*)"/', $html, $matches);

        return $matches[1];
    }
}
