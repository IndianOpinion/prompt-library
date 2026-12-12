<?php

declare(strict_types=1);

namespace IndianOpinion\PromptLibrary\Tests\Integration;

use IndianOpinion\PromptLibrary\Cli\Commands;
use IndianOpinion\PromptLibrary\Tests\TestCase;

/**
 * WP-CLI with --user applies the named user's capabilities; without --user
 * it is trusted like the shell (issue 18).
 */
final class CliCapabilityTest extends TestCase
{
    private string $dir;
    /** @var list<string> */
    private array $err = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/promptlib-clicap-' . getmypid();
        if (!is_dir($this->dir)) {
            mkdir($this->dir);
        }
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
        parent::tearDown();
    }

    private function cli(): Commands
    {
        return new Commands($this->plugin, static function (string $l): void {
        }, function (string $l): void {
            $this->err[] = $l;
        });
    }

    public function testANamedUserWithoutTheCapabilityChangesNothing(): void
    {
        $id = $this->publishedTemplate();
        $this->plugin->publisher->publishDefinition($id, 'summary', $this->definition(['system' => 'Second.']), 'Second.', false, true, self::ADMIN);
        file_put_contents($this->dir . '/next.json', (string) json_encode($this->definition(['system' => 'Third.'])));
        self::assertSame(0, $this->cli()->dispatch('export', ['summary'], ['dir' => $this->dir]));
        $draft = $this->plugin->templates->draft($id);

        wp_set_current_user(self::AUTHOR);
        $cli = $this->cli();
        self::assertSame(1, $cli->dispatch('set-live', ['summary', '2'], []));
        self::assertStringContainsString('[promptlib_forbidden]', (string) end($this->err));
        self::assertSame(1, $cli->dispatch('publish', ['summary'], ['from' => $this->dir . '/next.json', 'note' => 'Third.']));
        self::assertSame(1, $cli->dispatch('import', [$this->dir . '/summary.json'], []));
        self::assertSame(1, $cli->dispatch('export', ['summary'], ['dir' => $this->dir, 'with-draft' => true]));
        self::assertSame(1, $cli->dispatch('show', ['summary'], []));
        self::assertSame(1, $cli->dispatch('render', ['summary'], ['values' => $this->dir . '/next.json']));
        self::assertSame(1, $cli->dispatch('list', [], []));

        self::assertSame(1, $this->plugin->templates->live($id));
        self::assertSame(2, $this->plugin->versions->highestNumber($id));
        self::assertSame($draft, $this->plugin->templates->draft($id));
    }

    public function testShellAndCapableUsersStillWork(): void
    {
        $id = $this->publishedTemplate();
        $this->plugin->publisher->publishDefinition($id, 'summary', $this->definition(['system' => 'Second.']), 'Second.', false, true, self::ADMIN);

        wp_set_current_user(0);
        self::assertSame(0, $this->cli()->dispatch('set-live', ['summary', '2'], []), implode("\n", $this->err));
        self::assertSame(2, $this->plugin->templates->live($id));

        wp_set_current_user(self::EDITOR);
        self::assertSame(0, $this->cli()->dispatch('set-live', ['summary', '1'], []), implode("\n", $this->err));
        self::assertSame(1, $this->plugin->templates->live($id));
    }
}
