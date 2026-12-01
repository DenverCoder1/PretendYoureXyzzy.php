<?php
declare(strict_types=1);

namespace Pyx\Game;

final class GameException extends \DomainException
{
    public function __construct(public readonly ErrorCode $errorCode)
    {
        parent::__construct($errorCode->name);
    }
}
