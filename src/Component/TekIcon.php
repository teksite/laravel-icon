<?php

namespace Teksite\IconLaravel\Component;

use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Teksite\IconLaravel\Service\IconManager;

/**
 * <x-tkicon>: always renders through the built-in view, ignoring "icon-setting.component".
 */
class TekIcon extends BaseIcon
{
    public function render(): View|Htmlable|Closure|string
    {
        return view(IconManager::BUILTIN_VIEW, $this->viewData());
    }
}
