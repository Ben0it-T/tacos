<?php
declare(strict_types=1);

use App\Helper\ControllerHelper;
use App\Helper\RoundingHelper;
use App\Helper\SqlHelper;
use App\Helper\ValidationHelper;

use App\Middleware\CSPMiddleware;
use App\Middleware\PermissionMiddleware;
use App\Middleware\TwigCsrfMiddleware;
use App\Middleware\SessionMiddleware;

use App\Repository\TimesheetRepository;
use App\Repository\UserRepository;

use App\Session\SessionManager;
use App\Session\SessionStoreInterface;
use App\Session\Handler\LocalSessionHandlerFactory;
use App\Session\Handler\DatabaseSessionHandler;
use App\Session\Storage\PhpSession;

use App\Service\UserService;

use Monolog\Formatter\LineFormatter;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Logger;

use PHPMailer\PHPMailer\PHPMailer;

use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;

use Slim\Csrf\Guard;
use Slim\Views\Twig;

return [

    // Application settings
    'settings' => fn() => require __DIR__ . '/settings.php',

    //
    // Infra
    //

    'translations' => function (ContainerInterface $c) {
        $settings = $c->get('settings')['lang'];
        $translations = require sprintf("%s/%s.php", $settings['path'], 'en_US');

        // Overwrite default lang with local lang
        $langFile = sprintf('%s/%s.php', $settings['path'], $settings['default']);
        if (file_exists($langFile)) {
            $localLang = require $langFile;
            $translations  = array_merge($translations, $localLang);
        }

        return $translations;
    },

    PDO::class => function (ContainerInterface $c) {
        $db = $c->get('settings')['db'];
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $db['host'],
            $db['port'],
            $db['dbname'],
            $db['charset']
        );
        return new PDO($dsn, $db['user'], $db['pass'], $db['options']);
    },

    Twig::class => function (ContainerInterface $c) {
        $settings = $c->get('settings')['twig'];
        $cache = is_bool($settings['cache']) === true ? (bool)$settings['cache'] : sprintf("%s", $settings['cache']);
        $twig  = Twig::create(sprintf("%s", $settings['templates']), [
            'cache' => $cache,
            'charset' => 'UTF-8',
            'strict_variables' => true,
            'autoescape' => 'html',
        ]);

        // Twig global vars
        $basepath = is_null($c->get('settings')['app']['basepath']) ? '/' : sprintf("%s", $c->get('settings')['app']['basepath']);
        $twig->getEnvironment()->addGlobal('basePath', $basepath);
        $twig->getEnvironment()->addGlobal('trans', $c->get('translations'));

        return $twig;
    },

    PHPMailer::class => function (ContainerInterface $c) {
        $settings = $c->get('settings')['mailer'];
        $mailer = new PHPMailer();
        if ($settings['mode'] == 'smtp') {
            $mailer->isSMTP();
            $mailer->SMTPDebug = $settings['smtp_debug'];
            $mailer->SMTPAuth = (bool)$settings['smtp_auth'];
            $mailer->Host = sprintf("%s", $settings['smtp_host']);
            $mailer->Port = intval($settings['smtp_port']);
            $mailer->Username = sprintf("%s", $settings['smtp_user']);
            $mailer->Password = sprintf("%s", $settings['smtp_pass']);
            $mailer->SMTPSecure = $settings['smtp_secure'];
        } else if ($settings['mode'] == 'sendmail') {
            $mailer->isSendmail();
        }
        $mailer->setFrom(sprintf("%s", $settings['from_addr']), sprintf("%s", $settings['from_name']));
        $mailer->CharSet = sprintf("%s", $settings['charset']);
        $mailer->Encoding = 'base64';
        $mailer->isHTML(true);
        $mailer->XMailer = null;

        return $mailer;
    },

    LoggerInterface::class => function (ContainerInterface $c) {
        $settings = $c->get('settings')['logger'];

        $handler = new RotatingFileHandler(
            $settings['path'] . '/app.log',
            $settings['maxFiles'],
            $settings['level'],
            true,
            0640
        );
        $handler->setFormatter(new LineFormatter(null, null, false, true));

        $logger = new Logger('app');
        $logger->pushHandler($handler);

        return $logger;
    },

    Guard::class => function (ContainerInterface $c): Guard {
        $guard = new Guard(
            $c->get(ResponseFactoryInterface::class),
            '_csrf'
        );

        // CSRF failure: back to the login page, which closes any open session
        // (fixed path: never a redirect built from the request)
        $responseFactory = $c->get(ResponseFactoryInterface::class);
        $logger = $c->get(LoggerInterface::class);
        $loginPath = rtrim((string) ($c->get('settings')['app']['basepath'] ?? ''), '/') . '/login';

        $guard->setFailureHandler(
            function (
                ServerRequestInterface $request,
                RequestHandlerInterface $handler
            ) use ($responseFactory, $logger, $loginPath): ResponseInterface {
                $logger->warning('[Guard] CSRF check failed', [
                    'method' => $request->getMethod(),
                    'path'   => $request->getUri()->getPath(),
                ]);
                return $responseFactory->createResponse(303)->withHeader('Location', $loginPath);
            }
        );

        return $guard;
    },

    //
    // Helpers
    //

    ControllerHelper::class => function (ContainerInterface $c) {
        return new ControllerHelper(
            $c->get(UserService::class),
            $c->get(SessionStoreInterface::class),
            (string) ($c->get('settings')['app']['baseUrl'] ?? ''),
        );
    },

    RoundingHelper::class => function () {
        return new RoundingHelper();
    },

    SqlHelper::class => function () {
        return new SqlHelper();
    },

    ValidationHelper::class => function () {
        return new ValidationHelper();
    },


    //
    // Middlewares
    //

    CSPMiddleware::class => function (ContainerInterface $c) {
        return new CSPMiddleware(
            $c->get(Twig::class)
        );
    },

    PermissionMiddleware::class => function (ContainerInterface $c) {
        return new PermissionMiddleware(
            $c->get(TimesheetRepository::class),
            $c->get(UserRepository::class),
            $c->get(Twig::class)
        );
    },

    TwigCsrfMiddleware::class => function (ContainerInterface $c) {
        return new TwigCsrfMiddleware(
            $c->get(Guard::class), // 'csrf'
            $c->get(Twig::class)
        );
    },

    //
    // Session
    //

    SessionManager::class => function (ContainerInterface $c) {
        $settings = $c->get('settings');

        return new SessionManager(
            $c->get(\SessionHandlerInterface::class),
            [
                'name'             => $settings['session']['name'],
                'use_strict_mode'  => true,
                'use_cookies'      => 1,
                'use_only_cookies' => 1,
                'cookie_lifetime'  => (int) $settings['session']['lifetime'],
                'gc_maxlifetime'   => (int) $settings['session']['lifetime'],
                'cookie_path'      => '/',
                'cookie_domain'    => $settings['app']['domain'],
                'cookie_secure'    => $settings['session']['cookie_secure']   ?? true,
                'cookie_httponly'  => true,
                'cookie_samesite'  => $settings['session']['cookie_samesite'] ?? 'Strict',
            ]
        );
    },

    \SessionHandlerInterface::class => function (ContainerInterface $c) {
        $settings = $c->get('settings')['session'];

        return match ($settings['handler']) {
            'db' => new DatabaseSessionHandler(
                $c->get(PDO::class),
                (int) $settings['lifetime']
            ),
            'local' => LocalSessionHandlerFactory::create($settings),
            default => new SessionHandler(), // stockage fichiers PHP natif
        };
    },

    SessionMiddleware::class => function (ContainerInterface $c) {
        return new SessionMiddleware(
            $c->get(SessionManager::class)
        );
    },

    SessionStoreInterface::class => function () {
        return new PhpSession();
    },

];
