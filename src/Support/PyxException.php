<?php
declare(strict_types=1);

namespace Pyx\Support;

class PyxException extends \RuntimeException
{
    public function __construct(
        public readonly ErrorCode $error,
        string $message = "",
        int $code = 0,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message ?: $error->name, $code, $previous);
    }
}
