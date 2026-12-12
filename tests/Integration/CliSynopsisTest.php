<?php

declare(strict_types=1);

namespace IndianOpinion\PromptLibrary\Tests\Integration;

use IndianOpinion\PromptLibrary\Cli\Command;
use IndianOpinion\PromptLibrary\Cli\Commands;
use IndianOpinion\PromptLibrary\Tests\TestCase;

/**
 * The WP-CLI synopsis in the Command docblocks, and the README example that
 * publishes and renders the bundled example files (issue 15).
 */
final class CliSynopsisTest extends TestCase
{
    /**
     * WP-CLI reads each docblock's OPTIONS lines with its SynopsisParser and
     * refuses a token it cannot classify ("invalid synopsis part"), which
     * then makes the parameter unknown. This follows that parser's rules:
     * a placeholder is letters, digits, '-', '_', '|' or ','. No dot.
     */
    public function testEveryOptionLineIsAValidSynopsisToken(): void
    {
        $checked = 0;
        foreach ((new \ReflectionClass(Command::class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            $doc = (string) $method->getDocComment();
            if (!str_contains($doc, '## OPTIONS')) {
                continue;
            }
            foreach (explode("\n", $doc) as $line) {
                $token = trim(ltrim(trim($line), '*'));
                if ($token === '' || !in_array($token[0], ['<', '[', '-'], true)) {
                    continue;
                }
                self::assertNotSame('unknown', self::classify($token), $method->getName() . ': ' . $token);
                $checked++;
            }
        }
        self::assertGreaterThan(10, $checked);
    }

    /** The two commands in the README run with the bundled example files. */
    public function testReadmeExampleFilesPublishAndRender(): void
    {
        $examples = dirname(__DIR__, 2) . '/examples';
        $out = [];
        $err = [];
        $cli = new Commands($this->plugin, static function (string $l) use (&$out): void {
            $out[] = $l;
        }, static function (string $l) use (&$err): void {
            $err[] = $l;
        });

        self::assertSame(0, $cli->dispatch('publish', ['example-summary'], ['from' => $examples . '/definitions/summary.json', 'note' => 'first version']), implode("\n", $err));
        self::assertSame(1, promptlib_get('example-summary')->version());
        self::assertSame(0, $cli->dispatch('render', ['example-summary'], ['values' => $examples . '/values.json']), implode("\n", $err));
        $printed = implode("\n", $out);
        self::assertStringContainsString('--- system ---', $printed);
        self::assertStringContainsString('You summarise texts accurately.', $printed);
        self::assertStringContainsString('An example title', $printed);

        // A second publish of the same file is a normal "no changes" refusal.
        self::assertSame(1, $cli->dispatch('publish', ['example-summary'], ['from' => $examples . '/definitions/summary.json', 'note' => 'again']));
        self::assertStringContainsString('[promptlib_no_changes]', (string) end($err));
    }

    /** A refused publish to a new slug leaves no template behind. */
    public function testRefusedPublishToANewSlugCreatesNothing(): void
    {
        $examples = dirname(__DIR__, 2) . '/examples';
        $err = [];
        $cli = new Commands($this->plugin, static function (string $l): void {
        }, static function (string $l) use (&$err): void {
            $err[] = $l;
        });

        self::assertSame(1, $cli->dispatch('publish', ['example-summary'], ['from' => $examples . '/definitions/summary.json', 'note' => '']));
        self::assertStringContainsString('[promptlib_note]', (string) end($err));
        self::assertNull($this->plugin->templates->locate('example-summary'));
    }

    /** The token classes of WP-CLI's SynopsisParser::classify_token(). */
    private static function classify(string $token): string
    {
        $optional = str_starts_with($token, '[') && str_ends_with($token, ']');
        if ($optional) {
            $token = substr($token, 1, -1);
        }
        if (str_ends_with($token, '...')) {
            $token = substr($token, 0, -3);
        }
        $name = '([a-z-_0-9]+)';
        $value = '([a-zA-Z-_|,0-9]+)';
        if ($token === '--<field>=<value>') {
            return 'generic';
        }
        if (preg_match("/^<($value)>$/", $token) === 1) {
            return 'positional';
        }
        if (preg_match("/^--(?:\\[no-\\])?$name/", $token, $m) === 1) {
            $rest = substr($token, strlen($m[0]));
            if ($rest === '') {
                return 'flag';
            }
            if (str_starts_with($rest, '[') && str_ends_with($rest, ']')) {
                $rest = substr($rest, 1, -1);
            }

            return preg_match("/^=<$value>$/", $rest) === 1 ? 'assoc' : 'unknown';
        }

        return 'unknown';
    }
}
