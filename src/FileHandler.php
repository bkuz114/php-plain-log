<?php

declare(strict_types=1);

require_once __DIR__ . '/AbstractHandler.php';
require_once __DIR__ . '/Level.php';
require_once __DIR__ . '/Reporter.php';

/**
 * FileHandler.php — a handler that appends to an absolute file path.
 *
 * WHAT THIS IS
 *   A concrete LogHandler (via AbstractHandler) that writes each rendered line
 *   to a file, one line per record, appending with FILE_APPEND | LOCK_EX.
 *   Construction validates the path (non-empty, absolute) and the shared
 *   threshold/format/context via the parent constructor. Writing is lazy: no
 *   file is opened or created at construction; the file is created by the first
 *   successful append (file_put_contents creates it if missing).
 *
 * WHAT THIS IS NOT
 *   Not a directory creator. It does not create missing parent directories; a
 *   missing directory is a reported write failure, not something the handler
 *   silently conjures. Not a rotator — rotation is the OS's job (e.g.
 *   logrotate). Not a path resolver — relative paths are rejected at
 *   construction because PHP resolves them against the process CWD, which is
 *   not predictable across CLI/web/shutdown.
 *
 * WHO USES IT
 *   - PlainLog: dispatches records to it like any other handler.
 *   - Tests: construct it with a real absolute path under a temp dir.
 *
 * THE ONE THING TO KNOW
 *   A failed write — open failure (missing dir, permissions, no space) or a
 *   short write — is reported via Reporter on both channels, with the affected
 *   line preserved, and never throws. The write path is the only place this
 *   handler does anything destination-specific; everything else is inherited.
 */
final class FileHandler extends AbstractHandler
{
    /** @var string Absolute file path. */
    private string $path;

    /**
     * Validate the path and the shared settings, then store them.
     *
     * The path is validated first (destination-specific config), then the
     * shared threshold/format/context are validated by the parent constructor.
     *
     * @param string                  $path      Absolute file path.
     * @param string                  $threshold Handle this level and above. Default 'info'.
     * @param string                  $format    'simple' or 'json'. Default 'simple'.
     * @param array<array-key, mixed> $context   Handler context; overrides logger context on key collision.
     *
     * @throws InvalidArgumentException If the path is not absolute, or threshold/format/context are invalid.
     */
    public function __construct(
        string $path,
        string $threshold = Level::INFO,
        string $format = 'simple',
        array $context = []
    ) {
        if ($path === '' || !self::isAbsolutePath($path)) {
            throw new InvalidArgumentException(sprintf(
                "PlainLog: FileHandler path must be a non-empty absolute path; got '%s'.",
                $path
            ));
        }
        $this->path = $path;

        parent::__construct($threshold, $format, $context);
    }

    /**
     * Append one line to the file.
     *
     * A short write or open failure is reported via Reporter with the line
     * preserved (no error thrown). Success is silent.
     */
    protected function write(string $line): void
    {
        // Add a newline at end of line (file_put_contents() writes bytes verbatim).
        // Use PHP_EOL, not \n, to keep file logs line-oriented on both Unix and Windows.
        $terminated = $line . PHP_EOL;
        $expected   = strlen($terminated);

        // Clear the process-wide "last error" so a failure below is this call's,
        // not a stale one from earlier.
        error_clear_last();

        // FILE_APPEND creates the file if missing; LOCK_EX holds an exclusive
        // lock so concurrent processes don't interleave bytes mid-line. The @
        // suppresses PHP's default warning; the failure is read back below and
        // reported through our own channels.
        $bytes = @file_put_contents($this->path, $terminated, FILE_APPEND | LOCK_EX);

        // If the write failed, capture PHP's own diagnosis of *why* before any
        // reporting happens. When file_put_contents() fails, PHP raises a warning
        // whose message names the failing operation and cause, e.g.
        //   "file_put_contents(/var/log/app.log): Failed to open stream: Permission denied"
        //   "file_put_contents(/var/log/app.log): No space left on device"
        // That message is stored process-wide as "the last error" and retrieved
        // by error_get_last(). It must be read NOW: Reporter::report() below calls
        // trigger_error() and error_log(), and those raise their own warnings,
        // overwriting the last error — reading afterward would return the reason
        // for the reporting, not the write.
        //
        // $bytes === false        => the file could not be opened at all (e.g. the
        //                            directory is unwritable or missing); nothing was written.
        // $bytes < $expected      => the write was cut short (e.g. disk filled
        //                            mid-line); the line is truncated.
        // $bytes === $expected    => success; no report.
        $failed = $bytes === false || $bytes < $expected;
        if ($failed) {
            // Capture the failure reason before reporting (see above).
            $reason = error_get_last()['message'] ?? 'unknown error';
            $detail = $bytes === false
                ? 'could not open or write'
                : sprintf('short write (%d of %d bytes)', $bytes, $expected);

            $description = "PlainLog: failed to write to file '{$this->path}': {$detail}: {$reason}";

            Reporter::report($description, $line);
        }
    }

    /**
     * Return true if the path is absolute (unix, Windows drive, or UNC).
     *
     * Syntactic check only: catches the common relative-path mistake; performs
     * no filesystem access (the target may not exist yet).
     */
    private static function isAbsolutePath(string $path): bool
    {
        // Unix, Windows drive, or Windows UNC.
        return (bool) preg_match('/^(?:\/|[A-Za-z]:[\\\\\/]|\\\\\\\\).*/', $path);
    }
}
