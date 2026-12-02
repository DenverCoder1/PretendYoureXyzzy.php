<?php
declare(strict_types=1);

namespace Pyx\Chat;

use Pyx\Server\UserSession;
use Pyx\Support\ErrorCode;
use Pyx\Support\PyxException;

final class ChatGuard
{
    public function __construct(private readonly int $maxLength) {}

    public function check(UserSession $session, mixed $raw, bool $game): string
    {
        if (!is_string($raw)) {
            throw new PyxException(ErrorCode::BadRequest);
        }
        $message = trim($raw);
        $length = mb_strlen($message);
        if ($length === 0 || $length > $this->maxLength) {
            throw new PyxException(ErrorCode::MessageTooLong);
        }
        $limit = $game ? 5 : 3;
        $window = $game ? 30 : 25;
        $times = $game ? $session->gameChatTimes : $session->globalChatTimes;
        $times = array_values(
            array_filter(
                $times,
                static fn(int $time): bool => $time > time() - $window,
            ),
        );
        if (count($times) >= $limit) {
            throw new PyxException(ErrorCode::TooFast);
        }
        if (!$game && $session->lastChat === $message) {
            throw new PyxException(ErrorCode::RepeatMessage);
        }
        if (
            !$game &&
            $length >= 80 &&
            $message === mb_strtoupper($message) &&
            preg_match("/[A-Z]/", $message)
        ) {
            throw new PyxException(ErrorCode::Capslock);
        }
        $words =
            preg_split(
                "/\s+/",
                mb_strtolower($message),
                -1,
                PREG_SPLIT_NO_EMPTY,
            ) ?:
            [];
        if (
            count($words) >= 8 &&
            count(array_unique($words)) / count($words) < 0.2
        ) {
            throw new PyxException(ErrorCode::TooFast);
        }
        $times[] = time();
        if ($game) {
            $session->gameChatTimes = $times;
        } else {
            $session->globalChatTimes = $times;
            $session->lastChat = $message;
        }
        return $message;
    }
}
