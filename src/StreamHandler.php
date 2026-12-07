<?php

declare(strict_types=1);

require_once __DIR__ . '/AbstractHandler.php';
require_once __DIR__ . '/Level.php';

/**
 * StreamHandler.php — a handler that writes to the SAPI log.
 *
 * WHAT THIS IS
 *   A concrete LogHandler (via AbstractHandler) that writes each rendered line
 *   to the SAPI's configured log destination via error_log($line, 0).
 *   Construction validates threshold/format/context via the parent constructor.
 *
 * WHAT THIS IS NOT
 *   Not a file handler — it does not touch the filesystem, and "stream" here
 *   means the SAPI's log destination, not an fopen() stream. It does not need
 *   write-failure reporting: message_type 0 has no silent-failure mode to guard
 *   against, unlike message_type 3 (write to file). It inherits all gating and
 *   rendering from AbstractHandler.
 *
 * WHO USES IT
 *   - PlainLog: dispatches records to it like any other handler.
 *   - Tests: capture its output by redirecting error_log (ini_set) and/or a
 *     scoped error handler.
 *
 * THE ONE THING TO KNOW
 *   write() is one line: error_log($line, 0). Everything destination-specific
 *   about this handler is that it has no destination-specific state. If you
 *   find yourself adding config here, ask whether it belongs in
 *   AbstractHandler (shared) instead.
 */
final class StreamHandler extends AbstractHandler
{
    /**
     * Validate and store the shared handler settings.
     *
     * @param string                  $threshold Handle this level and above. Default 'info'.
     * @param string                  $format    'simple' or 'json'. Default 'simple'.
     * @param array<array-key, mixed> $context   Handler context; overrides logger context on key collision.
     *
     * @throws InvalidArgumentException If threshold/format/context are invalid.
     */
    public function __construct(
        string $threshold = Level::INFO,
        string $format = 'simple',
        array $context = []
    ) {
        parent::__construct($threshold, $format, $context);
    }

    /**
     * Write one line to the SAPI log.
     */
    protected function write(string $line): void
    {
        error_log($line, 0);
    }
}
