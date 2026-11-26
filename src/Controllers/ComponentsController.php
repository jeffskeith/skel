<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\CsrfMiddleware;
use App\Http\Session;
use App\Ui\Flash;
use App\Ui\Form;
use App\Ui\TableQuery;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Exception\HttpNotFoundException;
use Slim\Views\Twig;

final readonly class ComponentsController
{
    public const PATH = '/components';

    private const ROWS_KEY = 'skel.components.rows';
    private const NEXT_ID_KEY = 'skel.components.next_id';
    private const COLUMNS = ['id' => 'ID', 'name' => 'Name', 'status' => 'Status'];
    private const STATUSES = ['ready' => 'Ready', 'draft' => 'Draft', 'archived' => 'Archived'];
    private const SAMPLES = [
        ['id' => 1, 'name' => 'Atlas', 'status' => 'ready'],
        ['id' => 2, 'name' => 'Beacon', 'status' => 'draft'],
        ['id' => 3, 'name' => 'Cedar', 'status' => 'archived'],
        ['id' => 4, 'name' => 'Delta', 'status' => 'ready'],
        ['id' => 5, 'name' => 'Ember', 'status' => 'draft'],
        ['id' => 6, 'name' => 'Fern', 'status' => 'ready'],
        ['id' => 7, 'name' => 'Grove', 'status' => 'draft'],
        ['id' => 8, 'name' => 'Harbor', 'status' => 'archived'],
        ['id' => 9, 'name' => 'Iris', 'status' => 'ready'],
        ['id' => 10, 'name' => 'Juniper', 'status' => 'draft'],
        ['id' => 11, 'name' => 'Kite', 'status' => 'ready'],
        ['id' => 12, 'name' => 'Lumen', 'status' => 'archived'],
    ];

    public function __construct(private Twig $view)
    {
    }

    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return $this->renderListing($request, $response, new Form([]));
    }

    public function create(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $form = new Form((array) $request->getParsedBody());
        $form->requiredText('name', 60);
        $form->choice('status', array_keys(self::STATUSES));
        if ($form->errors() !== []) {
            return $this->renderListing($request, $response->withStatus(422), $form);
        }

        $session = $request->getAttribute(Session::class);
        $rows = $session->get(self::ROWS_KEY, self::SAMPLES);
        $id = $session->get(self::NEXT_ID_KEY, count(self::SAMPLES) + 1);
        $rows[] = ['id' => $id, 'name' => $form->value('name'), 'status' => $form->value('status')];
        $session->set(self::ROWS_KEY, $rows);
        $session->set(self::NEXT_ID_KEY, $id + 1);
        (new Flash($session))->add('success', 'Sample record added.');

        return $response->withStatus(303)->withHeader('Location', self::PATH . '?sort=id&dir=desc');
    }

    public function confirmRemove(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $session = $request->getAttribute(Session::class);
        $rows = $session->get(self::ROWS_KEY, self::SAMPLES);
        $row = $rows[$this->findIndex($rows, (int) $args['id'], $request)];

        return $this->view->render($response->withHeader('Content-Type', 'text/html; charset=utf-8'), 'components/confirm-demo.twig', [
            'csrf_token' => $request->getAttribute(CsrfMiddleware::class),
            'components_path' => self::PATH,
            'row' => $row,
        ]);
    }

    public function remove(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $session = $request->getAttribute(Session::class);
        $rows = $session->get(self::ROWS_KEY, self::SAMPLES);
        array_splice($rows, $this->findIndex($rows, (int) $args['id'], $request), 1);
        $session->set(self::ROWS_KEY, $rows);
        (new Flash($session))->add('success', 'Sample record removed.');

        return $response->withStatus(303)->withHeader('Location', self::PATH);
    }

    private function findIndex(array $rows, int $id, ServerRequestInterface $request): int
    {
        $index = array_search($id, array_column($rows, 'id'), true);
        if ($index === false) {
            throw new HttpNotFoundException($request);
        }

        return $index;
    }

    private function renderListing(ServerRequestInterface $request, ResponseInterface $response, Form $form): ResponseInterface
    {
        $session = $request->getAttribute(Session::class);
        $query = TableQuery::fromQuery($request->getQueryParams(), array_keys(self::COLUMNS), [
            'status' => array_keys(self::STATUSES),
        ]);
        $status = $query->filters['status'];
        $rows = array_filter(
            $session->get(self::ROWS_KEY, self::SAMPLES),
            static fn (array $row): bool => ($status === '' || $row['status'] === $status)
                && ($query->search === '' || mb_stripos($row['name'], $query->search) !== false
                    || str_contains((string) $row['id'], $query->search)),
        );
        usort($rows, static function (array $left, array $right) use ($query): int {
            $column = $query->sort;
            $comparison = $column === 'id'
                ? $left['id'] <=> $right['id']
                : strnatcasecmp($left[$column], $right[$column]);

            return ($query->direction === 'desc' ? -$comparison : $comparison) ?: ($left['id'] <=> $right['id']);
        });

        $page = $query->paginate(count($rows), 5);
        $errors = $form->errors();

        return $this->view->render($response->withHeader('Content-Type', 'text/html; charset=utf-8'), 'components/demo.twig', [
            'components_path' => self::PATH,
            'columns' => self::COLUMNS,
            'statuses' => self::STATUSES,
            'rows' => array_slice($rows, $page->offset, $page->limit),
            'query' => $query,
            'page' => $page,
            'csrf_token' => $request->getAttribute(CsrfMiddleware::class),
            'flash_messages' => (new Flash($session))->consume(),
            'name_field' => [
                'name' => 'name', 'label' => 'Name', 'value' => $form->value('name'), 'required' => true,
                'maxlength' => 60, 'help' => 'Use up to 60 characters.', 'error' => $errors['name'] ?? null,
            ],
            'status_field' => [
                'name' => 'status', 'label' => 'Status', 'value' => $form->value('status'), 'required' => true,
                'options' => ['' => 'Select status', ...self::STATUSES], 'error' => $errors['status'] ?? null,
            ],
        ]);
    }
}
