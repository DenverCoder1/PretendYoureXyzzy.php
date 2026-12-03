<?php
declare(strict_types=1);

namespace Pyx\Game;

final readonly class GameOptions
{
    /** @param list<int> $cardSetIds */
    public function __construct(
        public int $playerLimit = 10,
        public int $spectatorLimit = 10,
        public int $scoreGoal = 8,
        public int $blanksInDeck = 0,
        public string $password = "",
        public TimerMultiplier $timerMultiplier = TimerMultiplier::ONE,
        public array $cardSetIds = [],
        public bool $allowMidGameJoin = true,
    ) {
        if ($playerLimit < 3 || $playerLimit > 20) {
            throw new \InvalidArgumentException(
                "Player limit must be between 3 and 20.",
            );
        }
        if ($spectatorLimit < 0 || $spectatorLimit > 20) {
            throw new \InvalidArgumentException(
                "Spectator limit must be between 0 and 20.",
            );
        }
        if ($scoreGoal < 1 || $scoreGoal > 69) {
            throw new \InvalidArgumentException(
                "Score goal must be between 1 and 69.",
            );
        }
        if ($blanksInDeck < 0 || $blanksInDeck > 500) {
            throw new \InvalidArgumentException(
                "Blank card count must be between 0 and 500.",
            );
        }
        $seen = [];
        foreach ($cardSetIds as $id) {
            if (!is_int($id) || isset($seen[$id])) {
                throw new \InvalidArgumentException(
                    "Card set IDs must be unique integers.",
                );
            }
            $seen[$id] = true;
        }
    }

    /** @param array<string,mixed> $values */
    public static function fromArray(array $values = []): self
    {
        $defaults = new self();
        return new self(
            self::integer($values, "playerLimit", "pL", $defaults->playerLimit),
            self::integer(
                $values,
                "spectatorLimit",
                "vL",
                $defaults->spectatorLimit,
            ),
            self::integer($values, "scoreGoal", "sl", $defaults->scoreGoal),
            self::integer(
                $values,
                "blanksInDeck",
                "bl",
                $defaults->blanksInDeck,
            ),
            self::string($values, "password", "pw", ""),
            isset($values["timerMultiplier"]) || isset($values["tm"])
                ? TimerMultiplier::tryFrom(
                        self::string($values, "timerMultiplier", "tm", "1x"),
                    ) ??
                    throw new \InvalidArgumentException(
                        "Unknown timer multiplier.",
                    )
                : TimerMultiplier::ONE,
            self::ids($values),
            self::boolean(
                $values,
                "allowMidGameJoin",
                "aj",
                $defaults->allowMidGameJoin,
            ),
        );
    }

    /** @return array{playerLimit:int,spectatorLimit:int,scoreGoal:int,blanksInDeck:int,password:string,timerMultiplier:string,cardSetIds:list<int>,allowMidGameJoin:bool} */
    public function toArray(bool $includePassword = false): array
    {
        $values = [
            "playerLimit" => $this->playerLimit,
            "spectatorLimit" => $this->spectatorLimit,
            "scoreGoal" => $this->scoreGoal,
            "blanksInDeck" => $this->blanksInDeck,
            "timerMultiplier" => $this->timerMultiplier->value,
            "cardSetIds" => array_values($this->cardSetIds),
            "allowMidGameJoin" => $this->allowMidGameJoin,
        ];
        if ($includePassword) {
            $values["password"] = $this->password;
        }
        return $values;
    }

    /** @return array{pL:int,vL:int,sl:int,bl:int,tm:string,css:list<int>,aj:bool,pw?:string} */
    public function toWire(bool $includePassword = false): array
    {
        $values = [
            "pL" => $this->playerLimit,
            "vL" => $this->spectatorLimit,
            "sl" => $this->scoreGoal,
            "bl" => $this->blanksInDeck,
            "tm" => $this->timerMultiplier->value,
            "css" => array_values($this->cardSetIds),
            "aj" => $this->allowMidGameJoin,
        ];
        if ($includePassword) {
            $values["pw"] = $this->password;
        }
        return $values;
    }

    /** @param array<string,mixed> $values */
    private static function integer(
        array $values,
        string $key,
        string $wireKey,
        int $default,
    ): int {
        $value = $values[$key] ?? ($values[$wireKey] ?? $default);
        if (!is_int($value)) {
            throw new \InvalidArgumentException("$key must be an integer.");
        }
        return $value;
    }

    /** @param array<string,mixed> $values */
    private static function string(
        array $values,
        string $key,
        string $wireKey,
        string $default,
    ): string {
        $value = $values[$key] ?? ($values[$wireKey] ?? $default);
        if (!is_string($value)) {
            throw new \InvalidArgumentException("$key must be a string.");
        }
        return $value;
    }

    /** @param array<string,mixed> $values */
    private static function boolean(
        array $values,
        string $key,
        string $wireKey,
        bool $default,
    ): bool {
        $value = $values[$key] ?? ($values[$wireKey] ?? $default);
        if (!is_bool($value)) {
            throw new \InvalidArgumentException("$key must be a boolean.");
        }
        return $value;
    }

    /** @param array<string,mixed> $values @return list<int> */
    private static function ids(array $values): array
    {
        $ids = $values["cardSetIds"] ?? ($values["css"] ?? []);
        if (!is_array($ids) || !array_is_list($ids)) {
            throw new \InvalidArgumentException("cardSetIds must be a list.");
        }
        return $ids;
    }
}
