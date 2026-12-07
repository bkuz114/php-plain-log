<?php

declare(strict_types=1);

/**
 * LogHandler.php — the handler interface (the dispatch contract).
 *
 * WHAT THIS IS
 *   The contract between PlainLog and every destination. A handler is a log
 *   destination: it receives one record at a time and decides, from its own
 *   threshold/format/context, whether and how to write it.
 *
 * WHAT THIS IS NOT
 *   Not an implementation. It declares one method and holds no code, no state,
 *   no behavior. The shared implementation lives in AbstractHandler; concrete
 *   destinations live in FileHandler, StreamHandler, and any future handler.
 *
 * WHO USES IT
 *   - PlainLog: validates that every handler implements this interface, and
 *     dispatches to them through handle().
 *   - AbstractHandler: implements it, providing the shared behavior.
 *   - Tests: can implement it to create a spy handler without touching a real
 *     destination.
 *
 * THE ONE THING TO KNOW
 *   handle() must never throw. A handler that cannot write reports via Reporter
 *   and returns. This is the same never-throws contract as the rest of the
 *   logging path; violating it means a logging call can take down the caller,
 *   which the design forbids.
 */
interface LogHandler
{
    /**
     * Handle one record: gate on threshold, render, write.
     *
     * Must not throw. A handler that cannot write reports via Reporter and returns.
     *
     * @param int                  $rank          Rank of the record's level (0 = most verbose).
     * @param array<string, mixed> $record        {timestamp, level, message}.
     * @param array<string, mixed> $loggerContext Logger-wide context; handler context overrides on key collision.
     */
    public function handle(int $rank, array $record, array $loggerContext): void;
}
