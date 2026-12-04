<?php

declare(strict_types=1);

namespace IndianOpinion\PromptLibrary\Runner;

use IndianOpinion\PromptLibrary\WordPress\Clock;

/**
 * One run in flight per user, and a per-user rate (case 62).
 *
 * The lock is a row in the options table, not autoloaded, holding its expiry
 * time. It is written with SQL rather than add_option(), because core's
 * add_option() reads first and then writes with INSERT ... ON DUPLICATE KEY
 * UPDATE, so two requests that both pass the read can both "add" it (lesson
 * 9: no check-then-act). Taking the lock is one INSERT IGNORE, which succeeds
 * for exactly one request; taking over an expired lock is one conditional
 * UPDATE, which also succeeds for exactly one. A crashed request blocks a
 * user for at most the deadline plus 30 seconds.
 */
class RunGuard
{
    public function __construct(private readonly Clock $clock)
    {
    }

    public function acquire(int $userId, int $ttl): bool
    {
        global $wpdb;
        $name = self::lockName($userId);
        $now = $this->clock->timestamp();
        $expires = (string) ($now + $ttl);
        $options = $wpdb->options;

        $inserted = $wpdb->query($wpdb->prepare(
            "/*promptlib:lock.insert*/ INSERT IGNORE INTO {$options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
            $name,
            $expires
        ));
        if ((int) $inserted === 1) {
            return true;
        }

        // Held: take it over only if it has expired, in one statement.
        $taken = $wpdb->query($wpdb->prepare(
            "/*promptlib:lock.takeover*/ UPDATE {$options} SET option_value = %s WHERE option_name = %s AND CAST(option_value AS UNSIGNED) <= %d",
            $expires,
            $name,
            $now
        ));

        return (int) $taken === 1;
    }

    public function release(int $userId): void
    {
        delete_option(self::lockName($userId));
    }

    /**
     * Count one run against the per-minute rate; false when over it.
     *
     * This is a read then a write, so it must only be called while the
     * caller holds this user's lock from acquire(); the lock is what makes
     * it safe. Runner calls it right after acquire() (issue #8).
     */
    public function rate(int $userId, int $perMinute): bool
    {
        $bucket = (int) floor($this->clock->timestamp() / 60);
        $name = 'promptlib_rate_' . $userId . '_' . $bucket;
        $count = (int) get_transient($name);
        if ($count >= $perMinute) {
            return false;
        }
        set_transient($name, $count + 1, 120);

        return true;
    }

    public static function lockName(int $userId): string
    {
        return 'promptlib_lock_' . $userId;
    }
}
