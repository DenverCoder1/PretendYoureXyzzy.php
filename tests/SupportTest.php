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
        self::assertSame('Why is ________ better than ________?', DeckLoader::callText(['Why is ', ' better than ', '?']));
        self::assertSame('Where is my super suit?', DeckLoader::callText(['Where is my super suit?', '']));
    }

    public function testNormalizeCleansCustomContentAndRejectsBadWatermarks(): void
    {
        $deck = DeckLoader::normalize(json_encode([
            'name' => '<b>Deck</b>',
            'description' => '<script>alert(1)</script>',
            'watermark' => 'TEST1',
            'calls' => [['text' => ['Prompt &quot;<x>&quot; _', '.']]],
            'responses' => [['text' => ['&lt;img src=x&gt;']]],
        ], JSON_THROW_ON_ERROR));

        self::assertSame('<b>Deck</b>', $deck['name']);
        self::assertSame('Prompt "<x>" ________.', $deck['calls'][0]['text'][0] . $deck['calls'][0]['text'][1]);
        self::assertSame('<img src=x>', $deck['responses'][0]['text'][0]);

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
}
