# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.0.0] - 2026-12-06

### Added

- `PlainLog`, a dependency-free handler-based PHP logger. One call builds a
  record and fans out to every configured handler; each handler decides, from
  its own threshold, format, and context, whether and how to write it.
- `LogHandler` interface: the dispatch contract between `PlainLog` and every
  destination. Adding a destination type is a new class implementing it;
  `PlainLog` does not change.
- `FileHandler`: appends rendered lines to an absolute file path, one line per
  record. Reports open failures and short writes on two channels; never throws.
- `StreamHandler`: writes rendered lines to the SAPI log via
  `error_log($line, 0)`.
- `AbstractHandler`: shared handler behavior (threshold/format/context
  validation, the level gate, context merge, render dispatch). Concrete
  handlers implement only `write()`.
- `Formatter`: `simple` (single human-readable line) and `json` (one JSON
  object per line) rendering, value flattening with marker-and-report for
  unrenderable values, and context validation/merge.
- `Reporter`: the two-channel report primitive (`trigger_error` +
  `error_log`) used for failed writes and unrenderable values. Never throws;
  no deduplication.
- `Level`: level names (`debug`, `info`, `warning`, `error`, `critical`),
  ranks, and validation. Single source of truth for level ordering.
- Construction-time validation: unknown level, unknown format, non-absolute
  file path, non-string or reserved context key, and non-handler list
  elements all throw `InvalidArgumentException` at construction.
- Per-handler context, merged with logger-wide context (handler wins on key
  collision), flattened at render time.
- Absolute-path enforcement for `FileHandler` (syntactic check; no filesystem
  access at construction).
- Standalone, dependency-free tests for the validation and reporting
  contracts. No Composer, no PHPUnit; each script runs under `php` and exits
  non-zero on failure.

### Design decisions

- Handler objects, not config arrays: the set of destination types is open
  (add a class) rather than closed (edit the logger).
- No logger-wide level: each handler owns its threshold.
- No log rotation, async, buffering, sampling, or rate limiting; those are
  out of scope by design.
- No directory creation: a missing parent directory is a reported write
  failure, not something the logger conjures.

[Unreleased]: https://github.com/bkuz114/php-plain-log/compare/v1.0.0...HEAD
[1.0.0]: https://github.com/bkuz114/php-plain-log/releases/tag/v1.0.0
