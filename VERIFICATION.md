# Compatibility verification — 7 December 2026

Base: `b7b1b03f7c3b44f288d883e7c989c5893e1317eb`. Reference functionality backported from `4d1bf2f3f7712f95d05f50e41a73bcf74a4362cb`, with legacy method signatures, JSON serialization and upload request grouping retained. Batch variant requests also restore the required SHA parameter.

- PHP 8.4.13, PHPUnit 10.5.67: 37 SDK tests, 113 assertions, passed.
- Repeated with Laravel **11.57.0** loaded from the unchanged SimpooBusiness `live` lockfile at `a58ff04659663d969d6868668de82023afdc870a`: 37 tests, 113 assertions, passed. Testbench 9 is a test-only harness. Framework source path and version were checked explicitly; this is not a claim based only on Composer constraints.
- SDK requests use Laravel HTTP fakes with stray requests prohibited. No provider endpoint, database, application runtime bootstrap or production configuration was used.
- Original package checkouts and the TinyPeexi `dev` checkout remain unchanged; work is in an isolated worktree.

Reproduce the regular suite with `composer install --no-scripts` and `vendor/bin/phpunit --configuration phpunit.xml.dist`, using an approved compatible dependency set. Fresh stable Laravel 11 dependency resolution is currently rejected by Composer advisories; the exact locked-version check used the application's existing lockfile in an isolated checkout. Do not bypass this gate or infer deployment readiness from compatibility tests. A separate framework/dependency security remediation is required before treating that application release as approved.

Existing application helpers emit two implicit-nullability deprecations under PHP 8.4; these predate this backport and were not suppressed. No framework upgrade, package tag, application lockfile change or deployment was performed. Other supported framework/PHP combinations have not been established by this test run.
