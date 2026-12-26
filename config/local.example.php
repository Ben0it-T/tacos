<?php

// Example environment

return function (array $settings): array {

    // Error reporting
    error_reporting(E_ALL);                 // Should be set to 0 in production
    ini_set('display_errors', '1');         // Should be set to 0 in production
    ini_set('display_startup_errors', '1'); // Should be set to 0 in production

    // App settings
    $settings['app']['baseUrl']  = 'https://yourdomain.com'; // absolute origin (no path, no trailing slash)
    $settings['app']['basepath'] = '/yourbasepath';
    // Domain attribute of the session cookie: empty = cookie bound to the current host only (recommended);
    // must be empty with a '__Host-' session name, the browser rejects such a cookie if it has a domain
    $settings['app']['domain']   = '';

    // Error handler
    $settings['error']['displayErrorDetails'] = true; // Should be set to false in production
    $settings['error']['logErrors']           = true; // Parameter is passed to the default ErrorHandler
    $settings['error']['logErrorDetails']     = true; // Display error details in error log

    // Logger
    $settings['logger']['maxFiles'] = 1;
    $settings['logger']['level'] = Psr\Log\LogLevel::DEBUG;

    // Mailer
    $settings['mailer']['from_addr'] = 'no-reply@domain.com';
    $settings['mailer']['mode'] = 'smtp';
        // 'mail'     - sending a message using PHP's mail() function.
        // 'sendmail' - sending a message using a local sendmail binary
        // 'smtp'     - ssending a message through SMTP server.
    $settings['mailer']['smtp_host']   = 'localhost';
    $settings['mailer']['smtp_port']   = 465;
    $settings['mailer']['smtp_auth']   = true;
    $settings['mailer']['smtp_user']   = 'yourname@yourdomain.com';
    $settings['mailer']['smtp_pass']   = 'yourpassword';
    $settings['mailer']['smtp_secure'] = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
        // ENCRYPTION_SMTPS    - port 465
        // ENCRYPTION_STARTTLS - port 587
    $settings['mailer']['smtp_debug'] = PHPMailer\PHPMailer\SMTP::DEBUG_OFF; // 'DEBUG_SERVER' || 'DEBUG_OFF'

    // Database
    $settings['db']['dbname'] = 'dbname';
    $settings['db']['user']   = 'username';
    $settings['db']['pass']   = 'password';

    // Session
    // 'files'  - file storage
    // 'local'  - local file storage
    // 'db'     - db storage
    $settings['session']['handler'] = 'local';
    $settings['session']['path'] = dirname(__DIR__) . '/var/sessions';
    // '__Host-' prefix: the browser accepts the cookie only if it is secure, with path=/ and no domain
    // (app domain empty, cookie_secure true); in local dev over HTTP, use a name without this prefix
    $settings['session']['name'] = '__Host-tacos_sid';
    $settings['session']['lifetime'] = 60 * 60 * 12;
    $settings['session']['cookie_secure'] = true;    // Set to false if using HTTP in local dev
    $settings['session']['cookie_samesite'] = 'Strict';

    // Auth settings
    $settings['auth']['loginMinLength'] = 7;
    $settings['auth']['pwdMinLength'] = 16;
    $settings['auth']['pwdRequestSalt'] = '|----set-your-unique-phrase----|';
    $settings['auth']['passwordReset'] = true;  // false: no "forgot password" link, its routes answer 404, no reset email
    $settings['auth']['loginAttempts']['window'] = 900; // seconds: older failures are forgotten
    $settings['auth']['loginAttempts']['maxAttempts'] = 3; // same account from the same IP address
    $settings['auth']['loginAttempts']['blockDelay'] = 900; // seconds
    $settings['auth']['loginAttempts']['ipMaxAttempts'] = 20; // same IP address, all accounts (0: no limit)
    $settings['auth']['loginAttempts']['ipBlockDelay'] = 900; // seconds
    $settings['auth']['loginAttempts']['accountMaxAttempts'] = 50; // same account, all IP addresses (0: no limit)
    $settings['auth']['loginAttempts']['accountBlockDelay'] = 300; // seconds

    // Timesheet
    // rounding mode : ceil, floor, closest, none
    $settings['timesheet']['rounding']['start']['mode'] = 'floor';
    $settings['timesheet']['rounding']['start']['minutes'] = 5;
    $settings['timesheet']['rounding']['end']['mode'] = 'ceil';
    $settings['timesheet']['rounding']['end']['minutes'] = 5;


    // ...

    return $settings;
};
