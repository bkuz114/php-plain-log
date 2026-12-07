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

/**
 * Create a fresh temp directory and return its path. Caller is responsible
 * for cleanup via removeTree().
 */
function makeTempDir(): string
{
    $dir = sys_get_temp_dir() . '/plainlog_test_' . bin2hex(random_bytes(6));
    if (!mkdir($dir, 0777, true) && !is_dir($dir)) {
        throw new RuntimeException("could not create temp dir '{$dir}'");
    }
    return $dir;
}

/** Recursively remove a directory and its contents. */
function removeTree(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    foreach (scandir($dir) as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $path = $dir . '/' . $entry;
        is_dir($path) ? removeTree($path) : @unlink($path);
    }
    @rmdir($dir);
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

// --- FileHandler createParents / throwOnCreateFailure ---------------------

check('createParents false does not create a missing directory', function (): void {
    $root = makeTempDir();
    try {
        $path = $root . '/missing/app.log';
        new FileHandler($path, createParents: false);
        assertTrue(!is_dir(dirname($path)), 'parent directory must not be created');
        assertTrue(!file_exists($path), 'file must not be created');
    } finally {
        removeTree($root);
    }
});

check('createParents true creates the parent chain and the file', function (): void {
    $root = makeTempDir();
    try {
        $path = $root . '/a/b/c/app.log';
        new FileHandler($path, createParents: true, throwOnCreateFailure: true);
        assertTrue(is_dir(dirname($path)), 'parent chain must be created');
        assertTrue(file_exists($path), 'file must be created');
        assertTrue(filesize($path) === 0, 'created file must be empty');
    } finally {
        removeTree($root);
    }
});

check('createParents true is a no-op when the path already exists', function (): void {
    $root = makeTempDir();
    try {
        $path = $root . '/app.log';
        file_put_contents($path, "existing\n");
        new FileHandler($path, createParents: true, throwOnCreateFailure: true);
        assertTrue(file_get_contents($path) === "existing\n", 'existing file must not be touched');
    } finally {
        removeTree($root);
    }
});

check('createParents true throws RuntimeException on create failure (throwOnCreateFailure true)', function (): void {
    // A path under an existing regular file cannot be a directory: mkdir fails.
    $root = makeTempDir();
    try {
        $blocker = $root . '/blocker';
        file_put_contents($blocker, 'x');
        $path = $blocker . '/app.log';

        $threw = false;
        try {
            new FileHandler($path, createParents: true, throwOnCreateFailure: true);
        } catch (RuntimeException $e) {
            $threw = true;
            assertTrue(str_contains($e->getMessage(), 'failed to create directory'), 'exception names the failed operation');
        }
        assertTrue($threw, 'expected RuntimeException on create failure');
    } finally {
        removeTree($root);
    }
});

check('createParents true reports instead of throwing (throwOnCreateFailure false)', function (): void {
    $root = makeTempDir();
    try {
        $blocker = $root . '/blocker';
        file_put_contents($blocker, 'x');
        $path = $blocker . '/app.log';

        $warnings = [];
        set_error_handler(function (int $errno, string $errstr) use (&$warnings): bool {
            if ($errno === E_USER_WARNING) {
                $warnings[] = $errstr;
            }
            return true;
        });
        $prevLog = ini_set('error_log', $root . '/reports.log');
        try {
            new FileHandler($path, createParents: true, throwOnCreateFailure: false);
        } finally {
            restore_error_handler();
            if ($prevLog !== false) {
                ini_set('error_log', $prevLog);
            }
        }

        assertTrue(count($warnings) === 1, 'expected exactly 1 E_USER_WARNING, got ' . count($warnings));
        assertTrue(str_contains($warnings[0], 'failed to create directory'), 'warning names the failed operation');
    } finally {
        removeTree($root);
    }
});

check('createParents false leaves a missing directory to the write path', function (): void {
    // No createParents: construction succeeds silently; the missing parent is
    // not an error until a write is attempted (tested in the report suite).
    $root = makeTempDir();
    try {
        $path = $root . '/missing/app.log';
        $handler = new FileHandler($path, createParents: false);
        assertTrue($handler instanceof FileHandler, 'construction must succeed');
        assertTrue(!is_dir(dirname($path)), 'parent must still be absent after construction');
    } finally {
        removeTree($root);
    }
});

// --- Summary -------------------------------------------------------------

echo "\n========================\n";
echo "Passed: {$passed}   Failed: {$failed}\n";
exit($failed === 0 ? 0 : 1);
