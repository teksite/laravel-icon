# Tests

The suite uses PHPUnit with [Orchestra Testbench](https://packages.tools/testbench), which boots a minimal Laravel
application for every test. `SvgSanitizerTest` is the only test that does not need the application.

## Running

```bash
composer install
vendor/bin/phpunit
```

Run one suite:

```bash
vendor/bin/phpunit --testsuite=Unit
vendor/bin/phpunit --testsuite=Feature
```

## Layout

| Path | Covers |
| --- | --- |
| `tests/Unit/SvgSanitizerTest.php` | Allowlist sanitizer: attack payloads, size limit, every bundled icon passes |
| `tests/Unit/IconManagerLoadingTest.php` | Lazy loading, path resolution, JSON and entry filtering |
| `tests/Unit/IconManagerRenderingTest.php` | `getIcon`, `hasIcon`, `getAll`, attribute rendering |
| `tests/Unit/IconManagerSecurityTest.php` | Hostile icon files, attribute names, size limits, memoization, `flush()` |
| `tests/Unit/IconManagerCachingTest.php` | Versioned per-type cache, failed loads, `clearCache()` |
| `tests/Unit/CacheManagerTest.php` | Cache configuration helpers |
| `tests/Feature/IconBladeComponentTest.php` | `<x-icon>` rendering and the configurable view |
| `tests/Feature/TekIconBladeComponentTest.php` | `<x-tkicon>` rendering |
| `tests/Feature/BladeInjectionTest.php` | Blade/PHP injection through icon files and props |
| `tests/Feature/ServiceProviderTest.php` | Config merge, view namespace, publish tags |
| `tests/Feature/PackageResourcesTest.php` | Bundled JSON files end to end |

## Conventions

- Icon fixtures are written with `putJsonFixture()` into a per-test temporary directory that is removed in `tearDown()`.
- Every security or bug fix needs a test that fails without the fix.
