<?php

namespace Teksite\IconLaravel\Support;

/**
 * Allowlist sanitizer for the inner markup of an SVG icon.
 *
 * The markup is tokenized strictly and rebuilt from validated tokens only, so
 * nothing that was not explicitly allowed can reach the output. Anything that
 * does not fit the grammar (scripts, event handlers, entities, comments, text
 * nodes, external references, unbalanced tags, ...) makes the whole icon
 * invalid instead of being "repaired", because partial repair is how
 * sanitizers get bypassed.
 *
 * The scan is linear: every quantifier in the tokenizer is possessive.
 */
final class SvgSanitizer
{
    /**
     * Elements that may appear in icon markup. Names are case-sensitive in SVG.
     */
    private const TAGS = [
        'path'           => true, 'circle' => true, 'ellipse' => true, 'rect' => true,
        'line'           => true, 'polyline' => true, 'polygon' => true, 'g' => true,
        'defs'           => true, 'clipPath' => true, 'mask' => true,
        'linearGradient' => true, 'radialGradient' => true, 'stop' => true,
    ];

    /** Attributes that may appear on those elements. */
    private const ATTRIBUTES = [
        'd'                 => true, 'points' => true, 'cx' => true, 'cy' => true, 'r' => true,
        'rx'                => true, 'ry' => true, 'x' => true, 'y' => true, 'x1' => true,
        'y1'                => true, 'x2' => true, 'y2' => true, 'fx' => true, 'fy' => true,
        'width'             => true, 'height' => true, 'transform' => true, 'id' => true,
        'class'             => true, 'fill' => true, 'fill-opacity' => true,
        'fill-rule'         => true, 'clip-rule' => true, 'clip-path' => true,
        'mask'              => true, 'opacity' => true, 'vector-effect' => true,
        'stroke'            => true, 'stroke-width' => true, 'stroke-linecap' => true,
        'stroke-linejoin'   => true, 'stroke-miterlimit' => true,
        'stroke-dasharray'  => true, 'stroke-dashoffset' => true,
        'stroke-opacity'    => true, 'offset' => true, 'stop-color' => true,
        'stop-opacity'      => true, 'gradientUnits' => true,
        'gradientTransform' => true, 'maskUnits' => true,
        'clipPathUnits'     => true,
    ];

    /** Functions that may appear inside attribute values. */
    private const FUNCTIONS = [
        'matrix' => true, 'translate' => true, 'scale' => true, 'rotate' => true,
        'skewX'  => true, 'skewY' => true, 'rgb' => true, 'rgba' => true,
        'hsl'    => true, 'hsla' => true, 'url' => true,
    ];

    private const TOKEN = '~\G\s*+<(?<close>/)?(?<tag>[A-Za-z][A-Za-z0-9]*+)(?<attrs>(?:\s++[^\s=<>"\'/]++\s*+=\s*+(?:"[^"<>]*+"|\'[^\'<>]*+\'))*+)\s*+(?<self>/)?>~';

    private const ATTRIBUTE = '~\s++([^\s=<>"\'/]++)\s*+=\s*+(?:"([^"<>]*+)"|\'([^\'<>]*+)\')~';

    /**
     * Return normalized, safe markup, or null when the icon must be rejected.
     */
    public function sanitize(string $markup, int $maxBytes = 32768): ?string
    {
        $length = strlen($markup);

        if ($length === 0 || $length > $maxBytes || !mb_check_encoding($markup, 'UTF-8')) return null;

        $output = '';
        $stack = [];
        $offset = 0;

        while ($offset < $length) {
            if (preg_match(self::TOKEN, $markup, $token, PREG_UNMATCHED_AS_NULL, $offset) !== 1) {

                return trim(substr($markup, $offset)) === '' && $stack === [] && $output !== ''
                    ? $output
                    : null;
            }

            $offset += strlen($token[0]);
            $tag = $token['tag'];

            if (!isset(self::TAGS[$tag])) return null;


            if ($token['close'] !== null) {
                if ($token['attrs'] !== '' || $token['self'] !== null || array_pop($stack) !== $tag) return null;

                $output .= '</'.$tag.'>';

                continue;
            }

            $attributes = $this->attributes($token['attrs']);

            if ($attributes === null) return null;


            if ($token['self'] !== null) {
                $output .= '<'.$tag.$attributes.'/>';

                continue;
            }

            $output .= '<'.$tag.$attributes.'>';
            $stack[] = $tag;
        }

        return $stack === [] && $output !== '' ? $output : null;
    }

    private function attributes(string $raw): ?string
    {
        if ($raw === '') return '';

        preg_match_all(self::ATTRIBUTE, $raw, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);

        $seen = [];
        $output = '';

        foreach ($matches as $match) {
            $name = $match[1];
            $value = $match[2] ?? $match[3] ?? '';

            if (!isset(self::ATTRIBUTES[$name]) || isset($seen[$name]) || !$this->isSafeValue($value)) return null;


            $seen[$name] = true;
            $output .= ' '.$name.'="'.$value.'"';
        }

        return $output;
    }

    private function isSafeValue(string $value): bool
    {
        if ($value === '') {
            return true;
        }

        // No entities, quotes, angle brackets, colons or backslashes: this closes
        // every "javascript:", "data:" and "&#x..;" trick in one rule.
        if (preg_match('~^[A-Za-z0-9\s.,\-+#()%_]*+$~', $value) !== 1) return false;


        if (!str_contains($value, '(')) return true;

        // Every "(" must belong to an allowed function call.
        $calls = preg_match_all('~([A-Za-z]++)\(~', $value, $functions);

        if ($calls !== substr_count($value, '(')) return false;

        foreach ($functions[1] as $function) {
            if (!isset(self::FUNCTIONS[$function])) {
                return false;
            }
        }

        // url() may only reference a local fragment.
        if (preg_match_all('~url\(([^)]*)\)~', $value, $references) > 0) {
            foreach ($references[1] as $reference) {
                if (preg_match('~^#[A-Za-z0-9_-]++$~', $reference) !== 1) return false;
            }
        }

        return true;
    }
}
