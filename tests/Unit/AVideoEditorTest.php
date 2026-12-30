<?php

namespace Tests\Unit\AVideoEditorFixture;

use PHPUnit\Framework\TestCase;

function __($text)
{
    return $text;
}

function getURL($file)
{
    return "/{$file}";
}

class User
{
    public static function getNameIdentificationById($id)
    {
        return "user {$id}";
    }
}

class Layout
{
    public static function getVideoAutocomplete($value, $id) {}
}

class UserGroups
{
    public static function getAllUsersGroupsArray()
    {
        return array_fill(1, 500, 'Group') + [501 => 'Last & final'];
    }

    public static function getAllUsersGroups()
    {
        $groups = [];
        foreach (self::getAllUsersGroupsArray() as $id => $name) {
            $groups[] = ['id' => $id, 'group_name' => $name];
        }
        return array_slice($groups, 0, $_REQUEST['rowCount']);
    }
}

class Video
{
    private $id;

    public function __construct($title, $filename, $id)
    {
        $this->id = $id;
    }

    public function getTitle()
    {
        return "video {$this->id}";
    }
}

class AVideoEditorTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        if (!class_exists(__NAMESPACE__ . '\AVideoEditor', false)) {
            $source = file_get_contents(APP_ROOT . '/objects/AVideoEditor.php');
            eval('namespace ' . __NAMESPACE__ . '; use Closure;' . substr($source, strpos($source, '<?php') + 5));
        }
    }

    private function render(array $config)
    {
        ob_start();
        AVideoEditor::printEditor($config + ['name' => 'Plan', 'url' => 'plugin/X/View/Plan/']);
        return ob_get_clean();
    }

    private function options($html)
    {
        $this->assertSame(1, preg_match('/avideoEditor\((\{.*\})\); \}\);<\/script>/', $html, $match));
        return json_decode($match[1], true, 512, JSON_THROW_ON_ERROR);
    }

    public function testGroupChoicesIncludeGroupsAfterTheFirstPage(): void
    {
        $request = $_REQUEST;
        $html = $this->render(['fields' => ['groups' => ['type' => AVideoEditor::TYPE_USER_GROUPS, 'label' => 'Groups']]]);
        $this->assertSame($request, $_REQUEST);
        $this->assertStringContainsString('value="501" name="groups[]"', $html);
        $this->assertStringContainsString('Last &amp; final', $html);
    }

    public function testScriptReceivesTheDefaultVideoForNewSchedules(): void
    {
        $html = $this->render(['fields' => ['video' => ['type' => AVideoEditor::TYPE_VIDEO, 'label' => 'Video', 'value' => 12]]]);
        $this->assertSame(12, $this->options($html)['fields'][0]['value']);
    }

    public function testTimestampControlAcceptsSeconds(): void
    {
        $html = $this->render(['fields' => ['starts' => ['type' => AVideoEditor::TYPE_TIMESTAMP, 'label' => 'Starts']]]);
        $this->assertStringContainsString('type="datetime-local"', $html);
        $this->assertStringContainsString('step="1"', $html);
    }

    public function testNamesFromTheDatabaseNeverBecomeMarkup(): void
    {
        $html = $this->render([
            'editTitle' => '</script><b>',
            'fields' => ['plans_id' => ['label' => 'Plan', 'type' => AVideoEditor::TYPE_SELECT, 'options' => [1 => '"><script>alert(1)</script>', 2 => 'A &amp; B']]],
            'columns' => ['plans_id' => '<i>Plan</i>'],
        ]);
        $this->assertStringNotContainsString('<script>alert', $html);
        $this->assertStringNotContainsString('<i>Plan', $html);
        $this->assertStringContainsString('>A &amp; B</option>', $html);
        $this->assertSame('</script><b>', $this->options($html)['editTitle']);
    }

    public function testRequiredIsNotUsedInsideTheClosedSection(): void
    {
        $field = ['label' => 'Json', 'type' => AVideoEditor::TYPE_JSON, 'required' => true];
        $this->assertStringContainsString('required="required"', $this->render(['fields' => ['json' => $field]]));
        $html = $this->render(['fields' => ['json' => $field + ['advanced' => true]]]);
        $this->assertStringNotContainsString('required="required"', $html);
        $this->assertStringContainsString('<details', $html);
    }

    public function testListWithoutFormHasNoEditOrActions(): void
    {
        $html = $this->render(['canDelete' => false, 'columns' => ['id' => '#']]);
        $this->assertStringNotContainsString('<form', $html);
        $this->assertStringNotContainsString('<th>Actions</th>', $html);
        $this->assertFalse($this->options($html)['canEdit']);
    }

    public function testEditOnlyScreenStartsWithSaveDisabled(): void
    {
        $html = $this->render(['canCreate' => false, 'fields' => ['name' => ['label' => 'Name']]]);
        $this->assertStringContainsString('type="submit" disabled', $html);
    }

    public function testStatusColumnAndCustomFieldNamesReachTheScript(): void
    {
        $options = $this->options($this->render([
            'fields' => ['status' => ['label' => 'Status', 'type' => AVideoEditor::TYPE_STATUS], 'start' => ['label' => 'Start', 'name' => 'start_date']],
            'columns' => ['status' => 'Status'],
        ]));
        $this->assertSame(['a' => 'Active', 'i' => 'Inactive'], $options['columns'][0]['options']);
        $this->assertSame('status', $options['columns'][0]['type']);
        $this->assertSame(['start', 'start_date'], [$options['fields'][1]['row'], $options['fields'][1]['name']]);
    }

    public function testNamesAndOptionsAcceptMissingRows(): void
    {
        $this->assertSame([], AVideoEditor::addNames(false));
        $rows = AVideoEditor::addNames([['users_id' => 3, 'videos_id' => null]], ['users_id', 'videos_id']);
        $this->assertSame('user 3', $rows[0]['users_id_name']);
        $this->assertSame('', $rows[0]['videos_id_name']);
        $this->assertSame([5 => '#5', 6 => 'Gold'], AVideoEditor::getOptions([['id' => 5, 'name' => ''], ['id' => 6, 'name' => 'Gold']]));
    }
}
