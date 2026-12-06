<?php
declare(strict_types=1);

namespace App\Helper;

final class ValidationHelper
{
    /**
     * Get a text field from form data or query params
     *
     * @param array<string, mixed> $data
     * @param string $key
     * @param string $default Returned if the field is missing; a non-string value (e.g. a forged array) gives ''
     * @return string
     */
    public function getString(array $data, string $key, string $default = ''): string {
        if (!array_key_exists($key, $data)) {
            return $default;
        }
        return is_string($data[$key]) ? $data[$key] : '';
    }

    /**
     * Sanitize color
     *
     * @param string $string
     * @return string
     */
    public function sanitizeColor(string $string): string {
        $string = trim($string);
        $string = strtolower($string);
        return preg_replace('/[^a-f0-9\#]/', '', $string) ?? '';
    }

    /**
     * Sanitize string
     *
     * @param string $string
     * @return string
     */
    public function sanitizeString(string $string): string {
        $string = trim($string);
        $string = stripslashes($string);
        $string = strip_tags($string);
        return $string;
    }

    /**
     * Sanitize name
     * @param string $string
     * @return string
     */
    public function sanitizeName(string $string): string {
        $string = $this->sanitizeString($string);
        return preg_replace('/[^a-zA-Zà-üÀ-Ü0-9\'\-\s]/', '', $string) ?? '';
    }

    /**
     * Sanitize username
     * @param string $string
     * @return string
     */
    public function sanitizeUsername(string $string): string {
        $string = $this->sanitizeString($string);
        $string = strtolower($string);
        $sanitized = filter_var($string, FILTER_SANITIZE_EMAIL);
        return $sanitized === false ? '' : $sanitized;
    }

    /**
     * Sanitize email
     * @param string $string
     * @return string
     */
    public function sanitizeEmail(string $string): string {
        $string = $this->sanitizeString($string);
        $string = strtolower($string);
        $sanitized = filter_var($string, FILTER_SANITIZE_EMAIL);
        return $sanitized === false ? '' : $sanitized;
    }



    /**
     * Validate color
     * @param string $string
     * @param bool $empty
     * @return bool
     */
    public function validateColor(string $string, bool $empty = false): bool {
        if (empty($string)) {
            return ($empty ? true : false);
        }

        if (!preg_match("/^#?[a-f0-9]{6}$/i",$string)) {
            return false;
        }

        if (mb_strlen($string) > 7) {
            return false;
        }

        return true;
    }

    /**
     * Validate date
     *
     * @param mixed $value
     * @param bool $empty
     * @return bool
     */
    public function validateDate($value, bool $empty = false): bool {
        if ($value instanceof \DateTimeInterface) {
            return true;
        }

        if ($value === false) {
            return false;
        }

        if ($value === null || $value === '') {
            return $empty;
        }

        if (is_string($value)) {
            return strtotime($value) !== false;
        }

        return false;
    }

    /**
     * Validate email
     *
     * @param string $string
     * @param bool $empty
     * @return bool
     */
    public function validateEmail(string $string, bool $empty = false): bool {
        if (empty($string)) {
            return ($empty ? true : false);
        }

        if (!filter_var($string, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        if (mb_strlen($string) < 5 || mb_strlen($string) > 180) {
            return false;
        }



        return true;
    }

    /**
     * Validate max length
     *
     * @param string $string
     * @param int $maxLength
     * @param bool $empty
     * @return bool
     */
    public function validateMaxLength(string $string, int $maxLength, bool $empty = false): bool {
        if (empty($string)) {
            return ($empty ? true : false);
        }

        return mb_strlen($string) > $maxLength ? false : true;
    }

    /**
     * Validate min length
     *
     * @param string $string
     * @param int $minLength
     * @param bool $empty
     * @return bool
     */
    public function validateMinLength(string $string, int $minLength, bool $empty = false): bool {
        if (empty($string)) {
            return ($empty ? true : false);
        }

        return mb_strlen($string) < $minLength ? false : true;
    }

    /**
     * Validate name
     *
     * @param string $string
     * @param bool $empty
     * @return bool
     */
    public function validateName(string $string, bool $empty = false): bool {
        if (empty($string)) {
            return ($empty ? true : false);
        }

        if (!preg_match("/^[a-zA-Zà-üÀ-Ü0-9_\'\-\s\.]*$/",$string)) {
            return false;
        }

        if (mb_strlen($string) < 5 || mb_strlen($string) > 180) {
            return false;
        }

        return true;
    }

    /**
     * Validate number
     *
     * @param string $string
     * @param bool $empty
     * @return bool
     */
    public function validateNumber(string $string, bool $empty = false): bool {
        if (empty($string)) {
            return ($empty ? true : false);
        }

        if (!preg_match("/^[a-zA-Zà-üÀ-Ü0-9_\'\-\s\.]*$/",$string)) {
            return false;
        }

        if (mb_strlen($string) > 50) {
            return false;
        }

        return true;
    }

    /**
     * Validate username
     * @param string $string
     * @param int $minLength
     * @param bool $empty
     * @return bool
     */
    public function validateUsername(string $string, int $minLength = 6, bool $empty = false): bool {
        if (empty($string)) {
            return ($empty ? true : false);
        }

        if (mb_strlen($string) < $minLength || mb_strlen($string) > 180) {
            return false;
        }

        return true;
    }

    /**
     * Validate password strength
     * @param string $string
     * @param int $minLength
     * @param bool $empty
     * @return bool
     */
    public function validatePassword(string $string, int $minLength = 12, bool $empty = false): bool {
        if (empty($string)) {
            return ($empty ? true : false);
        }

        $length       = mb_strlen($string) < $minLength ? false : true;
        $uppercase    = preg_match('/[A-Z]/', $string);
        $lowercase    = preg_match('/[a-z]/', $string);
        $number       = preg_match('/[0-9]/', $string);
        $specialChars = preg_match('/[^\w]/', $string);
        if (!$uppercase || !$lowercase || !$number || !$specialChars || !$length) {
            return false;
        }

        return true;
    }

    /**
     * Validate role
     * @param int $value Role id
     * @param array<int, int> $haystack Allowed role ids (default: 1 user, 2 teamlead, 3 admin)
     * @param bool $empty
     * @return bool
     */
    public function validateRole(int $value, array $haystack = array(1,2,3), bool $empty = false): bool {
        if (empty($value)) {
            return ($empty ? true : false);
        }

        if (!in_array($value, $haystack)) {
            return false;
        }

        return true;
    }






    // ...

}
