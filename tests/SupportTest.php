<?php
declare(strict_types=1);

namespace Pyx\Tests;

use PHPUnit\Framework\TestCase;
use Pyx\Support\Config;
use Pyx\Support\DeckLoader;

final class SupportTest extends TestCase
{
    public function testCallTextRendersBlanksAndSuppressesPunctuationTrailingBlank(): void
    {
        self::assertSame('Why is _ better than _?', DeckLoader::callText(['Why is ', ' better than ', '?']));
        self::assertSame('Where is my super suit?', DeckLoader::callText(['Where is my super suit?', '']));
    }

    public function testNormalizeEscapesCustomContentAndRejectsBadWatermarks(): void
    {
        $deck = DeckLoader::normalize(json_encode([
            'name' => '<b>Deck</b>',
            'description' => '<script>alert(1)</script>',
            'watermark' => 'TEST1',
            'calls' => [['text' => ['Prompt <x>', '.']]],
            'responses' => [['text' => ['<img src=x>']]],
        ], JSON_THROW_ON_ERROR));

        self::assertSame('&lt;b&gt;Deck&lt;/b&gt;', $deck['name']);
        self::assertSame('Prompt &lt;x&gt;_.', $deck['calls'][0]['text'][0] . '_' . $deck['calls'][0]['text'][1]);
        self::assertSame('&lt;img src=x&gt;', $deck['responses'][0]['text'][0]);

        $this->expectException(\InvalidArgumentException::class);
        DeckLoader::normalize(json_encode([
            'name' => 'Bad',
            'watermark' => 'bad',
            'calls' => [],
            'responses' => [],
        ], JSON_THROW_ON_ERROR));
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
}
