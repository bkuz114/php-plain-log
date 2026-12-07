# PlainLog

A small, dependency-free PHP logger. No Composer, no third-party libraries, no framework assumptions — just plain classes you load with `require_once` and call.

One call site, many destinations: you call `$log->info(...)` once, and each handler you configured decides independently whether to write it, where, and in what format.

## Quick start

```php
require_once __DIR__ . '/src/PlainLog.php';
require_once __DIR__ . '/src/FileHandler.php';
require_once __DIR__ . '/src/StreamHandler.php';

$log = new PlainLog(
    [
        new StreamHandler(threshold: 'warning'),
        new FileHandler('/var/log/app/app.log', threshold: 'info'),
        new FileHandler('/var/log/mylogs/app.log', createParents: true, throwOnCreateFailure: true);
        new FileHandler('/var/log/app/debug.log', threshold: 'debug', format: 'json'),
    ],
    ['request_id' => $requestId, 'host' => gethostname()]  // logger-wide context
);

$log->debug('cache warm');                             // debug.log only
$log->info('request handled');                         // app.log + debug.log
$log->critical(['payment' => 'failed', 'id' => 42]);   // all three
```

## How it works

- **`PlainLog`** is the logger. You call `debug`/`info`/`warning`/`error`/`critical` on it. It builds one record (`timestamp`, `level`, `message`) and hands it to every handler, in order.
- **Handlers** are destinations. Each has its own threshold (the level it starts at), its own format (`simple` or `json`), and its own context. Each decides whether and how to write the record. Two `FileHandler`s to different files work independently in one logger.
- **Context** is merged per record: logger-wide context first, then each handler's context on top (handler wins on key collision). This is how you set `request_id` once and let each destination add its own fields.
- **Levels**, most verbose to least: `debug` → `info` → `warning` → `error` → `critical`. A handler with `threshold: 'warning'` writes warning, error, and critical, and drops debug and info.

## Failure behavior

- **Bad configuration throws at construction.** Unknown level, unknown format, relative file path, non-string or reserved context key — all rejected before any logging happens. Fail fast, at startup, not mid-request.
- **Logging never throws.** Any value is accepted as a message or as context, for any handler, on any path. A logging call will not interrupt your program.
- **Failures are reported, not swallowed.** A failed file write (open failure or short write) and an unrenderable value (resource, closure, invalid UTF-8) are both reported on two independent channels: the application's error handler (`trigger_error`, `E_USER_WARNING`) and SAPI directly (`error_log`). The affected line or marker is preserved on the SAPI channel, so nothing is lost even when warnings are suppressed. Reporting never throws and is never deduplicated — every occurrence reports.

## File paths must be absolute

`FileHandler` requires an absolute path (`/var/log/app.log`, `C:\logs\app.log`, or a UNC path). Relative paths are rejected at construction. Why: PHP resolves relative paths against the process's current working directory, which differs between CLI and web and can change during shutdown. An absolute path is the only predictable choice.


## Missing directories: reported by default, createable on request

By default, `FileHandler` does not create missing parent directories. If the directory a log file lives in does not exist (or is not writable), the write fails and is reported on both channels, with the path and the OS reason preserved. The logger does not silently `mkdir` on your behalf.

Why the default: a missing directory is almost always a deployment or permissions problem — the directory was not provisioned, or the service user cannot write where it should. Creating it silently lets that misconfiguration ride until a worse failure. Surfacing it at the first write, loudly, is the same fail-fast principle as the absolute-path requirement: the operator fixes the environment, not the logger.

### Opting into creation

If you want the logger to set the path up for you, pass `createParents: true`:

```php
new FileHandler('/var/log/mylogs/app.log', createParents: true);
```

At construction, `FileHandler` then creates the parent directory chain (if missing) and touches the file (if missing), so the configured path is ready before the first log call. It is a no-op when the path already exists; an existing file is left untouched.

What happens when creation fails is governed by `throwOnCreateFailure`:

- `throwOnCreateFailure: true` (default) — throws `RuntimeException` naming the failed operation and the OS reason. Configuration errors still throw `InvalidArgumentException`; a filesystem failure is a distinct condition and a distinct type.
- `throwOnCreateFailure: false` — reports on both channels (the same two-channel reporter used for failed writes) with the path and reason, and construction continues.

Two corner cases are accepted: if you construct with `createParents: true` and never log anything, you get an empty file; and if construction succeeds but the first write fails for an unrelated reason, you get an empty file. Both are legible outcomes — a named empty file rather than a stray directory — and both are the caller's call.

The option is per-handler. It is not settable on `PlainLog` because handlers are constructed before the logger exists; if you want project-wide defaults, wrap `FileHandler` construction in a local helper.

## Directory structure

| File | Purpose |
|---|---|
| `PlainLog.php` | The logger. Level methods, record building, fan-out dispatch. This is the class you call. |
| `LogHandler.php` | The handler interface. The dispatch contract between `PlainLog` and every destination. |
| `AbstractHandler.php` | Shared handler behavior: threshold/format/context validation, the level gate, context merge, render dispatch. Subclasses implement only `write()`. |
| `FileHandler.php` | Appends rendered lines to an absolute file path. Reports write failures. |
| `StreamHandler.php` | Writes rendered lines to the SAPI log via `error_log(..., 0)`. |
| `Level.php` | Level names, ranks, and validation. Single source of truth for level ordering. |
| `Formatter.php` | Rendering: `simple` (single human-readable line), `json` (one JSON object per line), and `flatten` (single-line rendering of any value). |
| `Reporter.php` | The two-channel report primitive (`trigger_error` + `error_log`), used for failed writes and unrenderable values. |

Each file `require_once`s its own dependencies, so loading the three entry points (`PlainLog.php`, `FileHandler.php`, `StreamHandler.php`) is enough.

## Adding a new destination

Implement `LogHandler` (or extend `AbstractHandler` and implement `write()`), then pass an instance in the handler list. No change to `PlainLog` is needed. The interface is the extension point.

## What this is not

- **Not PSR-3, not Monolog-compatible.** No dependencies, no framework integration.
- **No rotation.** Delegate to the OS (e.g. `logrotate`). The logger is stateless and does not rotate files.
- **No async, buffering, sampling, or rate limiting.**
- **No logger-wide level.** Each handler owns its own threshold. A logger-wide floor would be a second, confusing knob for the same concern.

## Requirements

- PHP 8.0 or later (`match` is not used, but named arguments, `declare(strict_types=1)`, and the type usage assume 8.0+).
- No extensions beyond the standard library.
