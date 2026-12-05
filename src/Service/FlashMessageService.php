<?php
declare(strict_types=1);

namespace App\Service;

use App\Session\SessionStoreInterface;

final class FlashMessageService
{
    private const KEY = '_flash';

    public function __construct(private SessionStoreInterface $session)
    {
    }

    /**
     * Add flash message
     *
     * @param string $key
     * @param mixed $message
     */
    public function add(string $key, mixed $message): void
    {
        $messages = $this->session->get(self::KEY, []);

        if (!isset($messages[$key])) {
            $messages[$key] = [];
        }

        $messages[$key][] = $message;

        $this->session->set(self::KEY, $messages);
    }

    /**
     * Get Flash message
     *
     * @param  string $key
     * @return array<mixed>
     */
    public function get(string $key): array
    {
        $messages = $this->session->get(self::KEY, []);

        if (!isset($messages[$key])) {
            return [];
        }

        $value = $messages[$key];

        unset($messages[$key]);
        $this->session->set(self::KEY, $messages);

        return $value;
    }

    /**
     * Get the first Flash message of a key, and remove all the messages of this key
     *
     * The others are left over from a form sent twice before the page was shown
     * (double click): kept, they would appear on the next page that reads the key.
     *
     * @param  string $key
     * @param  ?string $default
     * @return mixed
     */
    public function getFirst(string $key, ?string $default = null): mixed
    {
        $messages = $this->session->get(self::KEY, []);

        if (!isset($messages[$key][0])) {
            return $default;
        }

        $value = $messages[$key][0];

        unset($messages[$key]);
        $this->session->set(self::KEY, $messages);

        return $value;
    }

    /**
     * Get all Flash messages, grouped by key (messages are not removed)
     *
     * @return array<string, array<int, mixed>>
     */
    public function all(): array
    {
        return $this->session->get(self::KEY, []);
    }

    /**
     * Remove all Flash messages
     *
     * @return void
     */
    public function clear(): void
    {
        $this->session->remove(self::KEY);
    }
}
