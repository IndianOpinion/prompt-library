<?php

declare(strict_types=1);

namespace IndianOpinion\PromptLibrary\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Core's wpdb::query() (wp-includes/class-wpdb.php) returns rows affected
 * only when the SQL begins with INSERT, DELETE, UPDATE or REPLACE, so the
 * marker comment of a write must come after its verb. This scan covers the
 * statements the behaviour tests never reach.
 */
final class WriteStatementTest extends TestCase
{
    public function testNoStatementInSrcPutsTheMarkerBeforeAWriteVerb(): void
    {
        $offenders = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/src'));
        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }
            $code = (string) file_get_contents($file->getPathname());
            if (preg_match_all('#/\*promptlib:([a-z_.]+)\*/\s*(insert|update|delete|replace|create|alter|truncate|drop)\b#i', $code, $m) > 0) {
                foreach ($m[1] as $marker) {
                    $offenders[] = $file->getFilename() . ': ' . $marker;
                }
            }
        }

        self::assertSame([], $offenders);
    }
}
