<?php
declare(strict_types=1);

namespace Pyx\Server;

use Workerman\Connection\TcpConnection;

final class UserSession
{
    /** @var array<string,TcpConnection> */
    private array $connections = [];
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
        public bool $isAdmin,
        public readonly string $ip,
        public readonly int $connectedAt,
    ) {
        $this->lastSeen = $connectedAt;
        $this->lastAction = $connectedAt;
    }

    public function sigil(): string
    {
        return $this->isAdmin ? "@" : ($this->idCode !== "" ? "+" : "");
    }

    public function connect(
        string $clientId,
        TcpConnection $connection,
    ): ?TcpConnection {
        $previous = $this->connections[$clientId] ?? null;
        $this->connections[$clientId] = $connection;
        return $previous !== $connection ? $previous : null;
    }

    public function disconnect(TcpConnection $connection): void
    {
        foreach ($this->connections as $clientId => $candidate) {
            if ($candidate === $connection) {
                unset($this->connections[$clientId]);
            }
        }
    }

    public function hasConnection(): bool
    {
        return $this->connections !== [];
    }

    public function connectionFor(string $clientId): ?TcpConnection
    {
        return $this->connections[$clientId] ?? null;
    }

    /** @return list<TcpConnection> */
    public function connections(): array
    {
        return array_values($this->connections);
    }
}
