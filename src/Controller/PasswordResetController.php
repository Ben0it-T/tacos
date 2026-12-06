<?php
declare(strict_types=1);

namespace App\Controller;

use App\Helper\ControllerHelper;
use App\Helper\ValidationHelper;
use App\Service\FlashMessageService;
use App\Service\PasswordRequestService;
use App\Security\ResetPasswordResult;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

use Slim\Routing\RouteContext;
use Slim\Views\Twig;

final class PasswordResetController
{
    private Twig $twig;
    private FlashMessageService $flash;
    private PasswordRequestService $passwordRequestService;
    private ControllerHelper $helper;
    private ValidationHelper $validationHelper;
    private LoggerInterface $logger;
    /** @var array<string, int> */
    private array $options;
    /** @var array<string, string> */
    private array $translations;

    /**
     * @param Twig $twig
     * @param FlashMessageService $flash
     * @param PasswordRequestService $passwordRequestService
     * @param ControllerHelper $helper
     * @param ValidationHelper $validationHelper
     * @param LoggerInterface $logger
     * @param array<string, int> $options
     * @param array<string, string> $translations
     */
    public function __construct(Twig $twig, FlashMessageService $flash, PasswordRequestService $passwordRequestService, ControllerHelper $helper, ValidationHelper $validationHelper, LoggerInterface $logger, array $options, array $translations)
    {
        $this->twig = $twig;
        $this->flash = $flash;
        $this->passwordRequestService = $passwordRequestService;
        $this->helper = $helper;
        $this->validationHelper = $validationHelper;
        $this->logger = $logger;
        $this->options = $options;
        $this->translations = $translations;
    }

    /**
     * Show the forgot password form
     *
     * @param ServerRequestInterface $request
     * @param ResponseInterface $response
     * @param array<string, string> $args Route arguments
     * @return ResponseInterface
     */
    public function requestForm(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        return $this->twig->render($response, 'forgot-password.html.twig', [
            'message' => $this->flash->getFirst('password-request'),
        ]);
    }

    /**
     * Request a password reset link (same message whether the account exists or not)
     *
     * @param ServerRequestInterface $request
     * @param ResponseInterface $response
     * @param array<string, string> $args Route arguments
     * @return ResponseInterface
     */
    public function requestAction(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $data = (array) $request->getParsedBody();
        $retryLifetime = intval($this->options['pwdRequestRetryLifetime']);
        $retryLifetimeStr = sprintf("%d", $retryLifetime/60);

        $username = $this->validationHelper->getString($data, '_username');
        if ($username !== '') {
            try {
                $resetLinkBase = $this->helper->fullUrlFor($request, 'change_password', array('key' => ''));
            } catch (\RuntimeException $e) {
                $this->logger->error(
                    '[PasswordResetController] Password reset link not sent',
                    [
                        'error' => $e->getMessage()
                    ]
                );
                $resetLinkBase = null;
            }

            if ($resetLinkBase !== null) {
                $this->passwordRequestService->newPasswordRequest($username, $resetLinkBase);
            }
        }

        $message = str_replace("%timelimit%", $retryLifetimeStr, $this->translations['form_message_password_request']);
        $this->flash->add('password-request', $message);

        return $this->helper->redirect($request, $response, 'forgot_password');
    }

    /**
     * Show the change password form if the reset token is valid
     *
     * @param ServerRequestInterface $request
     * @param ResponseInterface $response
     * @param array<string, string> $args Route arguments
     * @return ResponseInterface
     */
    public function changeForm(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $token = $args['key'] ?? '';
        if ($this->passwordRequestService->validateToken($token)) {
            return $this->twig->render($response, 'change-password.html.twig', [
                'message' => $this->flash->getFirst('change_password'),
                'form'    => [
                    'minlength' => $this->options['pwdMinLength'],
                ],
            ]);
        }

        return $this->helper->redirect($request, $response, 'login');
    }

    /**
     * Change the password with a valid reset token
     *
     * @param ServerRequestInterface $request
     * @param ResponseInterface $response
     * @param array<string, string> $args Route arguments
     * @return ResponseInterface
     */
    public function changeAction(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $data = (array) $request->getParsedBody();
        $password1 = $this->validationHelper->getString($data, '_password1');
        $password2 = $this->validationHelper->getString($data, '_password2');
        $token = $args['key'] ?? '';

        $result = $this->passwordRequestService->updatePasswordFromToken($token, $password1, $password2);

        switch ($result) {
            case ResetPasswordResult::INVALID_PASSWORD:
                $message = str_replace("%minLength%", sprintf("%d", $this->options['pwdMinLength']), $this->translations['form_error_password_strength']);
                $this->flash->add('change_password', $message);
                return $this->helper->redirect($request, $response, 'change_password', array('key' => $token));

            case ResetPasswordResult::PASSWORD_MISMATCH:
                $this->flash->add('change_password', $this->translations['form_error_password_not_egal']);
                return $this->helper->redirect($request, $response, 'change_password', array('key' => $token));

            case ResetPasswordResult::SUCCESS:
                $this->flash->add('change_password', $this->translations['form_message_password_changed']);
                return $this->helper->redirect($request, $response, 'login');

            default:
                // INVALID_TOKEN
                // ERROR
                return $this->helper->redirect($request, $response, 'login');
        }
    }
}
