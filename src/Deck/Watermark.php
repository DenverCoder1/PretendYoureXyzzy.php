<?php

declare(strict_types=1);

namespace Pyx\Deck;

final class Watermark
{
    public const MAX_LENGTH = 20;

    private function __construct() {}

    /**
     * Checks if the given watermark is valid.
     * 
     * Watermarks must be at most 20 characters long and can only contain letters, marks, punctuation, numbers, and space characters.
     * 
     * @param string $watermark The watermark to validate.
     * @return bool True if the watermark is valid, false otherwise.
     */
    public static function isValid(string $watermark): bool
    {
        return mb_strlen($watermark, 'UTF-8') <= self::MAX_LENGTH
            && preg_match('/\A[\p{L}\p{M}\p{P}\p{Zs}\p{N}]{1,20}\z/u', $watermark) === 1;
    }
}
