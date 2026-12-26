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
    /** @var array{window: int, maxAttempts: int, blockDelay: int, ipMaxAttempts: int, ipBlockDelay: int, accountMaxAttempts: int, accountBlockDelay: int} */
    private array $options;

    /**
     * @param LoginAttemptsRepository $loginAttemptsRepository
     * @param UserRepository $userRepository
     * @param LoggerInterface $logger
     * @param array<string, mixed> $options Login attempts settings (delays in seconds, ipMaxAttempts or accountMaxAttempts 0: no limit)
     */
    public function __construct(LoginAttemptsRepository $loginAttemptsRepository, UserRepository $userRepository, LoggerInterface $logger, array $options) {
        $this->loginAttemptsRepository = $loginAttemptsRepository;
        $this->userRepository = $userRepository;
        $this->logger = $logger;
        $this->options = [
            'window'             => max(1, (int)($options['window']             ?? 900)),
            'maxAttempts'        => max(1, (int)($options['maxAttempts']        ?? 5)),
            'blockDelay'         => max(1, (int)($options['blockDelay']         ?? 300)),
            'ipMaxAttempts'      => max(0, (int)($options['ipMaxAttempts']      ?? 20)),
            'ipBlockDelay'       => max(1, (int)($options['ipBlockDelay']       ?? 900)),
            'accountMaxAttempts' => max(0, (int)($options['accountMaxAttempts'] ?? 50)),
            'accountBlockDelay'  => max(1, (int)($options['accountBlockDelay']  ?? 300)),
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
        $ipTrackingId = $this->hashedTrackingId('ip|' . $clientAddress);
        if ($this->options['ipMaxAttempts'] > 0 && $this->isBlocked($ipTrackingId, 'IP address')) {
            return AuthResult::BLOCKED;
        }

        $user = $this->userRepository->findOneByIdentifier($identifier);
        $accountTrackingId = $user ? $user->getId() : crc32(mb_strtolower($identifier));
        $accountIpTrackingId = $this->hashedTrackingId('account-ip|' . $accountTrackingId . '|' . $clientAddress);

        if ($this->isBlocked($accountIpTrackingId, 'User (one IP address)')) {
            return AuthResult::BLOCKED;
        }

        if ($this->options['accountMaxAttempts'] > 0 && $this->isBlocked($accountTrackingId, 'User (all IP addresses)')) {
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
                $this->loginAttemptsRepository->remove($accountIpTrackingId);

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

        $attempts = $this->countFailure($accountIpTrackingId);
        $this->logInvalidCredentials($accountTrackingId, $attempts);

        $blocked = $this->blockIfReached(
            $accountIpTrackingId, $attempts, $this->options['maxAttempts'], $this->options['blockDelay'],
            'User (one IP address)', ['tracking_id' => $accountTrackingId, 'ip' => $clientAddress]
        );

        if ($this->options['accountMaxAttempts'] > 0) {
            $blocked = $this->blockIfReached(
                $accountTrackingId, $this->countFailure($accountTrackingId), $this->options['accountMaxAttempts'], $this->options['accountBlockDelay'],
                'User (all IP addresses)', ['tracking_id' => $accountTrackingId]
            ) || $blocked;
        }

        if ($this->options['ipMaxAttempts'] > 0) {
            $blocked = $this->blockIfReached(
                $ipTrackingId, $this->countFailure($ipTrackingId), $this->options['ipMaxAttempts'], $this->options['ipBlockDelay'],
                'IP address', ['ip' => $clientAddress]
            ) || $blocked;
        }

        return $blocked ? AuthResult::BLOCKED : AuthResult::INVALID_CREDENTIALS;
    }

    /**
     * Verify the password of an authenticated user
     *
     * @param User $user
     * @param string $password
     * @return AuthResult
     */
    public function verifyPassword(User $user, string $password): AuthResult
    {
        $trackingId = $this->hashedTrackingId('password|' . $user->getId());

        if ($this->isBlocked($trackingId, 'Password check')) {
            return AuthResult::BLOCKED;
        }

        if ($password !== '' && password_verify($password, $user->getPassword())) {
            $this->loginAttemptsRepository->remove($trackingId);
            return AuthResult::SUCCESS;
        }

        $attempts = $this->countFailure($trackingId);
        $this->logInvalidCredentials($user->getId(), $attempts);

        $blocked = $this->blockIfReached(
            $trackingId, $attempts, $this->options['maxAttempts'], $this->options['blockDelay'],
            'Password check', ['tracking_id' => $user->getId()]
        );

        return $blocked ? AuthResult::BLOCKED : AuthResult::INVALID_CREDENTIALS;
    }

    /**
     * Count a failed attempt
     *
     * @param int $trackingId
     * @return int Failed attempts in the current window
     */
    private function countFailure(int $trackingId): int
    {
        $this->loginAttemptsRepository->insert($trackingId, $this->options['window']);
        $loginAttempts = $this->loginAttemptsRepository->findByTrackingId($trackingId);
        $attempts = $loginAttempts ? $loginAttempts->getAttempts() : 0;

        // New row or new window: remove the old rows
        if ($attempts === 1) {
            $this->loginAttemptsRepository->purge(max(self::PURGE_AFTER, $this->options['window']));
        }

        return $attempts;
    }

    /**
     * Block if the limit is reached
     *
     * @param int $trackingId
     * @param int $attempts
     * @param int $maxAttempts
     * @param int $blockDelay Seconds
     * @param string $label What is tracked, for the log
     * @param array<string, int|string> $context Log context
     * @return bool True if now blocked
     */
    private function blockIfReached(int $trackingId, int $attempts, int $maxAttempts, int $blockDelay, string $label, array $context): bool
    {
        if ($attempts < $maxAttempts) {
            return false;
        }

        $blockedUntil = (new DateTimeImmutable())->modify('+' . $blockDelay . ' seconds');
        $this->loginAttemptsRepository->block($trackingId, $blockedUntil);
        $this->logger->warning(
            '[AuthService] ' . $label . ' has been blocked',
            $context + ['blocked_until' => $blockedUntil->format('Y-m-d H:i:s')]
        );

        return true;
    }

    /**
     * Check if a tracking id is blocked
     *
     * @param int $trackingId
     * @param string $label What is tracked, for the log
     * @return bool
     */
    private function isBlocked(int $trackingId, string $label): bool
    {
        $attempts = $this->loginAttemptsRepository->findByTrackingId($trackingId);
        $blockedUntil = $attempts ? $attempts->getBlockedUntil() : null;

        if ($blockedUntil === null) {
            return false;
        }

        if ($blockedUntil <= new DateTimeImmutable()) {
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
     * Log a failed attempt
     *
     * @param int $trackingId
     * @param int $attempts
     */
    private function logInvalidCredentials(int $trackingId, int $attempts): void
    {
        $this->logger->warning(
            '[AuthService] Invalid credentials',
            [
                'tracking_id' => $trackingId,
                'attempts'    => $attempts,
            ]
        );
    }

    /**
     * Get a tracking id from a key: 60 bits of its hash, above any user id or crc32
     *
     * @param string $key
     * @return int
     */
    private function hashedTrackingId(string $key): int
    {
        $bits = (int) hexdec(substr(hash('sha256', $key), 0, 15));

        return 0x4000000000000000 | $bits;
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
