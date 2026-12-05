<?php

declare(strict_types=1);

namespace IndianOpinion\PromptLibrary\Tests\Database;

use IndianOpinion\PromptLibrary\Runner\RunGuard;
use IndianOpinion\PromptLibrary\WordPress\Clock;

/**
 * The run lock and the per-minute rate on a real server: each statement must
 * change the row it means to and report it through core's wpdb::query().
 * Two RunGuard objects stand for two requests; they run one after the other,
 * so this checks the statements and their return values, not a live race.
 */
final class RunGuardTest extends DatabaseTestCase
{
    private const USER = 7;

    private int $now = 1764900000;

    protected function setUp(): void
    {
        parent::setUp();
        // The core options table, as wp-admin/includes/schema.php creates it.
        self::assertTrue($this->db->query('CREATE TABLE `' . self::PREFIX . 'options` (
  option_id bigint(20) unsigned NOT NULL auto_increment,
  option_name varchar(191) NOT NULL default \'\',
  option_value longtext NOT NULL,
  autoload varchar(20) NOT NULL default \'yes\',
  PRIMARY KEY  (option_id),
  UNIQUE KEY option_name (option_name),
  KEY autoload (autoload)
) ' . $this->db->get_charset_collate()), (string) $this->db->last_error);
    }

    public function testOneOfTwoRequestsGetsTheLockAndAnExpiredLockIsTakenOverOnce(): void
    {
        $first = $this->guard();
        $second = $this->guard();

        self::assertTrue($first->acquire(self::USER, 90), $this->server());
        self::assertFalse($second->acquire(self::USER, 90), 'held and not expired');
        self::assertSame((string) ($this->now + 90), $this->option(RunGuard::lockName(self::USER)));
        self::assertSame('no', (string) $this->db->get_var($this->db->prepare('SELECT autoload FROM ' . self::PREFIX . 'options WHERE option_name = %s', RunGuard::lockName(self::USER))));

        $this->now += 91;
        self::assertTrue($second->acquire(self::USER, 90), 'expired: taken over');
        self::assertFalse($this->guard()->acquire(self::USER, 90), 'the takeover counts as held');

        // The overrunning first request must not delete the second's lock.
        $first->release(self::USER);
        self::assertSame((string) ($this->now + 90), $this->option(RunGuard::lockName(self::USER)));
        $second->release(self::USER);
        self::assertNull($this->option(RunGuard::lockName(self::USER)));
        self::assertTrue($this->guard()->acquire(self::USER, 90), 'free again');
    }

    public function testRateAllowsExactlyTheLimitEachMinute(): void
    {
        $first = $this->guard();
        $second = $this->guard();

        self::assertTrue($first->rate(self::USER, 2), $this->server());
        self::assertTrue($second->rate(self::USER, 2));
        self::assertFalse($first->rate(self::USER, 2));
        self::assertFalse($second->rate(self::USER, 2));
        self::assertSame(intdiv($this->now, 60) . ':2', $this->option(RunGuard::rateName(self::USER)));

        $this->now += 60;
        self::assertTrue($second->rate(self::USER, 2), 'a new minute starts a new count');
        self::assertSame(intdiv($this->now, 60) . ':1', $this->option(RunGuard::rateName(self::USER)));
        self::assertSame('1', (string) $this->db->get_var("SELECT COUNT(*) FROM " . self::PREFIX . "options WHERE option_name LIKE 'promptlib\\_rate\\_%'"), 'one row per user');
    }

    private function guard(): RunGuard
    {
        return new RunGuard(new class (fn (): int => $this->now) extends Clock {
            public function __construct(private readonly \Closure $time)
            {
            }

            public function now(): \DateTimeImmutable
            {
                return new \DateTimeImmutable('@' . ($this->time)());
            }
        });
    }

    private function option(string $name): ?string
    {
        $value = $this->db->get_var($this->db->prepare('SELECT option_value FROM ' . self::PREFIX . 'options WHERE option_name = %s', $name));

        return $value === null ? null : (string) $value;
    }
}
