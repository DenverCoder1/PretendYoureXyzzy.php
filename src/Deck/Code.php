<?php

declare(strict_types=1);

namespace Pyx\Deck;

final class Code
{
    public const MAX_LENGTH = 20;

    private function __construct() {}

    /**
     * Checks if the given code is valid.
     *
     * Codes must be at most 20 characters long and can only contain letters,
     * marks, punctuation, numbers, spaces, and the snowflake symbol.
     *
     * @param string $code The code to validate.
     * @return bool True if the code is valid, false otherwise.
     */
    public static function isValid(string $code): bool
    {
        return mb_strlen($code, "UTF-8") <= self::MAX_LENGTH &&
            preg_match(
                "/\A[\p{L}\p{M}\p{P}\p{Zs}\p{N}\x{2744}]{1,20}\z/u",
                $code,
            ) === 1;
    }
}
