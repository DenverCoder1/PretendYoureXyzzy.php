<?php
declare(strict_types=1);

namespace Pyx\Server;

use Workerman\Connection\TcpConnection;

final class UserSession
{
    public ?TcpConnection $connection = null;
    public ?int $currentGameId = null;
    public int $lastSeen;
    public int $lastAction;

    /** @param list<int> $globalChatTimes */
    public array $globalChatTimes = [];
    /** @param list<int> $gameChatTimes */
    public array $gameChatTimes = [];
    public ?string $lastChat = null;
    public int $connectionMessages = 0;
    public int $connectionMessageWindow = 0;

    public function __construct(
        public readonly string $nickname,
        public readonly string $sessionId,
        public readonly string $cookieHash,
        public readonly string $persistentId,
        public readonly string $idCode,
        public readonly bool $isAdmin,
        public readonly string $ip,
        public readonly int $connectedAt,
    ) {
        $this->lastSeen = $connectedAt;
        $this->lastAction = $connectedAt;
    }

    public function sigil(): string
    {
        return $this->isAdmin ? '@' : ($this->idCode !== '' ? '+' : '');
    }
}
