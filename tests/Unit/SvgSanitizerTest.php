<?php

namespace Teksite\IconLaravel\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Teksite\IconLaravel\Support\SvgSanitizer;

/**
 * The sanitizer is a pure class, so these tests need no Laravel application.
 */
class SvgSanitizerTest extends TestCase
{
    private SvgSanitizer $sanitizer;

    protected function setUp(): void
    {
        $this->sanitizer = new SvgSanitizer();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function attackPayloads(): array
    {
        return [
            'script tag' => ["<path d='M0,0'/><script>alert(1)</script>"],
            'event handler attribute' => ["<path d='M0,0' onload='alert(1)'/>"],
            'svg breakout' => ["</svg><img src=x onerror=alert(1)>"],
            'foreignObject' => ["<foreignObject><div></div></foreignObject>"],
            'external use' => ["<use href='https://evil.test/x.svg#a'/>"],
            'style element' => ["<style>*{background:url(//evil)}</style>"],
            'javascript url' => ["<path d='M0,0' fill='javascript:alert(1)'/>"],
            'entity encoded javascript' => ["<path d='M0,0' fill='&#106;avascript:alert(1)'/>"],
            'external css url' => ["<path d='M0,0' fill='url(https://evil.test/x)'/>"],
            'attribute quote breakout' => ["<path d='M0,0' fill='\"><script>'/>"],
            'unbalanced closing tag' => ["<path d='M0,0'/></g>"],
            'unclosed group' => ["<g><path d='M0,0'/>"],
            'blade echo in attribute' => ["<path d='{{ system(\"id\") }}'/>"],
            'blade echo as text' => ["{{ system('id') }}<path d='M0,0'/>"],
            'php tag' => ["<?php system('id'); ?><path d='M0,0'/>"],
            'html comment' => ["<!-- x --><path d='M0,0'/>"],
            'cdata' => ["<![CDATA[x]]><path d='M0,0'/>"],
            'bare text node' => ["hello<path d='M0,0'/>"],
            'duplicate attribute' => ["<path d='M0,0' d='M1,1'/>"],
            'unquoted attribute' => ["<path d=M0,0 />"],
            'style attribute' => ["<path d='M0,0' style='fill:url(//evil)'/>"],
            'xlink href' => ["<path d='M0,0' xlink:href='javascript:1'/>"],
            'attribute without value' => ["<path onclick />"],
            'invalid utf-8' => ["<path d='\xff'/>"],
            'empty input' => [''],
            'whitespace only' => ["  \n "],
        ];
    }

    #[DataProvider('attackPayloads')]
    public function test_unsafe_markup_is_rejected_as_a_whole(string $payload): void
    {
        $this->assertNull($this->sanitizer->sanitize($payload));
    }

    public function test_markup_over_the_size_limit_is_rejected(): void
    {
        $markup = "<path d='".str_repeat('M0,0', 5000)."'/>";

        $this->assertNull($this->sanitizer->sanitize($markup, 1024));
        $this->assertNotNull($this->sanitizer->sanitize($markup, 65536));
    }

    public function test_plain_shapes_gradients_and_transforms_are_accepted(): void
    {
        $gradient = "<defs><linearGradient id='g1' x1='0' y1='0' x2='1' y2='1'>"
            ."<stop offset='0' stop-color='#fff'/></linearGradient></defs><path d='M0,0' fill='url(#g1)'/>";
        $transform = "<g transform='translate(1,2) rotate(45)'><path d='M0,0'/></g>";

        $this->assertNotNull($this->sanitizer->sanitize($gradient));
        $this->assertNotNull($this->sanitizer->sanitize($transform));
        $this->assertNotNull($this->sanitizer->sanitize("<path d='M0,0'/> "));
    }

    public function test_output_is_rebuilt_from_validated_tokens(): void
    {
        $output = $this->sanitizer->sanitize("<path   d = 'M0,0'   fill='none' />");

        $this->assertNotNull($output);
        $this->assertStringContainsString('<path', $output);
        $this->assertStringContainsString('d="M0,0"', $output);
        $this->assertStringNotContainsString("'", $output);
    }

    public function test_a_hostile_input_cannot_make_the_tokenizer_fail_open(): void
    {
        // A very long run of the same character must be rejected quickly, never accepted.
        $payload = '<path d="'.str_repeat('a', 30000).'"';

        $this->assertNull($this->sanitizer->sanitize($payload));
    }

    public function test_every_bundled_icon_passes_the_allowlist(): void
    {
        $icons = json_decode(
            (string) file_get_contents(__DIR__.'/../../src/resources/outline.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $rejected = [];

        foreach ($icons as $name => $markup) {
            if ($this->sanitizer->sanitize($markup) === null) {
                $rejected[] = $name;
            }
        }

        $this->assertSame([], $rejected, 'bundled icons rejected by the sanitizer');
    }
}
