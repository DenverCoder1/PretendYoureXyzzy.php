<?php
declare(strict_types=1);

namespace Pyx\Game;

enum TimerMultiplier: string
{
    case QUARTER = "0.25x";
    case HALF = "0.5x";
    case THREE_QUARTERS = "0.75x";
    case ONE = "1x";
    case ONE_QUARTER = "1.25x";
    case ONE_HALF = "1.5x";
    case ONE_THREE_QUARTERS = "1.75x";
    case TWO = "2x";
    case TWO_HALF = "2.5x";
    case THREE = "3x";
    case FOUR = "4x";
    case FIVE = "5x";
    case TEN = "10x";
    case UNLIMITED = "Unlimited";

    public function seconds(float $base): ?float
    {
        return $this === self::UNLIMITED
            ? null
            : $base * (float) substr($this->value, 0, -1);
    }
}
