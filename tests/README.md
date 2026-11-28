# Teksite Icon Laravel

A simple, lightweight Laravel package for using SVG icons directly in Blade components.

- 199 outline icons included, plus your own icon sets (any number of types).
- Icons are loaded lazily and sanitized once, so the cost of an unused icon set is zero.
- Icon files are treated as untrusted input: only plain SVG shapes are rendered.
- Optional browser script (`icon-picker.js`) written in TypeScript and built with Vite.

> You are reading the documentation of **v2**. Upgrading from 1.x? See [Upgrading from 1.x](#upgrading-from-1x) and
> [CHANGELOG.md](CHANGELOG.md).

## Requirements

- PHP 8.3+
- Laravel 13+

Node.js 20.19+ and pnpm are needed only if you want to rebuild the JavaScript (see [Development](#development)).

## Installation

```bash
composer require teksite/icon-laravel
```

The service provider is discovered automatically.

## Publishing

```bash
# Publish configuration -> config/icon-setting.php
php artisan vendor:publish --tag=icon-setting

# Publish JavaScript file -> public/vendor/icons/
php artisan vendor:publish --tag=icon-js

# Publish JSON icon collections -> public/vendor/icons/
php artisan vendor:publish --tag=icons-list

# Publish all frontend assets (JavaScript + JSON)
php artisan vendor:publish --tag=icon-assets

# Publish Blade views -> resources/views/vendor/icon/
php artisan vendor:publish --tag=icon-views

# Publish everything (configuration + all assets + views)
php artisan vendor:publish --tag=icon
```

### Available Publish Tags

| Tag | Description |
|---|---|
| `icon-setting` | Configuration file |
| `icon-js` | Icon Picker JavaScript |
| `icons-list` | Outline and Solid JSON collections |
| `icon-assets` | JavaScript + JSON collections |
| `icon-views` | Blade views |
| `icon` | All package files |
## Configuration

```php
return [

    'cache' => [
        'key'     => 'svg_icons.icons',
        'enabled' => env('SVG_ICONS_CACHE_ENABLED', false),
        'ttl'     => env('SVG_ICONS_CACHE_TTL', 2592000), // 30 days
    ],

    'path' => [
        'solid'   => null,
        'outline' => null,
    ],

    'component' => 'components.icon',

    'security' => [
        'sanitize'      => true,
        'max_file_size' => 2097152, // 2 MB
        'max_icon_size' => 32768,   // 32 KB
    ],
];
```

The package defaults are always merged, so keys added in newer versions work even with an older published config.

### Icon sets

Every key of `path` is an icon type. The type may contain only letters, numbers, underscores and hyphens.

For each type the file is resolved in this order:

1. The configured path, if it is a non-empty string and the file exists.
2. When the value is `null`: the published copy `public/vendor/icons/{type}.json`.
3. The copy bundled with the package: `src/resources/{type}.json`.

`null` is the default so that the configuration can be cached with `php artisan config:cache`.

Add your own type by publishing a JSON file and registering it:

```php
'path' => [
    'outline' => null,
    'solid'   => null,
    'custom'  => null,   // public/vendor/icons/custom.json
],
```

```blade
<x-icon icon="my-icon" type="custom" />
```

### Icon JSON format

An object whose keys are icon names and whose values are the SVG inner markup:

```json
{
    "home": "<path d='...'/>",
    "user": "<path d='...'/><circle cx='12' cy='7' r='4'/>"
}
```

- Names must match `[a-zA-Z0-9_-]+`. Other entries are ignored.
- Values must be non-empty strings no larger than `security.max_icon_size`.
- The file must be a JSON object (not a list) no larger than `security.max_file_size`.

## Using icons

Two Blade components are provided:

```blade
<x-icon icon="home" />
<x-tkicon icon="home" type="solid" title="Home" class="text-blue-500" />
```

Props: `icon`, `title`, `type` (default `outline`), `viewbox`, `x`, `y`, `width`, `height`, `strokeWidth`,
`strokeLinecap`, `strokeLinejoin`. Any other HTML attribute is merged onto the `<svg>` element.

Rendered output:

```html
<svg x="0" y="0" width="24" height="24" viewBox="0 0 24 24"
     class="tkicon home outline-icon" data-icon="home"
     stroke-width="1" stroke-linecap="round" stroke-linejoin="round"
     xmlns="http://www.w3.org/2000/svg">
    <title>Home</title>
    ...
</svg>
```

### `x-icon` and `x-tkicon`

Both use the same data and the same built-in view. `<x-icon>` additionally honours `icon-setting.component`: when
that view exists it is used, otherwise the built-in `icon::svg` view is used (one warning is logged if a configured
view is missing). `<x-tkicon>` always uses the built-in view.

### Custom component view

```php
'component' => 'icons.svg',
```

The view receives the component props plus:

| Variable   | Meaning                                                                         |
|------------|---------------------------------------------------------------------------------|
| `$path`    | Sanitized inner markup of the icon, `''` when the icon is missing or rejected   |
| `$missing` | `true` when the icon is missing and `APP_DEBUG` is on                           |

Print `$path` with `{!! $path !!}`: it is safe because it has already been sanitized.

## IconManager

`Teksite\IconLaravel\Service\IconManager` is a singleton. It loads an icon type only when an icon of that type is
requested, and decodes each type at most once.

```php
$icons = app(\Teksite\IconLaravel\Service\IconManager::class);

$icons->getIcon('home');                                // full <svg>
$icons->getIcon('home', ['class' => 'w-6'], 'solid');   // other type, attributes
$icons->getIcon('home', render: false);                 // sanitized inner markup, or null when missing
$icons->getMarkup('home');                              // same as render: false
$icons->hasIcon('home');                                // bool
$icons->getIconNames('outline');                        // names of one type
$icons->getIconNames();                                 // names grouped by type
$icons->getAll(render: false);                          // every icon of every type
$icons->flush();                                        // forget loaded sets
```

`getIcon()` returns:

| Call                                  | Icon found | Icon missing or rejected                       |
|---------------------------------------|------------|------------------------------------------------|
| `getIcon($name)`                      | `<svg>`    | `''`, or a warning marker when `APP_DEBUG=true` |
| `getIcon($name, render: false)`       | markup     | `null`                                         |

`getAll()` and `getIconNames()` without a type load every configured type; use them deliberately.

Attribute arrays are validated: names must be valid XML-style names, event handlers (`on*`) are dropped, values are
escaped, `true` renders a bare attribute, and `false`/`null`/empty values are omitted. `viewBox`, `width` and `height`
default to `0 0 24 24`, `24` and `24` when not provided.

## Security

Icon JSON files can be published and edited by users, so their content is untrusted.

- **Sanitizer (default on).** The first time an icon is used its markup is checked against an allowlist: shape elements
  (`path`, `circle`, `ellipse`, `rect`, `line`, `polyline`, `polygon`, `g`), `defs`, `clipPath`, `mask`, gradients and
  `stop`, with geometry and presentation attributes only. Scripts, event handlers, `style`, `foreignObject`, `use`,
  external URLs, comments and text nodes are not allowed. An icon that violates the allowlist is **rejected as a
  whole** (never partially repaired), is logged once, and renders nothing.
- **No Blade compilation.** Icon markup is passed to a view as data. It is never compiled as a Blade template.
- **Bounded reads.** Files larger than `max_file_size` and icons larger than `max_icon_size` are skipped; JSON depth is
  limited.
- **Escaped output.** Attribute values and the title are escaped; icon names and types are validated.
- **Debug marker.** With `APP_DEBUG=true` a missing icon shows a warning marker containing only the escaped icon name.

Set `security.sanitize` to `false` only if every icon file is fully trusted and you need elements outside the allowlist.

## Performance

- Nothing is read in `register()`/`boot()` or in a constructor; the icon file is read on first use.
- Each type is decoded once per `IconManager` instance and each icon is sanitized once, on first use.
- Blade components do no file I/O: they read already prepared markup from the manager.
- The manager holds no per-request state, so it is safe with Octane. Call `flush()` (or `CacheManager::clearCache()`)
  to pick up changed icon files in a long-running worker.

## Cache

Caching is optional and disabled by default; decoding a typical set costs less than a cache round trip. Enable it for
very large sets:

```env
SVG_ICONS_CACHE_ENABLED=true
SVG_ICONS_CACHE_TTL=2592000
```

The default TTL is 2592000 seconds (30 days). Entries are stored per type and are versioned with the file path,
modification time and size, so publishing a new file invalidates them automatically. A failed load is never cached.

Clear every entry and reset the live manager:

```php
\Teksite\IconLaravel\Support\CacheManager::clearCache();
```

## Browser script (icon-picker.js)

`icon-picker.js` replaces elements such as `<i class="tkicon" data-icon="home" data-type="outline"></i>` with inline
SVG in the browser.

```bash
php artisan vendor:publish --tag=icons-picker
```

```html
<script type="module">
    import iconSetter from "/vendor/icons/icon-picker.js";

    iconSetter();                       // use the published icon sets
    // iconSetter({ "my-icon": "<path d='...'/>" });   // optionally add your own icons
</script>
```

- It applies the same allowlist as the server and does not use `innerHTML`.
- Names such as `constructor` or `__proto__` never resolve to an icon.
- `data-type` accepts `outline` (default) or `solid`. Other types are available only through the object passed to
  `iconSetter()`.
- The published file is the minified build. It imports `./outline.json` and `./solid.json` with
  `import ... with {type: "json"}`, so both JSON files must sit next to it (the `icons-picker` tag publishes them
  together) and the browser or bundler must support JSON import attributes.

## Development

The browser script is written in TypeScript (`src/resources/icon-picker.ts`) and built with Vite. The built files are
committed, so Composer users never need Node.js.

```bash
pnpm install
pnpm typecheck      # tsc --noEmit
pnpm build          # icon-picker.min.js (minified) + icon-picker.js (readable)
```

Commit the rebuilt `icon-picker.js` and `icon-picker.min.js` together with any change to the `.ts` file.

PHP tests:

```bash
composer install
vendor/bin/phpunit
```

See `tests/README.md`.

## Upgrading from 1.x

Version 2 keeps the package name, class names, Blade components, props, JSON format and the publish tags of 1.x. What
changes:

1. **Sanitizer.** Icons that use elements or attributes outside the allowlist (for example `style`, `<use>` or
   `<image>`) stop rendering and a warning is logged. Fix the icon, or set `security.sanitize` to `false`.
2. **`getIcon(..., render: false)`** returns `null` (not `''`) when the icon is missing.
3. **Rendered `<svg>`** from `IconManager::getIcon()` now always has `viewBox`, `width` and `height`; `on*` attributes
   and invalid attribute names are dropped.
4. **Cache.** Entries are stored per type with versioned keys. Old 1.x cache data is ignored and rebuilt once.
   Run `php artisan cache:clear` (or `CacheManager::clearCache()`) after upgrading if you want old entries removed.
5. **Config.** `path` defaults to `null` instead of `public_path(...)`. A published 1.x config keeps working.
   Republish it to get the new `security` section, or leave it: defaults are merged automatically.
6. **Provider.** `registerConfig()`, `registerStubPath()` and `publish()` are now `private`. The protected
   `IconManager::getIconList()` and `loadIcons()` were removed; icons are loaded lazily per type.
7. **Icon rename.** `gage` is now `gauge`.
8. **Browser script.** `icon-picker.js` is now the minified build of a TypeScript source and applies the allowlist.

## License

MIT. See `LICENSE`.

## Author

Sina Zangiband — sina.zangiband@gmail.com

- [teksite.net](https://teksite.net)
- [laratek.ir](https://laratek.ir)

Repository: <https://github.com/teksite/laravel-icon>
