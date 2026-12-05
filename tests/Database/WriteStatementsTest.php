<?php

declare(strict_types=1);

namespace IndianOpinion\PromptLibrary\Tests\Database;

use IndianOpinion\PromptLibrary\WordPress\CounterRepository;
use IndianOpinion\PromptLibrary\WordPress\RunRepository;
use IndianOpinion\PromptLibrary\WordPress\Schema;
use IndianOpinion\PromptLibrary\WordPress\VersionRepository;

/**
 * Every write the plugin sends through wpdb::query() must report its rows
 * affected. Core only counts them when the SQL begins with the verb, so a
 * statement that begins with a comment runs but reports 0.
 */
final class WriteStatementsTest extends DatabaseTestCase
{
    public function testVersionInsertReportsTheRowItWrote(): void
    {
        $versions = new VersionRepository();
        $created = '2026-12-05 10:00:00';

        $server = $this->server();

        // Read rows_affected before any other query: core's flush() resets it.
        self::assertTrue($versions->insertVersion(7, 'summary', 1, '{"a":1}', str_repeat('a', 64), 'One.', 1, $created), $server);
        self::assertSame(1, $this->db->rows_affected, $server);
        self::assertFalse($versions->insertVersion(7, 'summary', 1, '{"a":2}', str_repeat('b', 64), 'Same number.', 1, $created));
        self::assertTrue($versions->insertVersion(7, 'summary', 2, '{"a":3}', str_repeat('c', 64), 'Two.', 1, $created));
        self::assertSame(2, $versions->highestNumber(7));
        self::assertSame('2', (string) $this->db->get_var('SELECT COUNT(*) FROM ' . self::PREFIX . 'promptlib_versions'));
    }

    public function testVersionInsertKeepsDevanagariAndCjkText(): void
    {
        $versions = new VersionRepository();
        $definition = (string) json_encode(['system' => 'सारांश लिखें', 'user' => '要約してください'], JSON_UNESCAPED_UNICODE);

        self::assertTrue($versions->insertVersion(8, 'summary', 1, $definition, str_repeat('d', 64), 'हिन्दी और 中文', 1, '2026-12-05 10:00:00'));
        $row = $versions->find(8, 1);
        self::assertIsArray($row);
        self::assertSame($definition, (string) $row['definition']);
        self::assertSame('हिन्दी और 中文', (string) $row['note']);
    }

    public function testCounterReserveStopsExactlyAtTheCap(): void
    {
        $counters = new CounterRepository();
        $day = '2026-12-05';

        self::assertTrue($counters->reserve($day, CounterRepository::RUNS, 1, 2));
        self::assertTrue($counters->reserve($day, CounterRepository::RUNS, 1, 2));
        self::assertFalse($counters->reserve($day, CounterRepository::RUNS, 1, 2));
        self::assertSame(2, $counters->get($day, CounterRepository::RUNS));

        $counters->release($day, CounterRepository::RUNS, 1);
        self::assertSame(1, $counters->get($day, CounterRepository::RUNS));
        self::assertTrue($counters->reserve($day, CounterRepository::RUNS, 1, 2));

        $counters->release($day, CounterRepository::RUNS, 5);
        self::assertSame(0, $counters->get($day, CounterRepository::RUNS));
    }

    public function testCounterWithoutCapAlwaysAdds(): void
    {
        $counters = new CounterRepository();
        self::assertTrue($counters->reserve('2026-12-05', CounterRepository::COST, 250, 0));
        $counters->add('2026-12-05', CounterRepository::COST, 750);
        self::assertSame(1000, $counters->get('2026-12-05', CounterRepository::COST));
    }

    public function testPruneDeletesOnlyOldCounterAndRunRows(): void
    {
        $counters = new CounterRepository();
        $counters->add('2026-11-01', CounterRepository::RUNS, 3);
        $counters->add('2026-12-04', CounterRepository::RUNS, 4);
        $counters->prune('2026-12-05', 7);
        self::assertSame(0, $counters->get('2026-11-01', CounterRepository::RUNS));
        self::assertSame(4, $counters->get('2026-12-04', CounterRepository::RUNS));

        $runs = new RunRepository();
        foreach (['2026-10-01 00:00:00', '2026-12-01 00:00:00', '2026-12-02 00:00:00', '2026-12-03 00:00:00'] as $created) {
            self::assertGreaterThan(0, $runs->insert(['template_id' => 7, 'slug' => 'summary', 'user_id' => 1, 'status' => 'ok', 'created_at' => $created]));
        }
        $runs->prune('2026-11-05 00:00:00', 2);
        $left = $this->db->get_col('SELECT created_at FROM ' . self::PREFIX . 'promptlib_runs ORDER BY id');
        self::assertSame(['2026-12-02 00:00:00', '2026-12-03 00:00:00'], $left);
    }

    public function testDropRemovesTheTables(): void
    {
        Schema::drop();
        self::assertSame([], $this->db->get_col("SHOW TABLES LIKE '" . self::PREFIX . "promptlib\\_%'"));
    }
}
