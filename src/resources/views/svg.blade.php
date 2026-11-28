@php
    $iconClasses = 'tkicon '.$icon.' '.($type ?? 'outline').'-icon'.(! empty($missing) ? ' tkicon-not-found' : '');
@endphp
<svg x="{{ $x }}" y="{{ $y }}" width="{{ $width }}" height="{{ $height }}" viewBox="{{ $viewbox }}" {{ $attributes->merge(['class' => $iconClasses]) }} data-icon="{{ $icon }}" stroke-width="{{ $strokeWidth }}" stroke-linecap="{{ $strokeLinecap }}" stroke-linejoin="{{ $strokeLinejoin }}" xmlns="http://www.w3.org/2000/svg">
    @if($title)
        <title>{{ $title }}</title>
    @endif
    {!! $path !!}
</svg>
