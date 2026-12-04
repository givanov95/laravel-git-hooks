# Changelog

All notable changes to this project are documented here.

## [1.4.0] - 2026-12-04

### Changed

- The build and the tests run at the lowest CPU priority (`nice -n 19`, plus `ionice -c2 -n7` where it exists),
  so a video call or a screen recording no longer stutters while a commit runs its checks.
- Parallel tests use half the CPUs (at least 2) instead of all of them: `--processes=N` is passed to
  `php artisan test --parallel` / `vendor/bin/paratest`. A full run no longer holds the CPU at 100%.

### Added

- `"processes": N` in `extra.laravel-git-hooks` sets the number of parallel processes; `HOOK_PROCESSES=N`
  overrides it for one commit. A value that is not a positive whole number warns and is ignored.

## [1.3.0] - 2026-11-24

### Added

- Parallel tests: with `"extra": {"laravel-git-hooks": {"parallel": true}}` in the project's `composer.json`
  the hook runs `php artisan test --parallel` (`vendor/bin/paratest` in a project without `artisan`). Without
  `brianium/paratest`, or with a value that is not a boolean, it warns and runs the tests one by one.
  `SKIP_PARALLEL=1` runs one commit's tests one by one. Projects without the setting run their tests as
  before.

## [1.2.1] - 2026-10-06

### Fixed

- A file that was renamed and edited (`R` in the staged diff) is no longer skipped by php-cs-fixer, the
  debug-statement guard and the frontend-build trigger.
- php-cs-fixer is started with `--allow-unsupported-php-version=yes` when it supports the option, instead of
  the deprecated `PHP_CS_FIXER_IGNORE_ENV`, which printed a notice on every commit. Older versions that do
  not know the option still get the environment variable.

## [1.2.0] - 2026-10-06

### Added

- `SKIP_DEBUG_GUARD=1` skips the debug-statement guard on its own.
- `.debug-guard-ignore`: git pathspecs, one per line, that the debug-statement guard does not scan.

### Changed

- The debug-statement guard only flags function calls (`dd(`, `dump(`, `console.log(`), no longer
  methods such as `->dump(` / `Vite::dump(` or `function dump(`, and it skips whole-line comments.
  It reads the staged content instead of the working tree and reports `path:line`.

### Fixed

- php-cs-fixer now runs only on the staged PHP files (`--path-mode=intersection`) instead of the
  whole project, so unstaged files are no longer rewritten by a commit. Partially staged files
  (`git add -p`) are skipped with a warning and never re-staged as a whole.

## [1.1.1] - 2026-06-23

### Changed

- The `php` requirement is lowered from `^8.3` to `^8.2`, so the package can be installed in projects
  that run PHP 8.2.

## [1.1.0] - 2026-06-23

### Added

- CI for the package itself: `.github/workflows/ci.yml` calls the reusable `php-package.yml` workflow of
  `givanov95/ci-workflows` on every push and pull request (PHP 8.3 and 8.4). Nothing in the installed
  plugin or hook changed.

## [0.1.0] - 2026-05-26

### Added

- Composer plugin that installs a `pre-commit` hook into the consuming project on
  `composer install` / `composer update`.
- Pre-commit hook running, in order: php-cs-fixer (staged PHP), a `console.log/dd/dump`
  guard, the Vite build (only on staged frontend changes) and the test suite
  (`php artisan test` or `vendor/bin/phpunit`).
- Per-step skip switches (`SKIP_HOOK`, `SKIP_BUILD`, `SKIP_TESTS`, `SKIP_CSFIXER`) and
  native `--no-verify` bypass.
- CLI fallback installer `bin/laravel-git-hooks` for projects with Composer plugins disabled.
- Backup of a pre-existing hand-written hook to `pre-commit.local.bak`.
