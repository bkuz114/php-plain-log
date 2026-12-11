<?php

declare(strict_types=1);

require_once __DIR__ . '/Level.php';
require_once __DIR__ . '/Formatter.php';
require_once __DIR__ . '/LogHandler.php';

/**
 * PlainLog.php — the logger. One call site, many destinations.
 *
 * WHAT THIS IS
 *   The class callers use. You construct it with a list of LogHandler objects
 *   (and optional logger-wide context), then call debug/info/warning/error/
 *   critical. Each call builds one record — {timestamp, level, message} — and
 *   hands it to every handler, in order. Each handler decides, from its own
 *   threshold/format/context, whether and how to write it.
 *
 * WHAT THIS IS NOT
 *   Not a handler and not a formatter. It does not know about files, formats,
 *   or destinations; it knows only the handler interface. It does not own
 *   per-destination settings — threshold/format/context are the handler's.
 *   It has no logger-wide level: every handler owns its own threshold. It is
 *   not a singleton and holds no global state.
 *
 * WHO USES IT
 *   - Application code: the only class a caller normally constructs and calls.
 *
 * THE ONE THING TO KNOW
 *   Logging never throws. The constructor validates configuration (handler
 *   types, context keys) and throws InvalidArgumentException on misconfig, but
 *   the level methods and everything they reach accept any value and never
 *   interrupt the caller. Unrenderable values are marked and reported by
 *   Formatter/Reporter, not thrown. A failed write is reported by the handler,
 *   not thrown. This split — throw at construction, never throw while logging —
 *   is the core contract of the library.
 */
final class PlainLog
{
    public const LEVEL_DEBUG    = Level::DEBUG;
    public const LEVEL_INFO     = Level::INFO;
    public const LEVEL_WARNING  = Level::WARNING;
    public const LEVEL_ERROR    = Level::ERROR;
    public const LEVEL_CRITICAL = Level::CRITICAL;

    /** @var LogHandler[] */
    private array $handlers;

    /** @var array<string, mixed> */
    private array $context;

    /** @var bool to determine if logging should be suppressed */
    private bool $incognito;

    /**
     * Validate handlers and logger context, then store them.
     *
     * Throws at construction on a non-handler or invalid context. Never throws
     * during logging.
     *
     * @param LogHandler[]            $handlers Handlers, in dispatch order.
     * @param bool                    $incognito if true, suppresses all log messages.
     * @param array<array-key, mixed> $context  Logger-wide context merged into every record.
     *
     * @throws InvalidArgumentException If a handler is not a LogHandler, or context is invalid.
     */
    public function __construct(array $handlers, array $context = [], bool $incognito = false)
    {
        foreach ($handlers as $handler) {
            if (!$handler instanceof LogHandler) {
                throw new InvalidArgumentException(
                    'PlainLog: every element of $handlers must implement LogHandler.'
                );
            }
        }
        $this->handlers = $handlers;
        $this->incognito = $incognito;
        $this->context  = Formatter::validateContext($context);
    }

    /** Emit a message at debug level. */
    public function debug($message): void
    {
        $this->emit(Level::DEBUG, $message);
    }

    /** Emit a message at info level. */
    public function info($message): void
    {
        $this->emit(Level::INFO, $message);
    }

    /** Emit a message at warning level. */
    public function warning($message): void
    {
        $this->emit(Level::WARNING, $message);
    }

    /** Emit a message at error level. */
    public function error($message): void
    {
        $this->emit(Level::ERROR, $message);
    }

    /** Emit a message at critical level. */
    public function critical($message): void
    {
        $this->emit(Level::CRITICAL, $message);
    }

    /**
     * Build one record and dispatch it to every handler.
     * Immediately returns if incognito is set.
     *
     * Never throws. Each handler gates itself; PlainLog does no level filtering.
     *
     * @param string $level   One of the Level::* constants.
     * @param mixed  $message Any value; unrenderable values are marked and reported downstream.
     */
    private function emit(string $level, $message): void
    {
        // print nothing if logger is in incognito mode.
        if ($this->incognito) {
            return;
        }

        $record = [
            'timestamp' => date('Y-m-d H:i:s'),
            'level'     => $level,
            'message'   => $message,
        ];

        $rank = Level::rank($level);

        foreach ($this->handlers as $handler) {
            $handler->handle($rank, $record, $this->context);
        }
    }
}
