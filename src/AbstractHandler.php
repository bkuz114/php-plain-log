<?php

declare(strict_types=1);

require_once __DIR__ . '/LogHandler.php';
require_once __DIR__ . '/Level.php';
require_once __DIR__ . '/Formatter.php';

/**
 * AbstractHandler.php — shared behavior for all handlers.
 *
 * WHAT THIS IS
 *   The parent every concrete handler extends. It owns the parts that are the
 *   same for every destination:
 *     - the three shared settings: threshold (a level name, resolved to a rank),
 *       format ('simple' or 'json'), and context (an array);
 *     - their validation in the constructor (unknown level/format and invalid
 *       context throw here, at construction);
 *     - the level gate (records below the threshold are dropped);
 *     - context merge (logger context first, handler context on top);
 *     - render dispatch (simple vs. json, via Formatter).
 *   It implements handle() in terms of one abstract method, write(). Each
 *   concrete handler implements write() and nothing else of the pipeline.
 *
 * WHAT THIS IS NOT
 *   Not a destination itself — it cannot be instantiated (it has an abstract
 *   method and no write implementation). Not a logger; it never sees level
 *   methods or the handler list. It does no I/O of its own; writing is entirely
 *   the subclass's write().
 *
 * WHO USES IT
 *   - FileHandler: extends it, validates its path, implements write().
 *   - StreamHandler: extends it, implements write().
 *   - Any future handler: extends it and implements write(), or implements
 *     LogHandler directly if it doesn't fit this shape.
 *
 * THE ONE THING TO KNOW
 *   The single extension point is write(string $line). Everything before it
 *   (validation, gate, merge, render) is here so handlers do not duplicate it.
 *   write() must not throw: report failures via Reporter and return.
 */
abstract class AbstractHandler implements LogHandler
{
    /** @var int Rank of the threshold level; records below it are dropped. */
    private int $thresholdRank;

    /** @var string 'simple' or 'json'. */
    private string $format;

    /** @var array<string, mixed> */
    private array $context;

    /**
     * Validate and store the shared handler settings.
     *
     * Throws at construction on unknown level, unknown format, or invalid
     * context. Never called during logging.
     *
     * @param string                  $threshold Handle this level and above.
     * @param string                  $format    'simple' or 'json'.
     * @param array<array-key, mixed> $context   Handler context; overrides logger context on key collision.
     *
     * @throws InvalidArgumentException If threshold/format/context are invalid.
     */
    public function __construct(
        string $threshold = Level::INFO,
        string $format = 'simple',
        array $context = []
    ) {
        Level::validate($threshold);

        if ($format !== 'simple' && $format !== 'json') {
            throw new InvalidArgumentException(sprintf(
                "PlainLog: unknown format '%s'. Expected 'simple' or 'json'.",
                $format
            ));
        }

        $this->thresholdRank = Level::rank($threshold);
        $this->format        = $format;
        $this->context       = Formatter::validateContext($context);
    }

    /**
     * Gate on threshold, merge context, render, and write.
     *
     * Records below the threshold are dropped. Never throws.
     *
     * @param int                  $rank          Rank of the record's level.
     * @param array<string, mixed> $record        {timestamp, level, message}.
     * @param array<string, mixed> $loggerContext Logger-wide context.
     */
    public function handle(int $rank, array $record, array $loggerContext): void
    {
        // Gate: drop records below this handler's threshold.
        if ($rank < $this->thresholdRank) {
            return;
        }

        // Merge: logger context first, handler context on top.
        $merged = Formatter::mergeContext($loggerContext, $this->context);

        // Render: simple line or one JSON object.
        $line = $this->format === 'json'
            ? Formatter::json($record, $merged)
            : Formatter::simple($record, $merged);

        $this->write($line);
    }

    /**
     * Write one rendered line to the destination; must not throw.
     *
     * Report failures via Reporter and return.
     */
    abstract protected function write(string $line): void;
}
