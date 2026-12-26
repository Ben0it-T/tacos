<?php
declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Repository\LoginAttemptsRepository;
use App\Repository\UserRepository;
use App\Security\AuthResult;
use App\Security\SessionFingerprint;
use Psr\Log\LoggerInterface;

use DateTimeImmutable;

final class AuthService
{
    private const PURGE_AFTER = 86400; // seconds

    private LoginAttemptsRepository $loginAttemptsRepository;
    private UserRepository $userRepository;
    private LoggerInterface $logger;
    /** @var array{window: int, maxAttempts: int, blockDelay: int, ipMaxAttempts: int, ipBlockDelay: int} */
    private array $options;

    /**
     * @param LoginAttemptsRepository $loginAttemptsRepository
     * @param UserRepository $userRepository
     * @param LoggerInterface $logger
     * @param array<string, mixed> $options Login attempts settings (delays in seconds, ipMaxAttempts 0: no limit by IP address)
     */
    public function __construct(LoginAttemptsRepository $loginAttemptsRepository, UserRepository $userRepository, LoggerInterface $logger, array $options) {
        $this->loginAttemptsRepository = $loginAttemptsRepository;
        $this->userRepository = $userRepository;
        $this->logger = $logger;
        $this->options = [
            'window'        => max(1, (int)($options['window']        ?? 900)),
            'maxAttempts'   => max(1, (int)($options['maxAttempts']   ?? 5)),
            'blockDelay'    => max(1, (int)($options['blockDelay']    ?? 300)),
            'ipMaxAttempts' => max(0, (int)($options['ipMaxAttempts'] ?? 20)),
            'ipBlockDelay'  => max(1, (int)($options['ipBlockDelay']  ?? 900)),
        ];
    }

    /**
     * Authenticate User
     *
     * @param string $identifier
     * @param string $password
     * @param string $clientAddress Client IP address (see ClientAddress)
     * @return AuthResult
     */
    public function authenticate(string $identifier, string $password, string $clientAddress): AuthResult {

        if ($identifier === '' || $password === '') {
            return AuthResult::INVALID_CREDENTIALS;
        }

        // Before the user lookup and the Argon2id cost
        if ($this->isIpBlocked($clientAddress)) {
            return AuthResult::BLOCKED;
        }

        $user = $this->userRepository->findOneByIdentifier($identifier);
        $trackingId = $user ? $user->getId() : crc32(mb_strtolower($identifier));

        if ($this->isBlocked($trackingId)) {
            return AuthResult::BLOCKED;
        }

        $options = array(
            'memory_cost' => PASSWORD_ARGON2_DEFAULT_MEMORY_COST,
            'time_cost'   => PASSWORD_ARGON2_DEFAULT_TIME_COST,
            'threads'     => PASSWORD_ARGON2_DEFAULT_THREADS
        );

        if ($user) {
            if (password_verify($password, $user->getPassword())) {
                if (password_needs_rehash($user->getPassword(), PASSWORD_ARGON2ID, $options)) {
                    $user->setPassword(password_hash($password, PASSWORD_ARGON2ID, $options));
                    $this->userRepository->updatePasswordHash($user);
                }

                $lastLogin = new DateTimeImmutable();
                $user->setLastLogin($lastLogin->format('Y-m-d H:i:s'));
                $this->userRepository->updateUserLastLogin($user);
                $this->userRepository->unsetUserPasswordRequest($user);
                $this->loginAttemptsRepository->remove($trackingId);

                session_regenerate_id(true);
                $_SESSION['auth'] = [
                    'isLoggedIn'     => true,
                    'app'            => 'tacos',
                    'userId'         => $user->getId(),
                    'loginAt'        => $lastLogin->format('Y-m-d H:i:s'),
                    'pwdFingerprint' => SessionFingerprint::forUser($user),
                ];

                $this->logger->info(
                    '[AuthService] User logged in',
                    [
                        'userId'  => $user->getId(),
                    ]
                );

                return AuthResult::SUCCESS;
            }
        }
        else {
            // Unknown user: spend the same Argon2id cost as a real verification,
            // so that the response time does not reveal whether the account exists.
            // Hashing costs the same as verifying; the result is discarded.
            password_hash(bin2hex(random_bytes(32)), PASSWORD_ARGON2ID, $options);
        }

        $result = $this->registerFailure($trackingId);

        return $this->registerIpFailure($clientAddress) ? AuthResult::BLOCKED : $result;
    }

    /**
     * Register a failed attempt and block if the limit is reached
     *
     * @param int $trackingId
     * @return AuthResult
     */
    private function registerFailure(int $trackingId): AuthResult
    {
        $this->loginAttemptsRepository->insert($trackingId, $this->options['window']);
        $attempts = $this->loginAttemptsRepository->findByTrackingId($trackingId);

        // New row or new window: remove the old rows
        if ($attempts && $attempts->getAttempts() === 1) {
            $this->loginAttemptsRepository->purge(max(self::PURGE_AFTER, $this->options['window']));
        }

        $this->logger->warning(
            '[AuthService] Invalid credentials',
            [
                'tracking_id' => $trackingId,
                'attempts'    => $attempts ? $attempts->getAttempts() : null,
            ]
        );

        if ($attempts && $attempts->getAttempts() >= $this->options['maxAttempts']) {
            $blockedUntil = (new DateTimeImmutable())->modify('+' . $this->options['blockDelay'] . ' seconds');
            $this->loginAttemptsRepository->block($trackingId, $blockedUntil);
            $this->logger->warning(
                '[AuthService] User has been blocked',
                [
                    'tracking_id'   => $trackingId,
                    'blocked_until' => $blockedUntil->format('Y-m-d H:i:s'),
                ]
            );
            return AuthResult::BLOCKED;
        }

        return AuthResult::INVALID_CREDENTIALS;
    }

    /**
     * Register a failed attempt for an IP address and block it if the limit is reached
     *
     * @param string $clientAddress
     * @return bool True if the address is now blocked
     */
    private function registerIpFailure(string $clientAddress): bool
    {
        if ($this->options['ipMaxAttempts'] === 0) {
            return false;
        }

        $trackingId = $this->ipTrackingId($clientAddress);
        $this->loginAttemptsRepository->insert($trackingId, $this->options['window']);
        $attempts = $this->loginAttemptsRepository->findByTrackingId($trackingId);

        if (!$attempts || $attempts->getAttempts() < $this->options['ipMaxAttempts']) {
            return false;
        }

        $blockedUntil = (new DateTimeImmutable())->modify('+' . $this->options['ipBlockDelay'] . ' seconds');
        $this->loginAttemptsRepository->block($trackingId, $blockedUntil);
        $this->logger->warning(
            '[AuthService] IP address has been blocked',
            [
                'ip'            => $clientAddress,
                'blocked_until' => $blockedUntil->format('Y-m-d H:i:s'),
            ]
        );

        return true;
    }

    /**
     * Check if an IP address is blocked
     *
     * @param string $clientAddress
     * @return bool
     */
    private function isIpBlocked(string $clientAddress): bool
    {
        return $this->options['ipMaxAttempts'] > 0
            && $this->isBlocked($this->ipTrackingId($clientAddress), 'IP address');
    }

    /**
     * Get the tracking id of an IP address: 60 bits of its hash, above any user id or crc32
     *
     * @param string $clientAddress
     * @return int
     */
    private function ipTrackingId(string $clientAddress): int
    {
        $bits = (int) hexdec(substr(hash('sha256', 'ip|' . $clientAddress), 0, 15));

        return 0x4000000000000000 | $bits;
    }

    /**
     * Verify the password of an authenticated user (shares the login attempts counter)
     *
     * @param User $user
     * @param string $password
     * @return AuthResult
     */
    public function verifyPassword(User $user, string $password): AuthResult
    {
        $trackingId = $user->getId();

        if ($this->isBlocked($trackingId)) {
            return AuthResult::BLOCKED;
        }

        if ($password !== '' && password_verify($password, $user->getPassword())) {
            $this->loginAttemptsRepository->remove($trackingId);
            return AuthResult::SUCCESS;
        }

        return $this->registerFailure($trackingId);
    }

    /**
     * Check if auth is blocked
     *
     * @param int $trackingId
     * @param string $label What is tracked, for the log
     * @return bool
     */
    public function isBlocked(int $trackingId, string $label = 'User'): bool {
        $attempts = $this->loginAttemptsRepository->findByTrackingId($trackingId);

        if (! $attempts) {
            return false;
        }

        $blockedUntil = $attempts->getBlockedUntil();

        if ($blockedUntil === null) {
            return false;
        }

        $now = new DateTimeImmutable();

        if ($blockedUntil <= $now) {
            $this->loginAttemptsRepository->remove($trackingId);
            $this->logger->info(
                '[AuthService] ' . $label . ' has been unblocked',
                [
                    'tracking_id'   => $trackingId,
                    'blocked_until' => $blockedUntil->format('Y-m-d H:i:s'),
                ]
            );
            return false;
        }

        return true;
    }

    /**
     * Check if user is authenticated
     *
     * @return bool
     */
    public function isAuthenticated(): bool {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return false;
        }

        return !empty($_SESSION['auth']['isLoggedIn']);
    }

    /**
     * Logout User
     *
     */
    public function logout(): void {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
            $_SESSION = [];
        }
    }
}
