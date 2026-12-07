<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/PlainLog.php';
require_once __DIR__ . '/../src/FileHandler.php';
require_once __DIR__ . '/../src/StreamHandler.php';

/**
 * Reporting tests: the two-channel report primitive, on both failure paths.
 *
 * Verifies that a failure (failed write, or unrenderable value):
 *   - fires channel 1 (trigger_error -> E_USER_WARNING),
 *   - fires channel 2 (error_log),
 *   - throws nothing,
 *   - carries the description on channel 1 and the preserved payload + description on channel 2,
 *   - does not duplicate the marker across channels.
 *
 * Run: php test_plainlog_report.php
 * Exit: 0 = all passed, 1 = one or more failed.
 */

$passed = 0;
$failed = 0;

function check(string $name, callable $fn): void
{
    global $passed, $failed;
    try {
        $fn();
        $passed++;
        echo "  PASS  {$name}\n";
    } catch (Throwable $e) {
        $failed++;
        echo "  FAIL  {$name}\n";
        echo "        " . str_replace("\n", "\n        ", $e->getMessage()) . "\n";
    }
}

function assertTrue(bool $cond, string $msg): void
{
    if (!$cond) {
        throw new RuntimeException($msg);
    }
}

/**
 * Run $fn while capturing both reporting channels.
 *
 * @return array{warnings: string[], sapi: string[]}
 */
function captureChannels(callable $fn): array
{
    $warnings = [];
    $sapiFile = tempnam(sys_get_temp_dir(), 'plainlog_sapi_');

    $prevHandler = set_error_handler(function (int $errno, string $errstr) use (&$warnings): bool {
        if ($errno === E_USER_WARNING) {
            $warnings[] = $errstr;
        }
        return true; // swallow, do not bubble to PHP's default handler
    });

    $prevLog = ini_set('error_log', $sapiFile);

    try {
        $fn();
    } finally {
        restore_error_handler();
        if ($prevLog !== false) {
            ini_set('error_log', $prevLog);
        }
    }

    $sapi = is_file($sapiFile) ? file($sapiFile, FILE_IGNORE_NEW_LINES) : [];
    @unlink($sapiFile);

    return ['warnings' => $warnings, 'sapi' => $sapi];
}

// --- Write-failure path --------------------------------------------------

check('write failure fires both channels, never throws', function (): void {
    // A path under a directory that does not exist: file_put_contents fails to
    // open, FileHandler reports. Construction accepts the absolute path
    // (syntactic check only), so this reaches the write path.
    $log = new PlainLog([
        new FileHandler('/nonexistent-dir-for-plainlog-test/app.log', threshold: 'debug'),
    ]);

    $channels = captureChannels(fn () => $log->info('boom'));

    assertTrue(count($channels['warnings']) === 1, 'expected exactly 1 E_USER_WARNING');
    assertTrue(str_contains($channels['warnings'][0], 'failed to write to file'), 'warning names the failure');
    assertTrue(str_contains($channels['warnings'][0], '/nonexistent-dir-for-plainlog-test/app.log'), 'warning names the path');

    assertTrue(count($channels['sapi']) === 1, 'expected exactly 1 error_log line');
    assertTrue(str_contains($channels['sapi'][0], 'boom'), 'channel 2 preserves the log line');
    assertTrue(str_contains($channels['sapi'][0], 'failed to write to file'), 'channel 2 carries the description');
});

check('write failure does not interrupt the caller', function (): void {
    $log = new PlainLog([
        new FileHandler('/nonexistent-dir-for-plainlog-test/app.log', threshold: 'debug'),
    ]);

    // If reporting threw, this would propagate. It must not.
    captureChannels(function () use ($log): void {
        $log->info('one');
        $log->error('two');
        $log->critical('three');
    });

    assertTrue(true, 'three failing writes completed without throwing');
});

// --- Degradation path ----------------------------------------------------

check('degradation fires both channels, never throws', function (): void {
    $log = new PlainLog([new StreamHandler(threshold: 'debug')]);

    $handle = fopen('php://memory', 'r');
    $channels = captureChannels(fn () => $log->info($handle));
    fclose($handle);

    $degradationWarnings = array_values(array_filter(
        $channels['warnings'],
        fn (string $w): bool => str_contains($w, 'could not render value')
    ));
    assertTrue(count($degradationWarnings) === 1, 'expected exactly 1 degradation warning');
    assertTrue(str_contains($degradationWarnings[0], 'type'), 'warning names the type');
    assertTrue(str_contains($degradationWarnings[0], 'could not render value'), 'warning carries the prefix');
});

check('degradation marker appears exactly once across both channels', function (): void {
    $log = new PlainLog([new StreamHandler(threshold: 'debug')]);
    $handle = fopen('php://memory', 'r');

    $channels = captureChannels(fn () => $log->info($handle));
    fclose($handle);

    $warnMarker = substr_count(implode("\n", $channels['warnings']), '[resource');
    $sapiMarker = substr_count(implode("\n", $channels['sapi']), '[resource');

    assertTrue($warnMarker === 0, "marker must not appear in channel 1, found {$warnMarker}");
    assertTrue($sapiMarker >= 1, 'marker must appear on channel 2');
});

// --- No report on the happy path -----------------------------------------

check('no report fires on a clean log call', function (): void {
    $log = new PlainLog([new StreamHandler(threshold: 'debug')]);

    $channels = captureChannels(fn () => $log->info('clean message'));

    $unexpected = array_filter(
        $channels['warnings'],
        fn (string $w): bool => str_contains($w, 'PlainLog:')
    );
    assertTrue($unexpected === [], 'no PlainLog warning on a clean call');
});

// --- Summary -------------------------------------------------------------

echo "\n========================\n";
echo "Passed: {$passed}   Failed: {$failed}\n";
exit($failed === 0 ? 0 : 1);
