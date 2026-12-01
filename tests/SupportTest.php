<?php
declare(strict_types=1);

namespace Pyx\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Pyx\Deck\CardSet;
use Pyx\Server\ClientIp;
use Pyx\Server\GameServer;
use Pyx\Server\UserSession;
use Pyx\Support\Config;
use Pyx\Support\DeckLoader;
use Pyx\Support\ErrorCode;
use Pyx\Support\PyxException;
use Workerman\Connection\TcpConnection;

final class SupportTest extends TestCase
{
    public function testClientIpUsesOnlyTheUntrustedEndOfForwardedChain(): void
    {
        self::assertSame(
            '203.0.113.7',
            ClientIp::fromHeaders('127.0.0.1', '198.51.100.2, 203.0.113.7, 127.0.0.1', ['127.0.0.1', '::1'])
        );
        self::assertSame(
            '127.0.0.1',
            ClientIp::fromHeaders('127.0.0.1', 'invalid', ['127.0.0.1', '::1'])
        );
    }

    public function testCallTextRendersBlanksAndSuppressesPunctuationTrailingBlank(): void
    {
        self::assertSame('Why is ________ better than ________?', DeckLoader::callText(['Why is ', ' better than ', '?']));
        self::assertSame('Where is my super suit?', DeckLoader::callText(['Where is my super suit?', '']));
    }

    public function testNormalizeCleansCustomContentAndRejectsBadWatermarks(): void
    {
        $deck = DeckLoader::normalize(json_encode([
            'name' => '<b>Deck</b>',
            'description' => '<script>alert(1)</script>',
            'watermark' => 'My Deck!',
            'calls' => [['text' => ['Prompt &quot;<x>&quot; _', '.']]],
            'responses' => [['text' => ['&lt;img src=x&gt;']]],
        ], JSON_THROW_ON_ERROR));

        self::assertSame('<b>Deck</b>', $deck['name']);
        self::assertSame('Prompt "<x>" ________.', $deck['calls'][0]['text'][0] . $deck['calls'][0]['text'][1]);
        self::assertSame('<img src=x>', $deck['responses'][0]['text'][0]);
    }

    public function testNormalizeAcceptsMultilingualWatermarksUpToTwentyCharacters(): void
    {
        foreach (['Café — Amis', '我的卡组', 'हिन्दी कार्ड!'] as $watermark) {
            $deck = DeckLoader::normalize(json_encode([
                'name' => 'International',
                'watermark' => $watermark,
                'calls' => [],
                'responses' => [],
            ], JSON_THROW_ON_ERROR));

            self::assertSame($watermark, $deck['watermark']);
        }
    }

    #[DataProvider('invalidWatermarks')]
    public function testNormalizeRejectsInvalidWatermarks(string $watermark): void
    {
        $this->expectException(\InvalidArgumentException::class);
        DeckLoader::normalize(json_encode([
            'name' => 'Bad',
            'watermark' => $watermark,
            'calls' => [],
            'responses' => [],
        ], JSON_THROW_ON_ERROR));
    }

    /** @return list<array{string}> */
    public static function invalidWatermarks(): array
    {
        return [
            'empty' => [''],
            'too long' => [str_repeat('a', 21)],
            'digit' => ['Deck 2'],
            'symbol' => ['Deck! 💩'],
            'line break' => ["Deck\nName"],
        ];
    }

    public function testCardSetEnforcesTheSameWatermarkRule(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new CardSet(1, 'Bad', '', 'Deck 2', [], []);
    }

    public function testPublicConfigParsesPresetDeckUrls(): void
    {
        $key = 'PRESET_DECK_URLS';
        $hadValue = array_key_exists($key, $_ENV);
        $previousValue = $_ENV[$key] ?? null;
        $_ENV[$key] = 'English,https://example.com/en.json; Hebrew,https://example.com/he.json';

        try {
            $config = Config::load(dirname(__DIR__), false);
            self::assertSame([
                ['name' => 'English', 'url' => 'https://example.com/en.json'],
                ['name' => 'Hebrew', 'url' => 'https://example.com/he.json'],
            ], $config->public()['presetDecks']);
        } finally {
            if ($hadValue) {
                $_ENV[$key] = $previousValue;
            } else {
                unset($_ENV[$key]);
            }
        }
    }

    public function testPublicConfigIncludesLogoPath(): void
    {
        $key = 'LOGO_PATH';
        $hadValue = array_key_exists($key, $_ENV);
        $previousValue = $_ENV[$key] ?? null;
        $_ENV[$key] = '/assets/branding/logo.png';

        try {
            $config = Config::load(dirname(__DIR__), false);
            self::assertSame('/assets/branding/logo.png', $config->public()['logoPath']);
        } finally {
            if ($hadValue) {
                $_ENV[$key] = $previousValue;
            } else {
                unset($_ENV[$key]);
            }
        }
    }

    public function testPublicConfigRejectsMalformedPresetDeckUrls(): void
    {
        $key = 'PRESET_DECK_URLS';
        $hadValue = array_key_exists($key, $_ENV);
        $previousValue = $_ENV[$key] ?? null;
        $_ENV[$key] = 'Missing URL';

        try {
            $config = Config::load(dirname(__DIR__), false);
            $this->expectException(\RuntimeException::class);
            $config->public();
        } finally {
            if ($hadValue) {
                $_ENV[$key] = $previousValue;
            } else {
                unset($_ENV[$key]);
            }
        }
    }

    public function testAdminLoginProtectsStatsAndActions(): void
    {
        $keys = [
            'ADMIN_IPS' => '127.0.0.1',
            'RESTRICT_ADMIN_IPS' => 'true',
            'ADMIN_PASSWORD' => 'correct horse battery staple',
        ];
        $previous = [];
        foreach ($keys as $key => $value) {
            $previous[$key] = [array_key_exists($key, $_ENV), $_ENV[$key] ?? null];
            $_ENV[$key] = $value;
        }

        try {
            $server = new GameServer(Config::load(dirname(__DIR__), false), dirname(__DIR__));
            $dispatch = new \ReflectionMethod($server, 'dispatch');
            $session = new UserSession('admin', 'session', 'cookie', 'persistent', '', false, '127.0.0.1', time());

            try {
                $dispatch->invoke($server, $session, 'server:stats', []);
                self::fail('Unauthenticated stats request succeeded.');
            } catch (PyxException $error) {
                self::assertSame(ErrorCode::AccessDenied, $error->error);
            }

            $result = $dispatch->invoke($server, $session, 'admin:login', [
                'password' => 'correct horse battery staple',
            ]);
            self::assertTrue($session->isAdmin);
            self::assertTrue($result['isAdmin']);
            self::assertArrayHasKey('memory', $dispatch->invoke($server, $session, 'server:stats', []));
        } finally {
            foreach ($previous as $key => [$hadValue, $value]) {
                if ($hadValue) {
                    $_ENV[$key] = $value;
                } else {
                    unset($_ENV[$key]);
                }
            }
        }
    }

    public function testAdminLoginRejectsWrongPasswordAndDisallowedIp(): void
    {
        $keys = [
            'ADMIN_IPS' => '127.0.0.1',
            'RESTRICT_ADMIN_IPS' => 'true',
            'ADMIN_PASSWORD' => 'secret',
        ];
        $previous = [];
        foreach ($keys as $key => $value) {
            $previous[$key] = [array_key_exists($key, $_ENV), $_ENV[$key] ?? null];
            $_ENV[$key] = $value;
        }

        try {
            $server = new GameServer(Config::load(dirname(__DIR__), false), dirname(__DIR__));
            $dispatch = new \ReflectionMethod($server, 'dispatch');
            foreach ([
                [new UserSession('wrong', 'session-1', 'cookie', 'persistent', '', false, '127.0.0.1', time()), 'wrong'],
                [new UserSession('remote', 'session-2', 'cookie', 'persistent', '', false, '192.0.2.1', time()), 'secret'],
            ] as [$session, $password]) {
                try {
                    $dispatch->invoke($server, $session, 'admin:login', ['password' => $password]);
                    self::fail('Invalid admin login succeeded.');
                } catch (PyxException $error) {
                    self::assertSame(ErrorCode::AccessDenied, $error->error);
                    self::assertFalse($session->isAdmin);
                }
            }
        } finally {
            foreach ($previous as $key => [$hadValue, $value]) {
                if ($hadValue) {
                    $_ENV[$key] = $value;
                } else {
                    unset($_ENV[$key]);
                }
            }
        }
    }

    public function testAdminLoginCanDisableIpRestriction(): void
    {
        $keys = [
            'ADMIN_IPS' => '127.0.0.1',
            'RESTRICT_ADMIN_IPS' => 'false',
            'ADMIN_PASSWORD' => 'secret',
        ];
        $previous = [];
        foreach ($keys as $key => $value) {
            $previous[$key] = [array_key_exists($key, $_ENV), $_ENV[$key] ?? null];
            $_ENV[$key] = $value;
        }

        try {
            $server = new GameServer(Config::load(dirname(__DIR__), false), dirname(__DIR__));
            $dispatch = new \ReflectionMethod($server, 'dispatch');
            $session = new UserSession('remote', 'session', 'cookie', 'persistent', '', false, '192.0.2.1', time());

            $result = $dispatch->invoke($server, $session, 'admin:login', ['password' => 'secret']);

            self::assertTrue($session->isAdmin);
            self::assertTrue($result['isAdmin']);
        } finally {
            foreach ($previous as $key => [$hadValue, $value]) {
                if ($hadValue) {
                    $_ENV[$key] = $value;
                } else {
                    unset($_ENV[$key]);
                }
            }
        }
    }

    public function testRegisterRestoresSessionFromCookieWhenPersistentIdIsMissing(): void
    {
        $server = new GameServer(Config::load(dirname(__DIR__), false), dirname(__DIR__));
        $connection = $this->createStub(TcpConnection::class);
        $connection->id = 42;
        $session = new UserSession('Remembered', 'session-id', 'cookie-hash', 'persistent-id', '', false, '127.0.0.1', time());

        $cardsLoaded = new \ReflectionProperty($server, 'cardsLoaded');
        $cardsLoaded->setValue($server, true);
        $sessions = new \ReflectionProperty($server, 'sessions');
        $sessions->setValue($server, [$session->sessionId => $session]);
        $connections = new \ReflectionProperty($server, 'connections');
        $connections->setValue($server, [
            $connection->id => ['cookieHash' => $session->cookieHash, 'ip' => $session->ip],
        ]);

        $register = new \ReflectionMethod($server, 'register');
        $result = $register->invoke($server, $connection, ['nickname' => $session->nickname]);

        self::assertSame($session->nickname, $result['nickname']);
        self::assertSame($session->persistentId, $result['persistentId']);
        self::assertSame([$connection], $session->connections());
    }

    public function testRegisterAllowsTheSameSessionFromDifferentTabs(): void
    {
        $server = new GameServer(Config::load(dirname(__DIR__), false), dirname(__DIR__));
        $first = $this->createStub(TcpConnection::class);
        $first->id = 42;
        $second = $this->createStub(TcpConnection::class);
        $second->id = 43;
        $session = new UserSession('Remembered', 'session-id', 'cookie-hash', 'persistent-id', '', false, '127.0.0.1', time());
        $session->connect('tab-one', $first);

        $cardsLoaded = new \ReflectionProperty($server, 'cardsLoaded');
        $cardsLoaded->setValue($server, true);
        $sessions = new \ReflectionProperty($server, 'sessions');
        $sessions->setValue($server, [$session->sessionId => $session]);
        $connections = new \ReflectionProperty($server, 'connections');
        $connections->setValue($server, [
            $second->id => ['cookieHash' => $session->cookieHash, 'ip' => $session->ip],
        ]);

        $register = new \ReflectionMethod($server, 'register');
        $register->invoke($server, $second, [
            'nickname' => $session->nickname,
            'persistentId' => $session->persistentId,
            'clientId' => 'tab-two-ok',
        ]);

        self::assertSame([$first, $second], $session->connections());
    }
}
