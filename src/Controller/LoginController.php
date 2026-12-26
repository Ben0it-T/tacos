<?php
declare(strict_types=1);

namespace App\Controller;

use App\Helper\ControllerHelper;
use App\Helper\ValidationHelper;
use App\Service\AuthService;
use App\Service\FlashMessageService;
use App\Security\AuthResult;
use App\Security\ClientAddress;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use Slim\Views\Twig;

final class LoginController
{
    private Twig $twig;
    private FlashMessageService $flash;
    private AuthService $authService;
    private ControllerHelper $helper;
    private ValidationHelper $validationHelper;
    /** @var array<string, string> */
    private array $translations;
    private bool $passwordReset;

    /**
     * @param Twig $twig
     * @param FlashMessageService $flash
     * @param AuthService $authService
     * @param ControllerHelper $helper
     * @param ValidationHelper $validationHelper
     * @param array<string, string> $translations
     * @param bool $passwordReset Password reset by email enabled (settings auth.passwordReset)
     */
    public function __construct(Twig $twig, FlashMessageService $flash, AuthService $authService, ControllerHelper $helper, ValidationHelper $validationHelper, array $translations, bool $passwordReset)
    {
        $this->twig = $twig;
        $this->flash = $flash;
        $this->authService = $authService;
        $this->helper = $helper;
        $this->validationHelper = $validationHelper;
        $this->translations = $translations;
        $this->passwordReset = $passwordReset;
    }

    /**
     * Show the login form (closes any open session first)
     *
     * @param ServerRequestInterface $request
     * @param ResponseInterface $response
     * @param array<string, string> $args Route arguments
     * @return ResponseInterface
     */
    public function loginForm(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        // Open session (valid or stale): close it, then show the login form
        if ($this->authService->isAuthenticated()) {
            $this->authService->logout();
            return $this->helper->redirect($request, $response, 'login');
        }

        return $this->twig->render($response, 'login.html.twig', [
            'flashMsgError'       => $this->flash->getFirst('login-error'),
            'message'             => $this->flash->getFirst('change_password'),
            'password_forgot_url' => $this->passwordReset ? $this->helper->getUrlFor($request, 'forgot_password') : '',
        ]);
    }

    /**
     * Authenticate the user
     *
     * @param ServerRequestInterface $request
     * @param ResponseInterface $response
     * @param array<string, string> $args Route arguments
     * @return ResponseInterface
     */
    public function loginAction(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $data = (array) $request->getParsedBody();
        $identifier = $this->validationHelper->getString($data, '_login');
        $password   = $this->validationHelper->getString($data, '_password');
        $result = $this->authService->authenticate($identifier, $password, ClientAddress::fromRequest($request));

        switch ($result) {
            case AuthResult::BLOCKED:
                return $this->helper->redirect($request, $response, 'too_many_attempts');

            case AuthResult::SUCCESS:
                return $this->helper->redirect($request, $response, 'timesheets');

            case AuthResult::INVALID_CREDENTIALS:
            default:
                $this->flash->add('login-error', $this->translations['form_error_credentials']);
                return $this->helper->redirect($request, $response, 'login');
        }
    }

    /**
     * Log the user out
     *
     * @param ServerRequestInterface $request
     * @param ResponseInterface $response
     * @param array<string, string> $args Route arguments
     * @return ResponseInterface
     */
    public function logoutAction(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $this->authService->logout();
        return $this->helper->redirect($request, $response, 'login');
    }

    /**
     * Show the too many attempts page
     *
     * @param ServerRequestInterface $request
     * @param ResponseInterface $response
     * @param array<string, string> $args Route arguments
     * @return ResponseInterface
     */
    public function tooManyAttempts(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        return $this->twig->render($response->withStatus(429), 'too-many-attempts.html.twig', array());
    }
}
