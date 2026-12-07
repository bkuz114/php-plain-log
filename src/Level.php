<?php

declare(strict_types=1);

/**
 * Level.php — level names, ordering, and validation.
 *
 * WHAT THIS IS
 *   The single source of truth for log level ordering. Defines the five level
 *   names, their relative ranks (lower = more verbose), and two helpers:
 *   validate() and rank().
 *
 * WHAT THIS IS NOT
 *   Not a handler, not a formatter, not a logger. It holds no state and
 *   performs no I/O. It knows nothing about messages, records, or destinations.
 *
 * WHO USES IT
 *   - PlainLog: validates its level constants and resolves ranks for dispatch.
 *   - AbstractHandler: validates a handler's threshold and resolves its rank.
 *   - Formatter: nothing (it receives already-validated level names).
 *
 * THE ONE THING TO KNOW
 *   Rank ordering is the contract everything else depends on: debug(0) is most
 *   verbose, critical(4) is least. A handler's threshold means "this rank or
 *   higher." Changing the ranks changes gating behavior everywhere; don't
 *   reorder them without understanding the handlers.
 */
final class Level
{
    public const DEBUG    = 'debug';
    public const INFO     = 'info';
    public const WARNING  = 'warning';
    public const ERROR    = 'error';
    public const CRITICAL = 'critical';

    /** @var array<string, int> Lower rank = more verbose. */
    public const RANK = [
        self::DEBUG    => 0,
        self::INFO     => 1,
        self::WARNING  => 2,
        self::ERROR    => 3,
        self::CRITICAL => 4,
    ];

    /**
     * Validate a level name; throws if unknown.
     *
     * @throws InvalidArgumentException If the level is unknown.
     */
    public static function validate(string $level): string
    {
        if (!array_key_exists($level, self::RANK)) {
            throw new InvalidArgumentException(sprintf(
                "PlainLog: unknown level '%s'. Expected one of: %s.",
                $level,
                implode(', ', array_keys(self::RANK))
            ));
        }
        return $level;
    }

    /**
     * Return the rank of a level name; assumes the level is valid.
     */
    public static function rank(string $level): int
    {
        return self::RANK[$level];
    }
}
