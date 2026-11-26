<?php

namespace Teksite\IconLaravel\Tests\Unit;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use ReflectionProperty;
use Teksite\IconLaravel\Service\IconManager;
use Teksite\IconLaravel\Tests\TestCase;

/**
 * Security and resource-budget behavior of IconManager: untrusted icon files,
 * untrusted attribute arrays, and lazy loading.
 */
class IconManagerSecurityTest extends TestCase
{
    public function test_an_icon_with_script_markup_is_rejected_and_renders_nothing(): void
    {
        Log::spy();

        Config::set('icon-setting.path.outline', $this->putJsonFixture('outline.json', [
            'safe' => "<path d='M0,0'/>",
            'evil' => "<path d='M0,0'/><script>alert(1)</script>",
        ]));

        $manager = new IconManager();

        $this->assertTrue($manager->hasIcon('safe'));
        $this->assertFalse($manager->hasIcon('evil'));
        $this->assertSame('', $manager->getIcon('evil'));
        $this->assertNull($manager->getIcon('evil', render: false));
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_blade_syntax_inside_an_icon_is_rejected(): void
    {
        Config::set('icon-setting.path.outline', $this->putJsonFixture('outline.json', [
            'blade' => "<path d='{{ system(\"id\") }}'/>",
        ]));

        $this->assertFalse((new IconManager())->hasIcon('blade'));
    }

    public function test_sanitizing_can_be_switched_off_by_config(): void
    {
        Config::set('icon-setting.security.sanitize', false);
        Config::set('icon-setting.path.outline', $this->putJsonFixture('outline.json', [
            'custom' => "<path d='M0,0' data-x='1'/>",
        ]));

        $this->assertTrue((new IconManager())->hasIcon('custom'));
    }

    public function test_an_icon_over_the_per_icon_limit_is_filtered_out(): void
    {
        Config::set('icon-setting.security.max_icon_size', 100);
        Config::set('icon-setting.path.outline', $this->putJsonFixture('outline.json', [
            'small' => "<path d='M0,0'/>",
            'large' => "<path d='".str_repeat('M0,0', 100)."'/>",
        ]));

        $this->assertSame(['small'], (new IconManager())->getIconNames('outline'));
    }

    public function test_a_file_over_the_size_limit_is_not_decoded(): void
    {
        Log::spy();

        Config::set('icon-setting.security.max_file_size', 64);
        Config::set('icon-setting.path.outline', $this->putJsonFixture('outline.json', [
            'one' => "<path d='M0,0'/>",
            'two' => "<path d='".str_repeat('M0,0', 50)."'/>",
        ]));

        $this->assertSame([], (new IconManager())->getIconNames('outline'));
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_a_json_list_is_not_accepted_as_an_icon_set(): void
    {
        Config::set('icon-setting.path.outline', $this->putJsonFixture('outline.json', ["<path d='M0,0'/>"]));

        $this->assertSame([], (new IconManager())->getIconNames('outline'));
    }

    public function test_a_directory_as_configured_path_falls_back_to_the_bundled_set(): void
    {
        Config::set('icon-setting.path.outline', $this->fixturePath);

        $this->assertTrue((new IconManager())->hasIcon('arrow-down'));
    }

    public function test_null_path_resolves_the_bundled_set(): void
    {
        Config::set('icon-setting.path.outline', null);

        $this->assertTrue((new IconManager())->hasIcon('arrow-down'));
    }

    public function test_attribute_names_are_validated_and_event_handlers_are_dropped(): void
    {
        $svg = (new IconManager())->getIcon('arrow-down', attributes: [
            'onclick' => 'alert(1)',
            'onmouseover' => 'alert(2)',
            'bad name' => '1',
            'x"y' => '1',
            '><script>' => '1',
            0 => 'numeric-key',
            'data-ok' => 'yes',
        ]);

        $this->assertStringNotContainsString('onclick', $svg);
        $this->assertStringNotContainsString('onmouseover', $svg);
        $this->assertStringNotContainsString('bad name', $svg);
        $this->assertStringNotContainsString('<script>', $svg);
        $this->assertStringNotContainsString('numeric-key', $svg);
        $this->assertStringContainsString('data-ok="yes"', $svg);
    }

    public function test_default_dimensions_are_added_but_never_override_caller_values(): void
    {
        $manager = new IconManager();

        $defaults = $manager->getIcon('arrow-down');
        $custom = $manager->getIcon('arrow-down', attributes: ['width' => '48', 'height' => '48', 'viewBox' => '0 0 48 48']);

        $this->assertStringContainsString('viewBox="0 0 24 24"', $defaults);
        $this->assertStringContainsString('width="48"', $custom);
        $this->assertSame(1, substr_count($custom, 'viewBox='));
    }

    public function test_a_caller_supplied_xmlns_does_not_duplicate_the_namespace(): void
    {
        $svg = (new IconManager())->getIcon('arrow-down', attributes: ['xmlns' => 'http://evil.test']);

        $this->assertSame(1, substr_count($svg, 'xmlns='));
        $this->assertStringNotContainsString('evil.test', $svg);
    }

    public function test_the_debug_marker_escapes_the_name_and_does_not_leak_paths(): void
    {
        Config::set('app.debug', true);

        $marker = (new IconManager())->getIcon('"><script>alert(1)</script>');

        $this->assertStringNotContainsString('<script>', $marker);
        $this->assertStringNotContainsString('vendor/icons', $marker);
        $this->assertStringNotContainsString(base_path(), $marker);
    }

    public function test_nothing_is_loaded_until_an_icon_is_requested(): void
    {
        $manager = new IconManager();

        $this->assertSame([], $this->loadedTypes($manager));

        $manager->hasIcon('arrow-down');

        $this->assertSame(['outline'], array_keys($this->loadedTypes($manager)));
    }

    public function test_unknown_or_hostile_types_are_never_memoized(): void
    {
        $manager = new IconManager();

        foreach (['../etc', 'not configured', 'nope', str_repeat('a', 100)] as $type) {
            $this->assertFalse($manager->hasIcon('arrow-down', $type));
        }

        $this->assertSame([], $this->loadedTypes($manager));
    }

    public function test_flush_makes_the_manager_pick_up_a_changed_file(): void
    {
        $file = $this->putJsonFixture('outline.json', ['v1' => "<path d='M1,1'/>"]);
        Config::set('icon-setting.path.outline', $file);

        $manager = new IconManager();
        $this->assertTrue($manager->hasIcon('v1'));

        file_put_contents($file, json_encode(['v2' => "<path d='M2,2'/>"]));
        $this->assertTrue($manager->hasIcon('v1'), 'a loaded set is memoized for the life of the instance');

        $manager->flush();

        $this->assertTrue($manager->hasIcon('v2'));
        $this->assertFalse($manager->hasIcon('v1'));
    }

    /**
     * @return array<string, mixed>
     */
    private function loadedTypes(IconManager $manager): array
    {
        return (new ReflectionProperty(IconManager::class, 'iconsByType'))->getValue($manager);
    }
}
