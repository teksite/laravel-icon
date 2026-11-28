# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/).

## [Unreleased] - 2.0.0

### Security

- Added `SvgSanitizer`, an allowlist sanitizer for icon markup. Every icon is checked once, on first use. An icon that
  contains anything outside the allowlist (scripts, `on*` handlers, `style`, `foreignObject`, `use`, external URLs,
  comments, text nodes, unbalanced tags) is rejected as a whole and logged. Controlled by `security.sanitize`
  (default `true`).
- Fixed a Blade injection: icon names, types and icon markup are no longer interpolated into a Blade template string.
  The components now render a view and pass the sanitized markup as data.
- Attribute names passed to `IconManager::getIcon()` are validated, `on*` attributes are dropped and values are escaped;
  a caller-supplied `xmlns` is ignored.
- Icon files are read with limits: `security.max_file_size` (default 2 MB), `security.max_icon_size` (default 32 KB)
  and a JSON depth limit. A JSON list is not accepted as an icon set.
- The missing-icon debug marker escapes the icon name and never exposes paths or configuration.
- `icon-picker.js` no longer uses `innerHTML`; it builds DOM nodes through the same allowlist, ignores prototype keys
  such as `constructor` and `__proto__`, and does not copy `on*` attributes.
- `minimum-stability` is now `stable`.

### Performance

- Icon sets are loaded lazily, one type at a time, and each type is decoded at most once per `IconManager` instance.
  Nothing is read in the constructor, `register()` or `boot()`.
- Sanitized markup is memoized per icon. The manager keeps no per-request state (safe for Octane); `flush()` was added.
- Optional cache entries are stored per type with a versioned key (path, modification time, size, schema version).
  Publishing a new icon file invalidates the cache automatically, and a failed load is never cached.
  `CacheManager::clearCache()` removes every entry and flushes the live manager.
- Blade components do no file I/O and no per-render string compilation; the built-in view is a normal, cacheable Blade
  view (`icon::svg`).
- `public_path()` was removed from the default config (`path` values are `null`), so `php artisan config:cache` works.
- The browser script parses each distinct icon once and clones it for every use.

### Added

- Built-in view `icon::svg`, publishable with `--tag=icon-views`.
- `IconManager::getMarkup()`, `IconManager::componentView()` and `IconManager::flush()`.
- `security` section in `config/icon-setting.php`: `sanitize`, `max_file_size`, `max_icon_size`.
- Publish tags `icons-outline`, `icons-solid`, `icon-views` and `icon-js`.
- TypeScript source `src/resources/icon-picker.ts`, built with Vite into `icon-picker.min.js` (minified) and
  `icon-picker.js` (readable). Scripts: `pnpm typecheck`, `pnpm build`.
- Icons: `calendar`, `gauge`.
- Tests for the sanitizer, Blade injection, attribute handling, size limits, lazy loading and the versioned cache.
- `LICENSE`, `.gitattributes`, GitHub Actions workflow, `CHANGELOG.md`.

### Changed

- **Breaking:** icons that use elements or attributes outside the allowlist no longer render. Set
  `security.sanitize` to `false` to restore the 1.x behavior.
- **Breaking:** `IconManager::getIcon($name, render: false)` returns `null` when the icon is missing (it returned `''`).
- **Breaking:** `IconManager::getIcon()` always adds `viewBox`, `width` and `height` when they are not provided.
- **Breaking:** cache entries use a new layout. Old 1.x entries are ignored and rebuilt once.
- **Breaking (minor):** `IconLaravelServiceProvider::registerConfig()`, `registerStubPath()` and `publish()` are
  `private`; the protected `IconManager::getIconList()` and `loadIcons()` methods were removed.
- `Icon` and `TekIcon` share a `BaseIcon` base class. `<x-icon>` falls back to the built-in view without logging an
  error when the default `components.icon` view does not exist; it logs one warning for any other missing view.
- The package defaults are always merged with `mergeConfigFrom()`, so a published config no longer hides new keys.
- Publishing is registered only when running in the console.
- `icon-picker.js` is published as the minified build.

### Fixed

- Icon `category-plus`: missing `M` in the first path.
- Icon `logout`: removed a stray off-canvas path.
- Icon `gears`: removed a leftover `class='st1'`.
- Whitespace in icons `world-www`, `cross-circle`, `exclamation-triangle`, `hear`, `bale` and `film`.
- README: wrong cache TTL (30 days, not 24 hours), non-existent publish tags and the repository URL.
- Generated `<svg>`: attributes from the attribute bag and `data-icon` are separated by a space.

### Removed

- Icon `gage` (renamed to `gauge`).
- `composer.lock` is no longer tracked (this is a library).

## [1.0.3] - 2026-10-24

### Fixed

- Simplified the path data of the icons `bale` and `film` (much smaller, same look).

## [1.0.2] - 2026-10-24

### Added

- 34 outline icons: `aparat`, `bale`, `bluetooth`, `bolt`, `cart`, `chat-bubble`, `chat-bubbles`, `chat-gear`,
  `color-swatch`, `discord`, `film`, `flag`, `hear`, `man`, `message-1`, `message-report`, `money-sack`, `music-2`,
  `printer`, `ticket`, `topology-3`, `topology-star`, `volume`, `volume-off`, `wall`, `wand`, `woman`, `world-www`,
  `writing`, `writing-sign`, `youtube`, `zoom-close`, `zoom-in-area`, `zoom-tick`.

## [1.0.1] - 2026-10-12

### Added

- 3 outline icons: `cross-circle`, `exclamation-triangle`, `no-enter`.

## [1.0.0] - 2026-08-29

First stable release.

### Added

- Blade components `<x-icon>` and `<x-tkicon>`.
- `IconManager` service: `getIcon()`, `hasIcon()`, `getIconNames()`, `getAll()`.
- JSON icon sets (`outline`, `solid` and custom types) with published overrides under `public/vendor/icons/` and
  bundled fallbacks.
- Optional icon cache (`CacheManager`) and a configurable component view.
- Publishable configuration and assets (`icon-setting`, `icon-assets`, `icons-list`, `icons-picker`, `icon`).
- `icon-picker.js` for client-side icon replacement.
- PHPUnit and Orchestra Testbench test suite.
- 161 outline icons.

### Changed

- Requires PHP 8.3+ and Laravel 13+.

## [0.2.2] and earlier - 2026-05-17 to 2026-08-25

Pre-release versions `0.0.2` to `0.2.2` while the package structure and icon loading were being developed. They are
not documented individually.

[Unreleased]: https://github.com/teksite/laravel-icon/compare/1.0.3...dev-v2
[1.0.3]: https://github.com/teksite/laravel-icon/compare/1.0.2...1.0.3
[1.0.2]: https://github.com/teksite/laravel-icon/compare/1.0.1...1.0.2
[1.0.1]: https://github.com/teksite/laravel-icon/compare/1.0.0...1.0.1
[1.0.0]: https://github.com/teksite/laravel-icon/releases/tag/1.0.0
