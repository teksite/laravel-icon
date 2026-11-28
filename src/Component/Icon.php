<?php

namespace Teksite\IconLaravel\Component;


use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;

/**
 * <x-icon>: renders through the view set in "icon-setting.component" when it exists,
 * otherwise through the built-in view.
 */
class Icon extends BaseIcon
{
    public function render(): View|Htmlable|Closure|string
    {
        return view($this->manager()->componentView(), $this->viewData());
    }
}
