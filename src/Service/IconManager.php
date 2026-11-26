<?php

namespace Teksite\IconLaravel\Service;

use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use JsonException;
use Teksite\IconLaravel\Support\CacheManager;
use Teksite\IconLaravel\Support\SvgSanitizer;

/**
 * Loads icon sets lazily and renders them.
 *
 * Cost model: nothing is read until an icon of a type is requested. Each type
 * is read and decoded at most once per instance, and each icon is sanitized at
 * most once, on first use. The instance holds no per-request state, so the
 * singleton is safe under Octane; call flush() to pick up changed files in a
 * long-running worker.
 */
class IconManager
{
    /**
     * View used when no usable custom view is configured.
     */
    public const BUILTIN_VIEW = 'icon::svg';

    /**
     * Default value of "component" in config; it is allowed to be missing.
     */
    private const LEGACY_VIEW        = 'components.icon';
    private const IDENTIFIER_PATTERN = '/^[a-zA-Z0-9_-]+$/';

    private const ATTRIBUTE_NAME_PATTERN = '/^[a-zA-Z_:][a-zA-Z0-9_:.-]*$/';

    private const DEFAULT_MAX_FILE_BYTES = 2097152;

    private const DEFAULT_MAX_ICON_BYTES = 32768;


    /**
     * Bump when the cached data layout or the filtering rules change.
     */
    private const CACHE_SCHEMA = 1;

    /**
     * Decoded and filtered icon sets, keyed by type. Filled lazily.
     *
     * @var array<string, array<string, string>>
     */
    protected array $iconsByType = [];

    /**
     * Sanitized markup memo, keyed by type and name. False marks a rejected icon.
     *
     * @var array<string, array<string, string|false>>
     */
    protected array $markupByType = [];

    /**
     * @var array<string, mixed>|null
     */
    protected ?array $settings = null;

    protected ?string $componentView = null;

    protected ?SvgSanitizer $sanitizer = null;


    /**
     * Get an icon by name.
     *
     * With $render = false only the sanitized inner markup is returned.
     */
    public function getIcon(string $name, array $attributes = [], string $type = 'outline', bool $render = true): null|string
    {
        $markup = $this->getMarkup($name, $type);

        if ($markup === null) return $render ? $this->renderNotFoundIcon($name) : null;

        return $render ? $this->renderSvg($markup, $attributes, $type) : $markup;
    }

    /**
     * Get the sanitized inner markup of an icon, or null when it is unknown or rejected.
     */
    public function getMarkup(string $name, string $type = 'outline'): null|string
    {
        $known = $this->markupByType[$type][$name] ?? null;

        if ($known !== null) return $known === false ? null : $known;

        $raw = $this->icons($type)[$name] ?? null;

        if ($raw === null) return null;

        $markup = $this->setting('security', 'sanitize', true)
            ? $this->sanitizer()->sanitize($raw, $this->maxIconBytes())
            : trim($raw);

        if ($markup === null) {
            Log::warning('Icon markup was rejected by the sanitizer.', ['type' => $type, 'icon' => $name]);
        }

        $this->markupByType[$type][$name] = $markup;

        return $markup;
    }


    /**
     * Check whether an icon exists and is usable.
     */
    public function hasIcon(string $name, string $type = 'outline'): bool
    {
        return $this->getMarkup($name, $type) !== null;
    }


    /**
     * Get all available icons. This loads every configured type, so call it explicitly.
     *
     * @return array<string, array<string, string>>
     */
    public function getAll(bool $render = true): array
    {
        $all = [];

        foreach ($this->types() as $type) {
            $all[$type] = [];

            foreach (array_keys($this->icons($type)) as $name) {
                $name = (string)$name;
                $markup = $this->getMarkup($name, $type);

                if ($markup === null) continue;

                $all[$type][$name] = $render ? $this->renderSvg($markup, [], $type) : $markup;
            }
        }

        return $all;
    }


    /**
     * Get the filtered icon set of a type, loading it on first use.
     *
     * Unknown or invalid types are never memoized, so a caller-controlled type
     * cannot grow memory in a long-running worker.
     *
     * @return array<string, string>
     */
    protected function icons(string $type): array
    {
        if (isset($this->iconsByType[$type])) return $this->iconsByType[$type];

        $paths = $this->settings()['path'] ?? [];

        if (!is_array($paths) || !array_key_exists($type, $paths) || !$this->isValidIdentifier($type)) {
            return [];
        }

        return $this->iconsByType[$type] = $this->loadType($type, $paths[$type]);
    }


    /**
     * @return array<string, string>
     */
    protected function loadType(string $type, mixed $configuredPath): array
    {
        $file = $this->resolveSourceFile($type, $configuredPath);

        if ($file === null) return [];


        if (!CacheManager::isCacheEnabled()) return $this->readSet($file) ?? [];


        $size = filesize($file);
        $modified = filemtime($file);

        if ($size === false || $modified === false) return $this->readSet($file) ?? [];


        $key = $this->cacheKeyFor($type, $file, $modified, $size);
        $cached = CacheManager::getSet($key);

        if ($cached !== null) return $cached;


        $set = $this->readSet($file);

        if ($set === null) return [];

        CacheManager::putSet($key, $set);

        return $set;
    }


    /**
     * Read, decode and filter one icon file. Returns null when the file cannot be used.
     *
     * @return array<string, string>|null
     */
    protected function readSet(string $file): ?array
    {
        $size = filesize($file);

        if ($size === false || $size > $this->maxFileBytes()) {
            Log::warning('Icon JSON file is unreadable or exceeds the size limit.', [
                'path'  => $file,
                'limit' => $this->maxFileBytes(),
            ]);
            return null;
        }

        $content = file_get_contents($file);

        if ($content === false) {
            Log::warning('Icon JSON file could not be read.', ['path' => $file]);
            return null;
        }

        try {
            $decoded = json_decode($content, true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            Log::error('Failed to decode icon JSON.', [
                'path'  => $file,
                'error' => $exception->getMessage(),
            ]);
            return null;
        }

        if (!is_array($decoded) || ($decoded !== [] && array_is_list($decoded))) {
            Log::warning('Icon JSON must contain an object.', ['path' => $file]);
            return null;
        }

        return $this->filterIcons($decoded);
    }

    /**/
    /**/
    /**/
    /**/
    /**/
    /**/
    /**/
    /**/
    /**/
    /**/
    /**/
    /**/
    /**/
    /**/
    /**/
    /**/
    /**/
    /**/
    /**/
    /**/
    /**/
    protected function sanitizer(): SvgSanitizer
    {
        return $this->sanitizer ??= new SvgSanitizer();
    }


    /**
     * @return array<string, mixed>
     */
    protected function settings(): array
    {
        return $this->settings ??= (array)config('icon-setting', []);
    }

    protected function setting(string $group, string $key, mixed $default): mixed
    {
        $values = $this->settings()[$group] ?? null;

        return is_array($values) && array_key_exists($key, $values) ? $values[$key] : $default;
    }

    protected function maxFileBytes(): int
    {
        return max(1, (int)$this->setting('security', 'max_file_size', self::DEFAULT_MAX_FILE_BYTES));
    }

    protected function maxIconBytes(): int
    {
        return max(1, (int)$this->setting('security', 'max_icon_size', self::DEFAULT_MAX_ICON_BYTES));
    }

    /**
     * Configured icon types with a valid identifier.
     *
     * @return array<int, string>
     */
    protected function types(): array
    {
        $paths = $this->settings()['path'] ?? [];

        if (!is_array($paths)) return [];

        $types = [];

        foreach (array_keys($paths) as $type) {
            $type = (string)$type;

            if ($this->isValidIdentifier($type)) $types[] = $type;
        }

        return $types;
    }

    /**
     * Render an SVG element around already sanitized markup.
     *
     * @param array<string, mixed> $attributes
     */
    protected function renderSvg(string $markup, array $attributes, string $type): string
    {
        $class = $attributes['class'] ?? '';
        $attributes['class'] = trim((is_string($class) ? $class : '').' '.$type.'-icon');

        $provided = array_change_key_case($attributes, CASE_LOWER);

        foreach (['viewBox' => '0 0 24 24', 'width' => '24', 'height' => '24'] as $name => $default) {
            if (!array_key_exists(strtolower($name), $provided)) {
                $attributes[$name] = $default;
            }
        }
        unset($attributes['xmlns']);

        return '<svg xmlns="http://www.w3.org/2000/svg"'.$this->renderAttributes($attributes).'>'.$markup.'</svg>';
    }


    /**
     * Render HTML attributes. Names are validated and values escaped.
     *
     * Event-handler attributes (on*) are dropped so that attribute arrays built
     * from untrusted input cannot add script handlers.
     *
     * @param array<int|string, mixed> $attributes
     */
    protected function renderAttributes(array $attributes): string
    {
        $output = '';

        foreach ($attributes as $name => $value) {
            if (!is_string($name) || preg_match(self::ATTRIBUTE_NAME_PATTERN, $name) !== 1 || stripos($name, 'on') === 0) {
                continue;
            }

            if ($value === null || $value === false) continue;

            if ($value === true) {
                $output .= ' '.$name;
                continue;
            }

            if (!is_scalar($value)) continue;

            $value = trim((string)$value);

            if ($value === '') continue;

            $output .= ' '.$name.'="'.htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'"';
        }

        return $output;
    }

    /**
     * Render a marker for a missing icon. It is visible only in debug mode and never leaks paths or config.
     */
    protected function renderNotFoundIcon(string $name): string
    {
        if (! config('app.debug', false)) {
            return '';
        }

        $name = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return sprintf('<span class="tkicon-not-found" title="Icon \'%s\' not found">⚠️</span>', $name);
    }

    /**
     * Check whether a value is a valid icon identifier.
     *
     * This does not whitelist icon types: users can define custom types in config.
     */
    protected function isValidIdentifier(string $value): bool
    {
        return preg_match(self::IDENTIFIER_PATTERN, $value) === 1;
    }


    /**
     * Pick the file to read: the configured path, or the published copy when none is configured,
     * then the copy bundled with the package.
     */
    protected function resolveSourceFile(string $type, mixed $configuredPath): ?string
    {
        $candidates = [
            is_string($configuredPath) && trim($configuredPath) !== ''
                ? trim($configuredPath)
                : public_path('vendor/icons/'.$type.'.json'),
            dirname(__DIR__).'/resources/'.$type.'.json',
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate) && is_readable($candidate)) return $candidate;

        }

        return null;
    }

    /**/
    /**/
    /**/
    /**/
    /**/
    /**/
    /**/


    protected function cacheKeyFor(string $type, string $file, int $modified, int $size): string
    {
        $version = md5(implode('|', [
            $file, $modified, $size, self::CACHE_SCHEMA, $this->maxFileBytes(), $this->maxIconBytes(),
        ]));

        return CacheManager::cacheKey().'.'.$type.'.'.substr($version, 0, 16);
    }


    /**
     * Forget everything loaded so far. Called after the cache is cleared.
     */
    public function flush(): void
    {
        $this->iconsByType = [];
        $this->markupByType = [];
        $this->settings = null;
        $this->componentView = null;
    }



    /*
     *
     *
     *
     *
     *
     *
     *
     *
     *
     *
     *
     *
     *
     *
     *
     *
     *
     *
     *
     *
     *
     *
     *
     *
     *
     *
     *
     *
     *
     *
     *
     *
     *
     *
     *
     *
     * */

    /**
     * Load icons from configured paths or package defaults.
     *
     * @throws FileNotFoundException
     */
    protected function loadIcons(): void
    {
        if (!CacheManager::isCacheEnabled()) {
            $this->getIconList();
            return;
        }

        $this->iconsByType = Cache::remember(CacheManager::cacheKey(), CacheManager::getCacheTTL(), function (): array {
            $this->getIconList();
            return $this->iconsByType;
        });
    }

    /**
     * Load icon lists from configured paths.
     *
     * Custom paths have priority over package default resources.
     *
     * @throws FileNotFoundException
     */
    protected function getIconList(): void
    {
        $paths = $this->config['path'] ?? [];

        if (empty($paths)) return;

        foreach ($paths as $type => $path) {
            if (!$this->isValidIdentifier($type)) continue;

            if (!is_string($path) || trim($path) === '') continue;

            $filePath = $this->resolveIconFilePath($type, $path);

            if ($filePath === null) continue;

            $icons = $this->loadJsonFile($filePath);

            if ($icons === null) continue;

            $this->iconsByType[$type] = $this->filterIcons($icons);
        }
    }

    /**
     * Resolve the icon JSON file.
     *
     * Custom configured paths take priority over package resources.
     */
    protected function resolveIconFilePath(string $type, string $customPath): ?string
    {
        $customPath = trim($customPath);

        if (File::exists($customPath)) return $customPath;

        $defaultPath = __DIR__."/../resources/{$type}.json";

        if (File::exists($defaultPath)) return $defaultPath;

        return null;
    }

    /**
     * Load and decode an icon JSON file.
     *
     * @throws FileNotFoundException
     */
    protected function loadJsonFile(string $filePath): ?array
    {
        try {
            $content = File::get($filePath);
            $icons = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        } catch (\JsonException $exception) {
            Log::error('Failed to decode icon JSON.', [
                'path'  => $filePath,
                'error' => $exception->getMessage(),
            ]);
            return null;
        }

        if (!is_array($icons)) {
            Log::warning('Icon JSON must contain an object/array.', [
                'path' => $filePath,
            ]);
            return null;
        }
        return $icons;
    }

    /**
     * Keep only valid icon definitions.
     */
    protected function filterIcons(array $icons): array
    {
        $filtered = [];

        foreach ($icons as $name => $path) {
            if (!is_string($name) || !$this->isValidIdentifier($name) || !is_string($path) || trim($path) === '') {
                continue;
            }
            $filtered[$name] = $path;
        }
        return $filtered;
    }



    /**
     * Get all available icon names.
     */
    public function getIconNames(?string $type = null): array
    {
        if ($type !== null) return array_keys($this->iconsByType[$type] ?? []);

        return array_map(
            static fn(array $icons): array => array_keys($icons),
            $this->iconsByType
        );
    }

}
