<?php

declare(strict_types=1);

namespace IndianOpinion\PromptLibrary\Tests\Database;

use IndianOpinion\PromptLibrary\Tests\Stubs\State;
use IndianOpinion\PromptLibrary\WordPress\Schema;

/**
 * Runs the plugin's own SQL on a real MySQL or MariaDB through WordPress
 * core's wpdb class, so what query() returns is what a real site sees.
 * Skips unless tests/stubs/database-bootstrap.php found a WordPress
 * directory and a server is configured.
 */
abstract class DatabaseTestCase extends \PHPUnit\Framework\TestCase
{
    protected const PREFIX = 'promptlibtest_';

    protected \wpdb $db;

    protected function setUp(): void
    {
        parent::setUp();
        $host = (string) getenv('PROMPTLIB_TEST_DB_HOST');
        if (!PROMPTLIB_TEST_CORE_WPDB || $host === '') {
            self::markTestSkipped('Set PROMPTLIB_TEST_WP_DIR and PROMPTLIB_TEST_DB_HOST to run the database suite.');
        }
        State::reset(false);
        $this->db = new \wpdb(
            (string) (getenv('PROMPTLIB_TEST_DB_USER') ?: 'root'),
            (string) getenv('PROMPTLIB_TEST_DB_PASS'),
            (string) (getenv('PROMPTLIB_TEST_DB_NAME') ?: 'promptlib_test'),
            $host
        );
        if (!$this->db->ready) {
            self::fail('Could not connect to the database server at ' . $host . '.');
        }
        $this->db->set_prefix(self::PREFIX);
        $GLOBALS['wpdb'] = $this->db;
        $this->dropTables();
        foreach (Schema::createStatements() as $sql) {
            self::assertTrue($this->db->query($sql), (string) $this->db->last_error);
        }
    }

    protected function tearDown(): void
    {
        if (isset($this->db)) {
            $this->dropTables();
            $this->db->close();
        }
        unset($GLOBALS['wpdb']);
        parent::tearDown();
    }

    /** The server, for the record in the test output. */
    protected function server(): string
    {
        return (string) $this->db->get_var('SELECT VERSION()');
    }

    private function dropTables(): void
    {
        foreach (array_keys(Schema::expectedColumns()) as $suffix) {
            $this->db->query('DROP TABLE IF EXISTS `' . self::PREFIX . $suffix . '`');
        }
        $this->db->query('DROP TABLE IF EXISTS `' . self::PREFIX . 'options`');
    }
}
