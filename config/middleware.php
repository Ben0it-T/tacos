<?php
declare(strict_types=1);

use App\Middleware\CSPMiddleware;
use App\Middleware\PermissionMiddleware;
use App\Middleware\SessionMiddleware;
use App\Middleware\TwigCsrfMiddleware;

use Psr\Log\LoggerInterface;

use Slim\App;
use Slim\Csrf\Guard;
use Slim\Exception\HttpMethodNotAllowedException;
use Slim\Exception\HttpNotFoundException;
use Slim\Handlers\ErrorHandler;
use Slim\Psr7\Response;
use Slim\Views\Twig;

return function (App $app): void {

    $container = $app->getContainer();
    if ($container === null) {
        throw new RuntimeException('The application has no container');
    }

    // Register Middlewares
    $app->add(TwigCsrfMiddleware::class);
    $app->add(PermissionMiddleware::class);
    $app->addRoutingMiddleware();
    // No body parsing middleware: forms are parsed from $_POST by slim/psr7, no route reads JSON or XML
    $app->add(Guard::class);
    $app->add(SessionMiddleware::class);

    // Error Handling Middleware: inside CSPMiddleware, so error responses get the security headers;
    // errors logged in var/logs, with the app logger
    $settings = $container->get('settings')['error'];
    $errorMiddleware = $app->addErrorMiddleware(
        (bool)$settings['displayErrorDetails'],
        (bool)$settings['logErrors'],
        (bool)$settings['logErrorDetails'],
        $container->get(LoggerInterface::class));

    // Not Found Handler
    $errorMiddleware->setErrorHandler(
        HttpNotFoundException::class,
        function ($request, Throwable $exception) use ($container) {
            $twig = $container->get(Twig::class);
            $response = new Response();
            return $twig->render($response->withStatus(404), 'not-found.html.twig');
        }
    );

    // Method Not Allowed Handler: redirect to the timesheets
    // (e.g. a GET on a POST-only route: logout, stop, restart)
    $errorMiddleware->setErrorHandler(
        HttpMethodNotAllowedException::class,
        function ($request, Throwable $exception) use ($app) {
            $url = $app->getRouteCollector()->getRouteParser()->urlFor('timesheets');
            return (new Response())->withStatus(302)->withHeader('Location', $url);
        }
    );

    // Error page (500...)
    // With displayErrorDetails, the detailed page of Slim stays
    $errorHandler = $errorMiddleware->getDefaultErrorHandler();
    if ($errorHandler instanceof ErrorHandler && !$settings['displayErrorDetails']) {
        $errorPage = function () use ($container): string {
            try {
                return $container->get(Twig::class)->fetch('error.html.twig');
            } catch (Throwable) {
                // Twig itself fails: a page without it
                return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Tacos | An error occurred</title></head>'
                    . '<body><h1>An error occurred</h1></body></html>';
            }
        };
        $errorHandler->registerErrorRenderer('text/html', $errorPage);
        $errorHandler->setDefaultErrorRenderer('text/html', $errorPage);
    }

    // Security headers, last: they also wrap the error pages (404, 500...)
    $app->add(CSPMiddleware::class);
};
