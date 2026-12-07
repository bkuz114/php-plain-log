<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/PlainLog.php';
require_once __DIR__ . '/../src/FileHandler.php';
require_once __DIR__ . '/../src/StreamHandler.php';

/**
 * Validation tests: construction-time behavior of PlainLog and the handlers.
 *
 * Run: php test_plainlog_validation.php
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

function assertTrue(bool $cond, string $msg = 'assertion failed'): void
{
    if (!$cond) {
        throw new RuntimeException($msg);
    }
}

function assertThrows(callable $fn, string $messageFragment, string $name): void
{
    try {
        $fn();
    } catch (InvalidArgumentException $e) {
        if (!str_contains($e->getMessage(), $messageFragment)) {
            throw new RuntimeException(
                "{$name}: expected message containing '{$messageFragment}', got '{$e->getMessage()}'"
            );
        }
        return;
    }
    throw new RuntimeException("{$name}: expected InvalidArgumentException, none thrown");
}

echo "PlainLog validation tests\n";
echo "========================\n";

// --- Valid configurations construct without error -------------------------

check('mixed handler list constructs', function (): void {
    new PlainLog([
        new StreamHandler(threshold: 'warning'),
        new FileHandler('/tmp/a.log', threshold: 'info'),
        new FileHandler('/tmp/b.log', threshold: 'debug', format: 'json'),
    ], ['request_id' => 'abc123']);
    assertTrue(true);
});

check('empty handler list is a no-op logger', function (): void {
    $log = new PlainLog([]);
    $log->critical('should go nowhere');
    assertTrue(true);
});

// --- Handler threshold / format validation -------------------------------

check('unknown threshold throws', function (): void {
    assertThrows(
        fn () => new StreamHandler(threshold: 'verbose'),
        "unknown level 'verbose'",
        'unknown threshold (stream)'
    );
});

check('unknown threshold throws on FileHandler', function (): void {
    assertThrows(
        fn () => new FileHandler('/tmp/a.log', threshold: 'verbose'),
        "unknown level 'verbose'",
        'unknown threshold (file)'
    );
});

check('unknown format throws', function (): void {
    assertThrows(
        fn () => new StreamHandler(format: 'xml'),
        "unknown format 'xml'",
        'unknown format'
    );
});

// --- File path validation ------------------------------------------------

check('file handler empty path throws', function (): void {
    assertThrows(
        fn () => new FileHandler(''),
        'must be a non-empty absolute path',
        'empty path'
    );
});

check('file handler relative path throws', function (): void {
    assertThrows(
        fn () => new FileHandler('logs/a.log'),
        'must be a non-empty absolute path',
        'relative path'
    );
});

check('absolute path forms accepted (unix, drive, UNC)', function (): void {
    foreach (['/var/log/a.log', 'C:\\logs\\a.log', 'C:/logs/a.log', '\\\\server\\share\\a.log'] as $path) {
        new FileHandler($path);
    }
    assertTrue(true);
});

// --- Context validation --------------------------------------------------

check('non-string context key throws (logger)', function (): void {
    assertThrows(
        fn () => new PlainLog([], [0 => 'x']),
        'context keys must be strings',
        'non-string context key (logger)'
    );
});

check('non-string context key throws (handler)', function (): void {
    assertThrows(
        fn () => new StreamHandler(context: [0 => 'x']),
        'context keys must be strings',
        'non-string context key (handler)'
    );
});

check('reserved context key throws', function (): void {
    assertThrows(
        fn () => new StreamHandler(context: ['message' => 'shadow']),
        "context key 'message' is reserved",
        'reserved context key'
    );
});

// --- Handler-list validation ---------------------------------------------

check('non-handler in handler list throws', function (): void {
    assertThrows(
        fn () => new PlainLog(['not a handler']),
        'must implement LogHandler',
        'non-handler element'
    );
});

// --- Summary -------------------------------------------------------------

echo "\n========================\n";
echo "Passed: {$passed}   Failed: {$failed}\n";
exit($failed === 0 ? 0 : 1);
