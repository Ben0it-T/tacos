<?php

// Application default settings
$settings = [];

// Error reporting
error_reporting(0);
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('zend.exception_ignore_args', '1'); // No argument values in the logged traces

// Timezone
date_default_timezone_set('Europe/Paris');

// App settings
$settings['app'] = [
    'baseUrl'  => '',
    'basepath' => '',
    // Domain attribute of the session cookie: empty = cookie bound to the current host only (recommended);
    // must stay empty with a '__Host-' session name, or the browser rejects the cookie
    'domain'   => '',
];

// Error handler
$settings['error'] = [
    'displayErrorDetails' => false,
    'logErrors'           => false,
    'logErrorDetails'     => false,
];

// Logger settings
$settings['logger'] = [
    'path'     => dirname(__DIR__) . '/var/logs',
    'maxFiles' => 7,
    'level'    => Psr\Log\LogLevel::ERROR,
];

// Twig settings
$settings['twig'] = [
    'templates' => dirname(__DIR__) . '/templates',
    'cache'     => dirname(__DIR__) . '/var/cache',
];

// Mail settings
$settings['mailer'] = [
    'mode' => 'mail',
    'charset'   => 'UTF-8',
    'from_name' => 'Tacos',
];

// Database settings
$settings['db'] = [
    'host' => 'localhost',
    'port' => 3306,
    'charset' => 'utf8mb4',
    'options' => [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_PERSISTENT         => false,
    ],
];

// Session settings
$settings['session'] = [
    'handler'  => 'files',
    // '__Host-' prefix: the browser accepts the cookie only if it is secure, with path=/ and no domain
    // (app domain empty, cookie_secure true); over plain HTTP on a host other than localhost, drop the prefix
    'name'     => '__Host-tacos_sid',
    'lifetime' =>  60 * 60 * 24,
    'cookie_secure'   => true,
    'cookie_samesite' => 'Strict'
];

// Language settings
$settings['lang'] = [
    'default'  => 'en_US',
    'path'     => dirname(__DIR__) . '/lang',
];

// Auth settings
$settings['auth'] = [
    'loginMinLength' => 5,
    'pwdMinLength'   => 16,
    // Password reset by email: false hides the "forgot password" link and does not declare its routes (404)
    'passwordReset'  => true,
    'pwdRequestSalt' => '|----unique-phrase----|',
    'pwdRequestRetryLifetime' => 3600,
    'pwdRequestTokenLifetime' => 86400,
    'loginAttempts' => [
        'window'             => 900, // seconds: older failures are forgotten
        // Same account from the same IP address
        'maxAttempts'        => 5,
        'blockDelay'         => 300, // seconds
        // Same IP address, all accounts (0: no limit)
        'ipMaxAttempts'      => 20,
        'ipBlockDelay'       => 900, // seconds
        // Same account, all IP addresses (0: no limit)
        'accountMaxAttempts' => 50,
        'accountBlockDelay'  => 300, // seconds
    ]
];

// Theme
$settings['theme'] = [
    'colorChoices' => 'Blue|#0079bf,Green|#70b500,Orange|#ff9f1a,Red|#eb5a46,Yellow|#f2d600,Purple|#c377e0,Pink|#ff78cb,Sky|#00c2e0,Lime|#51e898,Light Gray|#c4c9cc,Business Blue|#42548e,White|#ffffff',
];

// Timesheet
$settings['timesheet'] = [
    'restart' => [
        'active' => true,
        'interval' => 3,
    ],
    'rounding' => [
        'active' => true,
        'start' => [
            'mode' => 'floor',
            'minutes' => 5,
        ],
        'end' => [
            'mode' => 'ceil',
            'minutes' => 5,
        ],
    ],
];

return $settings;
