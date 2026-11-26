<?php

namespace Teksite\IconLaravel\Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Teksite\IconLaravel\Component\Icon;
use Teksite\IconLaravel\Component\TekIcon;
use Teksite\IconLaravel\Tests\TestCase;

/**
 * Icon files and component props are untrusted. They must never be compiled as
 * Blade or PHP, and must never break out of the generated <svg> element.
 */
class BladeInjectionTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function components(): array
    {
        return [
            'x-icon' => ['x-icon'],
            'x-tkicon' => ['x-tkicon'],
        ];
    }

    #[DataProvider('components')]
    public function test_blade_and_php_code_in_an_icon_file_is_never_executed(string $tag): void
    {
        $marker = $this->fixturePath.'/pwned.txt';

        Config::set('icon-setting.path.outline', $this->putJsonFixture('outline.json', [
            'echo' => "<path d='{{ file_put_contents(\"{$marker}\", \"x\") }}'/>",
            'directive' => "<path d='@php file_put_contents(\"{$marker}\", \"x\") @endphp'/>",
            'raw' => "<path d='M0,0'/>{!! file_put_contents(\"{$marker}\", \"x\") !!}",
            'php' => "<?php file_put_contents(\"{$marker}\", \"x\"); ?><path d='M0,0'/>",
        ]));

        foreach (['echo', 'directive', 'raw', 'php'] as $icon) {
            Blade::render("<{$tag} icon=\"{$icon}\" />");
        }

        $this->assertFileDoesNotExist($marker);
    }

    public function test_hostile_prop_values_cannot_inject_template_code(): void
    {
        $marker = $this->fixturePath.'/pwned.txt';
        $hostile = "x{{ file_put_contents('{$marker}', 'x') }}@php file_put_contents('{$marker}', 'x') @endphp";

        foreach ([Icon::class, TekIcon::class] as $class) {
            Blade::renderComponent(new $class(icon: 'arrow-down', title: $hostile, type: $hostile));
            Blade::renderComponent(new $class(icon: $hostile));
        }

        $this->assertFileDoesNotExist($marker);
    }

    #[DataProvider('components')]
    public function test_an_icon_that_tries_to_close_the_svg_element_is_not_rendered(string $tag): void
    {
        Config::set('icon-setting.path.outline', $this->putJsonFixture('outline.json', [
            'breakout' => '</svg><img src=x onerror=alert(1)>',
            'script' => "<path d='M0,0'/><script>alert(1)</script>",
        ]));

        foreach (['breakout', 'script'] as $icon) {
            $html = Blade::render("<{$tag} icon=\"{$icon}\" />");

            $this->assertStringNotContainsString('<img', $html);
            $this->assertStringNotContainsString('<script', $html);
        }
    }

    #[DataProvider('components')]
    public function test_the_title_is_escaped(string $tag): void
    {
        $class = $tag === 'x-icon' ? Icon::class : TekIcon::class;

        $html = Blade::renderComponent(new $class(icon: 'arrow-down', title: '<script>alert(1)</script>'));

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function test_a_custom_view_receives_sanitized_markup_only(): void
    {
        $this->app['view']->addLocation($this->fixturePath);
        File::put($this->fixturePath.'/custom-icon.blade.php', '<i>{!! $path !!}</i>');
        Config::set('icon-setting.component', 'custom-icon');
        Config::set('icon-setting.path.outline', $this->putJsonFixture('outline.json', [
            'evil' => "<path d='M0,0'/><script>alert(1)</script>",
        ]));

        $this->assertStringNotContainsString('<script', Blade::render('<x-icon icon="evil" />'));
    }
}
