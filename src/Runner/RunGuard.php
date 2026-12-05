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
 * user for at most the deadline plus 30 seconds. Release deletes the row only
 * while it still holds this request's expiry, so a request that overran its
 * lock cannot delete the lock another request took over.
 *
 * The rate is one options row per user holding "minute:count", raised by one
 * conditional UPDATE, so two requests at the limit cannot both pass.
 *
 * Every write puts its marker comment after the verb: core's wpdb::query()
 * reports rows affected only when the SQL begins with the verb. The rows use
 * autoload 'no', which every supported WordPress (6.4 and later) reads as not
 * autoloaded; 6.6 and later write 'off' themselves but still honour 'no'.
 */
class RunGuard
{
    /** @var array<int, string> user id => the expiry this request wrote */
    private array $held = [];

    public function __construct(private readonly Clock $clock)
    {
    }

    public function acquire(int $userId, int $ttl): bool
    {
        $now = $this->clock->timestamp();
        $expires = (string) ($now + $ttl);

        // If the row disappears between a failed INSERT and the takeover
        // (its holder released it), the UPDATE matches nothing: try the
        // INSERT once more before reporting the lock as busy.
        $got = $this->insertLock($userId, $expires)
            || $this->takeOverLock($userId, $expires, $now)
            || $this->insertLock($userId, $expires);
        if ($got) {
            $this->held[$userId] = $expires;
        }

        return $got;
    }

    public function release(int $userId): void
    {
        global $wpdb;
        if (!isset($this->held[$userId])) {
            return;
        }
        $wpdb->query($wpdb->prepare(
            "DELETE /*promptlib:lock.release*/ FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",
            self::lockName($userId),
            $this->held[$userId]
        ));
        unset($this->held[$userId]);
    }

    /**
     * Count one run against the per-minute rate; false when over it.
     *
     * One conditional UPDATE: it starts a new count when the stored minute is
     * not this one, and otherwise adds one only while the count is below the
     * limit. Of two requests at the limit minus one, exactly one passes
     * (issue #8).
     */
    public function rate(int $userId, int $perMinute): bool
    {
        global $wpdb;
        $name = self::rateName($userId);
        $minute = (string) intdiv($this->clock->timestamp(), 60);
        $options = $wpdb->options;

        $wpdb->query($wpdb->prepare(
            "INSERT /*promptlib:rate.ensure*/ IGNORE INTO {$options} (option_name, option_value, autoload) VALUES (%s, '0:0', 'no')",
            $name
        ));
        $taken = $wpdb->query($wpdb->prepare(
            "UPDATE /*promptlib:rate.take*/ {$options} SET option_value = IF(SUBSTRING_INDEX(option_value, ':', 1) = %s, CONCAT(%s, ':', CAST(SUBSTRING_INDEX(option_value, ':', -1) AS UNSIGNED) + 1), CONCAT(%s, ':1')) WHERE option_name = %s AND (SUBSTRING_INDEX(option_value, ':', 1) <> %s OR CAST(SUBSTRING_INDEX(option_value, ':', -1) AS UNSIGNED) < %d)",
            $minute,
            $minute,
            $minute,
            $name,
            $minute,
            $perMinute
        ));

        return (int) $taken === 1;
    }

    public static function lockName(int $userId): string
    {
        return 'promptlib_lock_' . $userId;
    }

    public static function rateName(int $userId): string
    {
        return 'promptlib_rate_' . $userId;
    }

    /**
     * One INSERT IGNORE; true when this request wrote the row. The same
     * arguments can give a different answer on a second call.
     *
     * @phpstan-impure
     */
    private function insertLock(int $userId, string $expires): bool
    {
        global $wpdb;
        $inserted = $wpdb->query($wpdb->prepare(
            "INSERT /*promptlib:lock.insert*/ IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
            self::lockName($userId),
            $expires
        ));

        return (int) $inserted === 1;
    }

    /**
     * Take the lock over only if it has expired, in one statement.
     *
     * @phpstan-impure
     */
    private function takeOverLock(int $userId, string $expires, int $now): bool
    {
        global $wpdb;
        $taken = $wpdb->query($wpdb->prepare(
            "UPDATE /*promptlib:lock.takeover*/ {$wpdb->options} SET option_value = %s WHERE option_name = %s AND CAST(option_value AS UNSIGNED) <= %d",
            $expires,
            self::lockName($userId),
            $now
        ));

        return (int) $taken === 1;
    }
}
