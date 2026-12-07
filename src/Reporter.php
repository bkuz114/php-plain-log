<?php

declare(strict_types=1);

/**
 * Reporter.php — the two-channel failure reporter.
 *
 * WHAT THIS IS
 *   The one primitive used to report a problem without throwing. It emits a
 *   message on two independent channels:
 *     Channel 1: trigger_error($description, E_USER_WARNING) — routes through
 *                the application's error handler, subject to its
 *                error_reporting/display configuration.
 *     Channel 2: error_log($preserve . ' [...]') — goes to SAPI directly,
 *                independent of the error handler, and carries the payload.
 *   Two channels exist because either can be silenced; a report that lands on
 *   at least one is the best-effort guarantee.
 *
 * WHAT THIS IS NOT
 *   Not a logger. It does not build records, gate levels, or format output.
 *   It takes a finished description and a payload and emits them. It performs
 *   no interpretation of *what* failed — callers decide that and hand in a
 *   completed string. It never throws. It does no deduplication: every call
 *   reports, every time.
 *
 * WHO USES IT
 *   - FileHandler: reports a failed file write (open failure or short write),
 *     passing the affected line as $preserve.
 *   - Formatter::flatten: reports an unrenderable value, passing the marker
 *     (e.g. "[resource (stream)]") as $preserve.
 *
 * THE ONE THING TO KNOW
 *   Description convention is "PlainLog: <what failed>: <specifics>: <reason>".
 *   Callers build the whole string; Reporter only emits it. If you find
 *   yourself wanting Reporter to decide *what* to say, that logic belongs in
 *   the caller instead.
 */
final class Reporter
{
    /**
     * Report a problem on both channels: trigger_error and error_log.
     *
     * Never throws. No dedup — every call reports.
     *
     * @param string $description Finished, human-readable description of the problem.
     * @param string $preserve    The payload to preserve on the SAPI channel.
     */
    public static function report(string $description, string $preserve): void
    {
        // Channel 1: the application's error handler.
        trigger_error($description, E_USER_WARNING);

        // Channel 2: SAPI directly, independent of the error handler.
        error_log($preserve . ' [' . $description . ']');
    }
}
