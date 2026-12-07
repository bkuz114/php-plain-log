<?php

declare(strict_types=1);

require_once __DIR__ . '/Reporter.php';

/**
 * Formatter.php — rendering and context handling. Shared by all handlers.
 *
 * WHAT THIS IS
 *   Turns a record (plus merged context) into a string. Two output formats:
 *     simple — one human-readable line:
 *              [timestamp] [LEVEL] message key=value key=value
 *     json   — one JSON object per line: {timestamp, level, message, context?}
 *   Also provides flatten(): single-line rendering of an arbitrary value, with
 *   a marker + report for anything that cannot be rendered cleanly.
 *   Also provides mergeContext() and validateContext(): the context rules
 *   shared by PlainLog and every handler.
 *
 * WHAT THIS IS NOT
 *   Not a handler, not a logger. It holds no state and does no I/O — except
 *   that flatten() reports unrenderable values via Reporter (the one side
 *   effect, and deliberate: degradation is never silent). It does not gate
 *   levels or decide whether a record should be written; that is the handler's
 *   job, upstream of this class.
 *
 * WHO USES IT
 *   - AbstractHandler: calls simple()/json() to render, mergeContext() to
 *     combine logger + handler context, and validateContext() at construction.
 *   - PlainLog: calls validateContext() on its own constructor context.
 *   - Formatter::flatten is used internally by simple() and is the single
 *     place an unrenderable value is marked and reported.
 *
 * THE ONE THING TO KNOW
 *   flatten() never throws. A value that cannot be rendered (resource, closure,
 *   invalid UTF-8, recursion) becomes a marker like "[object Foo]" or
 *   "[resource (stream)]", the degradation is reported via Reporter, and the
 *   marker goes into the line. This is why a logging call cannot fail because
 *   of an inconvenient value. The JSON fallback (unencodable record) is the
 *   same idea at the record level. If you add a new value type, handle it in
 *   flatten() — that is the one gate.
 */
final class Formatter
{
    private const RESERVED_RECORD_KEYS = ['timestamp', 'level', 'message', 'context'];

    /**
     * Render a record as a single human-readable line.
     *
     * Output shape:
     *
     *     [2026-12-06 10:00:00] [WARNING] <flattened message> <key>=<value> ...
     *
     * Context renders as an insertion-ordered "key=value" suffix, so lines
     * diff cleanly across records. An empty context produces no suffix. The
     * returned line has no trailing newline; the handler's write() adds one.
     *
     * Both the message and every context value go through flatten(), which
     * never throws: an unrenderable value becomes a marker and is reported,
     * rather than failing the log line.
     *
     * @param array<string, mixed> $record  Record from PlainLog: {timestamp, level, message}.
     * @param array<string, mixed> $context Merged context (logger + handler); handler wins on key collision.
     */
    public static function simple(array $record, array $context): string
    {
        // Fixed head: timestamp and level. Level is upper-cased for scanning;
        // strtoupper is cast because the level is stored as a level name but
        // the record is array<string, mixed>.
        $line = '[' . $record['timestamp'] . '] '
            . '[' . strtoupper((string) $record['level']) . '] '
            . self::flatten($record['message']);

        // Context suffix: insertion-ordered key=value pairs. Order matters for
        // readable diffs, so this preserves the array's order rather than sorting.
        foreach ($context as $key => $value) {
            $line .= ' ' . $key . '=' . self::flatten($value);
        }

        return $line;
    }

    /**
     * Render a record as one JSON object per line.
     *
     * @param array<string, mixed> $record
     * @param array<string, mixed> $context
     */
    public static function json(array $record, array $context): string
    {
        $payload = $record;
        if ($context !== []) {
            $payload['context'] = $context;
        }

        $encoded = json_encode($payload);
        if ($encoded !== false) {
            return $encoded;
        }

        // Fallback: always-encodable minimal record.
        $fallback = json_encode([
            'timestamp'  => $record['timestamp'],
            'level'      => $record['level'],
            'message'    => '[unencodable record]',
            'json_error' => json_last_error_msg(),
        ]);

        return $fallback !== false
            ? $fallback
            : '{"level":"' . (string) $record['level'] . '","message":"[unencodable record]"}';
    }

    /**
     * Flatten an arbitrary value to a single-line string. Never throws.
     * Unrenderable values become a marker and are reported.
     *
     * @param mixed $value
     */
    public static function flatten($value): string
    {
        // Strings pass through unchanged.
        if (is_string($value)) {
            return $value;
        }

        // Null and booleans get explicit spellings (not PHP's empty-string cast).
        if ($value === null) {
            return 'null';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        // Ints and floats cast directly.
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        // Objects with __toString render themselves.
        if (is_object($value) && method_exists($value, '__toString')) {
            return (string) $value;
        }

        // Everything else (arrays, plain objects): try JSON.
        $encoded = json_encode($value);
        if ($encoded !== false) {
            return $encoded;
        }

        // JSON failed (resources, closures, invalid UTF-8, recursion).
        // Build a type marker, report the degradation, and return the marker.
        $marker = is_object($value)
            ? '[object ' . get_class($value) . ']'
            : '[' . gettype($value) . ']';

        $type        = is_object($value) ? get_class($value) : gettype($value);
        $description = "PlainLog: could not render value: type '{$type}': " . json_last_error_msg();

        Reporter::report($description, $marker);

        return $marker;
    }

    /**
     * Merge logger context with handler context. Handler wins on key collision.
     *
     * @param array<string, mixed> $loggerContext
     * @param array<string, mixed> $handlerContext
     * @return array<string, mixed>
     */
    public static function mergeContext(array $loggerContext, array $handlerContext): array
    {
        return $handlerContext + $loggerContext;
    }

    /**
     * Validate context keys: strings only, none reserved by the record.
     *
     * @param array<array-key, mixed> $context
     * @return array<string, mixed>
     * @throws InvalidArgumentException If a key is non-string or reserved.
     */
    public static function validateContext(array $context): array
    {
        foreach ($context as $key => $value) {
            if (!is_string($key)) {
                throw new InvalidArgumentException(sprintf(
                    'PlainLog: context keys must be strings; got %s.',
                    gettype($key)
                ));
            }
            if (in_array($key, self::RESERVED_RECORD_KEYS, true)) {
                throw new InvalidArgumentException(sprintf(
                    "PlainLog: context key '%s' is reserved by the record.",
                    $key
                ));
            }
        }
        return $context;
    }
}
