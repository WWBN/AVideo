<?php

namespace Tests\Unit;

use Tests\TestCase;

class AdminPluginSettingsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        require_once APP_ROOT . '/admin/functions.php';
    }

    public function testPartialFormPreservesTextAndUnrelatedSettings(): void
    {
        $plugin = (object) ['enabled' => true, 'otherEnabled' => true, 'text' => 'old', 'zero' => 'old', 'blank' => 'old'];
        $saved = applyAdminPluginValues($plugin, ['text' => '1', 'zero' => '0', 'blank' => ''], ['enabled', 'text', 'zero', 'blank']);
        $this->assertFalse($saved->enabled);
        $this->assertTrue($saved->otherEnabled);
        $this->assertSame('1', $saved->text);
        $this->assertSame('0', $saved->zero);
        $this->assertSame('', $saved->blank);
        $this->assertTrue($plugin->enabled);
    }

    public function testSelectionAndTextareaKeepTheirMetadata(): void
    {
        $plugin = (object) [
            'selection' => (object) ['type' => ['0' => 'Off', '1' => 'On'], 'value' => '0'],
            'text' => (object) ['type' => 'textarea', 'value' => 'before', 'help' => 'Keep this'],
        ];
        $text = "First line\nPath: C:\\media\\videos & 'quotes'";
        $saved = applyAdminPluginValues($plugin, ['selection' => '1', 'text' => $text], ['selection', 'text']);
        $this->assertSame('1', $saved->selection->value);
        $this->assertSame($plugin->selection->type, $saved->selection->type);
        $this->assertSame($text, $saved->text->value);
        $this->assertSame('Keep this', $saved->text->help);
        $this->assertSame('before', $plugin->text->value);
        $roundTrip = json_decode(json_encode($saved));
        $this->assertSame($text, $roundTrip->text->value);
    }

    public function testMissingTextAndUnsupportedValuesAreNotOverwritten(): void
    {
        $plugin = (object) ['text' => 'keep', 'nested' => ['a' => 1], 'enabled' => true];
        $saved = applyAdminPluginValues($plugin, ['nested' => 'Array', 'unknown' => 'new', 'enabled' => 'false'], ['text', 'nested', 'unknown', 'enabled']);
        $this->assertSame('keep', $saved->text);
        $this->assertSame(['a' => 1], $saved->nested);
        $this->assertFalse(property_exists($saved, 'unknown'));
        $this->assertFalse($saved->enabled);
    }

    public function testRendererListsOnlyRenderedFieldsAndSupportsNumericObjectValues(): void
    {
        $plugin = (object) [
            'amount' => (object) ['type' => 'number', 'value' => 0],
            'selection' => (object) ['type' => (object) ['a' => 'A', 'b' => 'B'], 'value' => 'b'],
            'nested' => (object) ['internal' => true],
            'array' => ['internal'],
            'enabled' => true,
        ];
        $form = jsonToFormElements($plugin);
        $this->assertSame(['amount', 'selection', 'enabled'], array_keys($form));
        $this->assertStringContainsString("value='0'", $form['amount']);
        $this->assertStringContainsString("value='b' selected", $form['selection']);
        preg_match("/id='([^']+)'/", $form['amount'], $matches);
        $this->assertStringContainsString("for='{$matches[1]}'", $form['amount']);
    }

    public function testSettingsWithoutAHelperNameGetTheSameLabelsAsThePluginsPage(): void
    {
        // Same cases as tests/plugin-parameters-form.test.cjs (pluginParamHumanizeKey()).
        $cases = [
            'hidePrivateVideos' => 'Hide private videos',
            'SuggestedCustomTitle' => 'Suggested custom title',
            'backgroundRGB' => 'Background RGB',
            'titleLabelCSS' => 'Title label CSS',
            'show_in_menu' => 'Show in menu',
            'RTMPServer' => 'RTMP server',
            'hlsURL' => 'HLS URL',
            'API_KEY' => 'API key',
            'Tag1' => 'Tag 1',
            'a' => 'A',
            '___' => '___',
        ];
        foreach ($cases as $key => $label) {
            $this->assertSame($label, getAdminPluginFieldLabel($key), $key);
        }
    }

    public function testRowsUseThePluginNamesDescriptionsAndCategories(): void
    {
        $plugin = (object) ['named' => 'x', 'plain' => true];
        $helper = ['named' => ['name' => 'Named setting', 'description' => 'What it does']];
        $info = ['named' => ['is_advanced' => false, 'is_experimental' => false, 'is_deprecated' => false]];
        $form = jsonToFormElements($plugin, [], $helper, $info);
        $this->assertStringContainsString('Named setting</label>', $form['named']);
        $this->assertStringContainsString("<code class='admin-setting-key'>named</code>", $form['named']);
        $this->assertStringContainsString('What it does', $form['named']);
        $this->assertStringNotContainsString('admin-setting-advanced', $form['named']);
        $this->assertStringContainsString('Plain</label>', $form['plain']);
        $this->assertStringContainsString('admin-setting-boolean', $form['plain']);
        // createTable() hides these rows behind "More options".
        $flags = ['a' => ['is_advanced' => true, 'is_deprecated' => true], 'b' => ['is_advanced' => false], 'c' => 'invalid'];
        $this->assertSame(['advanced', 'deprecated'], getAdminPluginFieldCategories('a', $flags));
        $this->assertSame([], getAdminPluginFieldCategories('b', $flags));
        $this->assertSame([], getAdminPluginFieldCategories('c', $flags));
        $this->assertSame([], getAdminPluginFieldCategories('missing', $flags));
        // A page's own description wins over the plugin's.
        $filtered = jsonToFormElements($plugin, ['named' => 'Page text'], $helper, $info);
        $this->assertSame(['named'], array_keys($filtered));
        $this->assertStringContainsString('Page text', $filtered['named']);
        $this->assertStringNotContainsString('What it does', $filtered['named']);
    }
}
