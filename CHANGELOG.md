# Changelog

## Unreleased

### Fixed

- Slow leaks were never reported, however much memory they took in total. The guard now follows each worker's whole life.
- Reference cycles that PHP had not freed yet were reported as leaks. The guard now collects them and measures again before it reports growth.

## 0.1.0 - 2026-12-28

### Added

- Core contracts, DTOs, enums and exceptions (Milestone 1).
- `PhpMemoryProvider`, `PhpPeakMemoryResetter`, optional `LinuxRssReader` and bounded `MemoryHistory` (Milestone 2).
- `PrioritizedStateResetterRegistry` and `MonotonicClock` (Milestone 3).
- `WorkerGuard` entry point, request lifecycle, worker context, configuration, events and reporting (Milestone 4).
- `ThresholdMemoryAnalyzer`, `MemoryStatistics`, worker statistics, and options for thresholds and the analyzed metric (Milestone 5).
- `php-worker-guard/frankenphp`: adapter for FrankenPHP worker mode, tested against real servers (Milestone 6).
- `php-worker-guard/laravel-octane`: adapter for Laravel Octane, with configuration, logging and the `worker-guard:diagnose` command (Milestone 7).
- Benchmark, examples, continuous integration and release instructions (Milestone 8).
