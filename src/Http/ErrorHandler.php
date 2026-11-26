<?php

declare(strict_types=1);

namespace App\Http;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Slim\Exception\HttpException;
use Slim\Exception\HttpMethodNotAllowedException;
use Slim\Interfaces\ErrorHandlerInterface;
use Slim\Views\Twig;
use Throwable;

final readonly class ErrorHandler implements ErrorHandlerInterface
{
    public function __construct(
        private ResponseFactoryInterface $responses,
        private Twig $view,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(
        ServerRequestInterface $request,
        Throwable $exception,
        bool $displayErrorDetails,
        bool $logErrors,
        bool $logErrorDetails,
    ): ResponseInterface {
        $status = $exception instanceof HttpException ? $exception->getCode() : 500;
        $response = $this->responses->createResponse($status)
            ->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withHeader('Cache-Control', 'no-store');

        if ($exception instanceof HttpMethodNotAllowedException) {
            $response = $response->withHeader('Allow', implode(', ', $exception->getAllowedMethods()));
        }

        // Keep exception messages, trace arguments and request data out of logs and error pages.
        $details = [
            'type' => get_debug_type($exception),
            'file' => basename($exception->getFile()),
            'line' => $exception->getLine(),
        ];

        if ($status >= 500 && $logErrors) {
            $this->logger->error('Application request failed.', $logErrorDetails ? $details : []);
        }

        return $this->view->render($response, 'error.twig', [
            'heading' => $status . ' ' . $response->getReasonPhrase(),
            'details' => $displayErrorDetails && $status >= 500 ? $details : null,
        ]);
    }
}
