<?php

namespace Teksite\IconLaravel\Component;

use Illuminate\View\Component;
use Teksite\IconLaravel\Service\IconManager;

/**
 * Shared props and data of the icon components.
 *
 * The icon markup is never compiled as Blade: it is handed to a view as data and
 * echoed there, so icon files cannot execute template code.
 */
abstract class BaseIcon extends Component
{
    private ?IconManager $manager = null;

    public function __construct(
        public string $icon,
        public ?string $title = null,
        public ?string $type = 'outline',
        public string $viewbox = '0 0 24 24',
        public string $x = '0',
        public string $y = '0',
        public string $width = '24',
        public string $height = '24',
        public string $strokeWidth = '1',
        public string $strokeLinecap = 'round',
        public string $strokeLinejoin = 'round',
    ) {
    }

    /**
     * Resolve the manager lazily so that creating a component costs no container lookup.
     */
    protected function manager(): IconManager
    {
        return $this->manager ??= app(IconManager::class);
    }

    /**
     * Data passed to the icon view: the sanitized markup, and whether to flag a missing icon (debug only).
     *
     * @return array{path: string, missing: bool}
     */
    protected function viewData(): array
    {
        $markup = $this->manager()->getMarkup($this->icon, $this->type ?? 'outline');

        return [
            'path' => $markup ?? '',
            'missing' => $markup === null && (bool) config('app.debug', false),
        ];
    }
}
