<?php

/**
 * Standard plugin editor: a form, the table with the saved records and, for a whole page, the panel with tabs.
 * The behavior is in view/js/avideoEditor.js and the look in view/css/main.css (.content-editor-*), so a screen is only a
 * description of its fields and columns. Do not copy this markup into a plugin.
 */
class AVideoEditor
{
    const TYPE_CHECKBOX = 'checkbox';
    const TYPE_DATE = 'date';
    const TYPE_HIDDEN = 'hidden';
    const TYPE_HTML = 'html';
    const TYPE_JSON = 'json';
    const TYPE_NUMBER = 'number';
    const TYPE_PLAYLIST = 'playlist';
    const TYPE_SELECT = 'select';
    const TYPE_STATUS = 'status';
    const TYPE_TEXT = 'text';
    const TYPE_TEXTAREA = 'textarea';
    const TYPE_TIMESTAMP = 'timestamp';
    const TYPE_USER = 'user';
    const TYPE_USER_GROUPS = 'usergroups';
    const TYPE_VIDEO = 'video';

    const JSON_FLAGS = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;

    /** Types small enough to share a line. */
    const SHORT_TYPES = array(self::TYPE_CHECKBOX, self::TYPE_DATE, self::TYPE_NUMBER, self::TYPE_STATUS, self::TYPE_TIMESTAMP);

    /** Types with a search box: the id is in a hidden input that a form reset does not clear. */
    const AUTOCOMPLETE_TYPES = array(self::TYPE_PLAYLIST, self::TYPE_USER, self::TYPE_VIDEO);

    private static $assetsPrinted = false;

    private static function esc($text)
    {
        // saved names and translations can be HTML encoded already
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8', false);
    }

    public static function getStatusOptions()
    {
        return array('a' => __('Active'), 'i' => __('Inactive'));
    }

    public static function getYesNoOptions()
    {
        return array(1 => __('Yes'), 0 => __('No'));
    }

    /**
     * Add the user name and the video title to the rows of a list endpoint, as {key}_name, to show them instead of the ids.
     * @param array|bool $rows
     * @param array $keys columns with a user id (users_id...) or a video id (videos_id)
     */
    public static function addNames($rows, $keys = array('users_id'))
    {
        $names = array();
        $rows = is_array($rows) ? $rows : array();
        foreach ($rows as $index => $row) {
            foreach ($keys as $key) {
                $id = intval($row[$key] ?? 0);
                $isVideo = strpos($key, 'videos_id') === 0;
                $cacheKey = ($isVideo ? 'v' : 'u') . $id;
                if (!isset($names[$cacheKey])) {
                    $names[$cacheKey] = '';
                    if (!empty($id)) {
                        $names[$cacheKey] = $isVideo ? (new Video('', '', $id))->getTitle() : User::getNameIdentificationById($id);
                    }
                }
                $rows[$index]["{$key}_name"] = $names[$cacheKey];
            }
        }
        return $rows;
    }

    /**
     * Select options from database rows.
     * @param array $rows
     * @param string|Closure $label column name or function ($row) that returns the text
     */
    public static function getOptions($rows, $label = 'name')
    {
        $options = array();
        foreach (is_array($rows) ? $rows : array() as $row) {
            $text = $label instanceof Closure ? $label($row) : ($row[$label] ?? '');
            $options[$row['id']] = trim((string) $text) === '' ? "#{$row['id']}" : $text;
        }
        return $options;
    }

    /**
     * Print a whole editor page. Check the permissions before calling it.
     * @param string $plugin
     * @param string $icon Font Awesome classes
     * @param array $tabs id => array(icon, translated label, callable or path from the site root of the file with the content)
     * @param array $options title, help (path of the tour JSON), actions (extra trusted HTML for the header), active (tab id),
     *                       scripts and styles (extra local files of the page)
     */
    public static function printPage($plugin, $icon, $tabs, $options = array())
    {
        $title = empty($options['title']) ? $plugin : $options['title'];
        $_page = new Page(array($title));
        $_page->loadBasicCSSAndJS($options['scripts'] ?? array(), $options['styles'] ?? array());
        echo '<div class="container-fluid">';
        self::printTabs($plugin, $icon, $tabs, $options);
        echo '</div>';
        $_page->print();
    }

    /** The panel of printPage(), to use inside another page. */
    public static function printTabs($plugin, $icon, $tabs, $options = array())
    {
        global $global;
        $actions = $options['actions'] ?? '';
        if (!empty($options['help'])) {
            $actions .= getTourHelpButton($options['help']);
        }
        if (User::isAdmin()) {
            $actions .= AVideoPlugin::getSwitchButton($plugin);
        }
        $active = isset($options['active'], $tabs[$options['active']]) ? $options['active'] : array_key_first($tabs);
        echo '<div class="panel panel-default content-editor-page">';
        echo Page::getPanelHeader(__(empty($options['title']) ? $plugin : $options['title']), $icon, $actions);
        echo '<div class="panel-body">';
        echo count($tabs) > 1 ? '<ul class="nav nav-tabs content-tabs">' : '';
        foreach (count($tabs) > 1 ? $tabs : array() as $id => $tab) {
            echo '<li' . ($id === $active ? ' class="active"' : '') . '><a data-toggle="tab" href="#' . self::esc($id) . '"><i class="'
                . self::esc($tab[0]) . '" aria-hidden="true"></i> ' . self::esc($tab[1]) . '</a></li>';
        }
        echo count($tabs) > 1 ? '</ul>' : '';
        echo '<div class="tab-content">';
        foreach ($tabs as $id => $tab) {
            echo '<div id="' . self::esc($id) . '" class="tab-pane fade' . ($id === $active ? ' in active' : '') . '">';
            if (is_string($tab[2])) {
                include $global['systemRootPath'] . $tab[2];
            } else {
                $tab[2]();
            }
            echo '</div>';
        }
        echo '</div></div></div>';
    }

    /**
     * Print the form and the table of one kind of record.
     *
     * name: prefix of the element ids (#panel{name}Form, #{name}Table, #{name}{field})
     * url: folder of the endpoints, from the site root
     * endpoints: list, save and delete, when they are not list.json.php, add.json.php and delete.json.php
     * fields: row key => array(label, type, name, options, value, required, attributes, help, short, advanced, decode, id, html);
     *         an empty list prints only the table. "name" is for an endpoint that expects another name than the row key,
     *         "decode" for values that the setter saves HTML encoded, "html" with "id" is a custom element that is filled like the others;
     *         "timestamp" shows a date picker for a column with a Unix time, its "value" (Unix time) fills each new record,
     *         and so does the "value" (users_id) of "user"
     * columns: row key => title, or array(title, type, text, sub, photo, poster, visible, orderable, className);
     *          types: text, main, clamp, price, status, bool, timestamp, html (already safe HTML from the endpoint);
     *          "text" (what is shown instead of the value), "sub" (list of small lines), "photo" (user) and "poster" (video) are other row keys
     * legacyResponse: the list endpoint answers {current, rowCount, total, rows}
     * rowTitle, deleteMessage: text with {column} placeholders
     * icon, newTitle, editTitle, canCreate, canEdit, canDelete, saveAs, serverSide, searching, order, actions, data, formHtml
     * filters: fields (like "fields") printed over the table and sent to the list endpoint, which reloads on each change
     * deleteTitle, deleteIcon, deletedMessage: when the delete endpoint does something else, such as canceling a subscription
     * customEdit: there is no form, the edit button (editTitle, editIcon) calls edit(row) of the JavaScript extension
     * actions: extra buttons of each row, name => array(icon, title, button class); handled by onAction() in JavaScript,
     *          canActionRow() hides a button in some rows
     * formHtml: trusted HTML printed after the fields
     * What a description cannot express goes in avideoEditor.extend(name, {...}), see view/js/avideoEditor.js
     */
    public static function printEditor($config)
    {
        $config += array(
            'fields' => array(), 'columns' => array(), 'endpoints' => array(), 'actions' => array(), 'icon' => 'fas fa-edit', 'editIcon' => 'fas fa-edit', 'formHtml' => '',
            'newTitle' => __('New'), 'editTitle' => __('Edit'), 'rowTitle' => '#{id}', 'deleteMessage' => __('You will not be able to recover this action!'),
            'deleteTitle' => __('Delete'), 'deleteIcon' => 'fas fa-trash', 'deletedMessage' => __('Item deleted!'), 'filters' => array(),
            'canCreate' => true, 'canEdit' => true, 'canDelete' => true, 'customEdit' => false, 'saveAs' => false, 'serverSide' => false, 'searching' => true, 'order' => array(array(0, 'desc')),
        );
        $fields = $config['fields'];
        $hasForm = !empty($fields) && ($config['canCreate'] || $config['canEdit']);
        $canEdit = $config['canEdit'] && ($hasForm || $config['customEdit']);
        self::printAssets();
        echo '<div class="content-editor' . ($hasForm ? '' : ' content-editor-list') . '">';
        if ($hasForm) {
            self::printForm($config);
        }
        echo '<div>';
        self::printFilters($config);
        echo '<table id="' . self::esc($config['name']) . 'Table" class="table table-hover table-striped" width="100%"><thead><tr>';
        $columns = array();
        foreach ($config['columns'] as $key => $column) {
            $column = is_array($column) ? $column : array('title' => $column);
            $field = $fields[$key] ?? array();
            $options = self::getFieldOptions($field);
            if (!isset($column['type'])) {
                $column['type'] = self::getColumnType($key, $field['type'] ?? '');
            }
            if (!isset($column['options']) && !empty($options)) {
                $column['options'] = $options;
            }
            if (isset($column['options'])) {
                $column['options'] = (object) $column['options'];
            }
            $column['data'] = $key;
            echo '<th>' . self::esc($column['title']) . '</th>';
            unset($column['title']);
            $columns[] = $column;
        }
        $hasActions = $canEdit || $config['canDelete'] || !empty($config['actions']);
        echo($hasActions ? '<th>' . __('Actions') . '</th>' : '') . '</tr></thead></table></div></div>';

        $jsFields = array();
        foreach ($hasForm ? $fields : array() as $name => $field) {
            $type = $field['type'] ?? self::TYPE_TEXT;
            if ($type === self::TYPE_HTML && empty($field['id'])) {
                continue;
            }
            $jsFields[] = array('row' => $name, 'name' => $field['name'] ?? $name, 'id' => self::getFieldId($config['name'], $name, $field), 'type' => $type, 'decode' => !empty($field['decode']),
                'required' => !empty($field['required']),
                'value' => ($type === self::TYPE_TIMESTAMP || in_array($type, self::AUTOCOMPLETE_TYPES, true)) ? intval($field['value'] ?? 0) : 0);
        }
        $js = array_intersect_key($config, array_flip(array('name', 'url', 'endpoints', 'newTitle', 'editTitle', 'editIcon', 'rowTitle', 'deleteMessage', 'deleteTitle', 'deleteIcon', 'deletedMessage', 'canCreate', 'canDelete', 'serverSide', 'searching', 'legacyResponse', 'order')));
        $js['canEdit'] = $canEdit;
        $js['endpoints'] = (object) $config['endpoints'];
        $js['data'] = (object) ($config['data'] ?? array());
        $js['actions'] = (object) $config['actions'];
        $js['fields'] = $jsFields;
        $js['columns'] = $columns;
        echo '<script type="text/javascript">$(function () { avideoEditor(' . json_encode($js, self::JSON_FLAGS) . '); });</script>';
    }

    private static function getColumnType($key, $fieldType)
    {
        $types = array(self::TYPE_STATUS => 'status', self::TYPE_TEXTAREA => 'clamp', self::TYPE_JSON => 'clamp', self::TYPE_CHECKBOX => 'bool', self::TYPE_TIMESTAMP => 'timestamp');
        return $key === 'status' ? 'status' : ($types[$fieldType] ?? 'text');
    }

    /** The JavaScript helpers, for a page with its own content instead of printEditor(). */
    public static function printAssets()
    {
        if (self::$assetsPrinted) {
            return;
        }
        self::$assetsPrinted = true;
        echo '<script type="text/javascript" src="' . getURL('view/js/avideoEditor.js') . '"></script>';
    }

    private static function printFilters($config)
    {
        if (empty($config['filters'])) {
            return;
        }
        echo '<form id="' . self::esc($config['name']) . 'Filters" class="content-editor-filters">';
        foreach ($config['filters'] as $name => $field) {
            self::printField($config['name'] . 'Filter', $name, $field);
        }
        echo '<button class="btn btn-default" type="reset"><i class="fas fa-times" aria-hidden="true"></i> ' . __('Reset') . '</button></form>';
    }

    private static function printForm($config)
    {
        $name = self::esc($config['name']);
        echo "<form id=\"panel{$name}Form\" class=\"content-editor-form\">";
        echo '<h2 class="content-editor-title" aria-live="polite"><i class="' . self::esc($config['icon']) . '" aria-hidden="true"></i> <span class="content-editor-title-text">'
            . self::esc($config['canCreate'] ? $config['newTitle'] : $config['editTitle']) . '</span></h2>';
        echo "<input type=\"hidden\" name=\"id\" id=\"{$name}id\" value=\"\">";
        $advanced = array();
        $main = array();
        foreach ($config['fields'] as $fieldName => $field) {
            if (empty($field['advanced'])) {
                $main[$fieldName] = $field;
            } else {
                unset($field['required']); // the browser cannot point to an empty field inside the closed section
                $advanced[$fieldName] = $field;
            }
        }
        self::printFields($config['name'], $main);
        echo $config['formHtml'];
        if (!empty($advanced)) {
            echo '<details class="content-editor-section"><summary>' . __('Advanced') . '</summary><div>';
            self::printFields($config['name'], $advanced);
            echo '</div></details>';
        }
        echo '<div class="content-toolbar">';
        echo '<button class="btn btn-default" type="reset"><i class="fas fa-eraser" aria-hidden="true"></i> ' . __('Clear') . '</button>';
        echo '<button class="btn btn-primary" type="submit"' . ($config['canCreate'] ? '' : ' disabled') . '><i class="fas fa-save" aria-hidden="true"></i> ' . __('Save') . '</button>';
        if ($config['saveAs']) {
            echo '<button class="btn btn-default content-editor-copy hidden" type="submit" value="copy"><i class="fas fa-copy" aria-hidden="true"></i> ' . __('Save as') . '</button>';
        }
        echo '</div></form>';
    }

    private static function printFields($editorName, $fields)
    {
        $inRow = false;
        foreach ($fields as $name => $field) {
            $isShort = $field['short'] ?? in_array($field['type'] ?? self::TYPE_TEXT, self::SHORT_TYPES, true);
            if ($isShort !== $inRow) {
                echo $isShort ? '<div class="content-editor-row">' : '</div>';
                $inRow = $isShort;
            }
            self::printField($editorName, $name, $field);
        }
        echo $inRow ? '</div>' : '';
    }

    private static function getFieldId($editorName, $name, $field)
    {
        return $field['id'] ?? $editorName . $name;
    }

    private static function getFieldOptions($field)
    {
        if (($field['type'] ?? '') === self::TYPE_STATUS && !isset($field['options'])) {
            return self::getStatusOptions();
        }
        return $field['options'] ?? array();
    }

    private static function printField($editorName, $name, $field)
    {
        $type = $field['type'] ?? self::TYPE_TEXT;
        if ($type === self::TYPE_HTML) {
            echo $field['html'];
            return;
        }
        $rawId = self::getFieldId($editorName, $name, $field);
        $id = self::esc($rawId);
        $value = $type === self::TYPE_TIMESTAMP ? '' : ($field['value'] ?? ''); // the browser converts the Unix time to its time zone
        $attributes = array('id' => $rawId, 'name' => $field['name'] ?? $name) + ($field['attributes'] ?? array());
        if (!empty($field['required'])) {
            $attributes['required'] = 'required';
        }
        if ($type === self::TYPE_HIDDEN) {
            echo '<input type="hidden"' . self::getAttributes($attributes + array('value' => $value)) . '>';
            return;
        }
        if ($type === self::TYPE_CHECKBOX) {
            echo '<div class="form-group content-editor-check"><input type="checkbox" value="1"' . self::getAttributes($attributes) . (empty($value) ? '' : ' checked') . "> <label for=\"{$id}\">"
                . self::esc($field['label']) . '</label>' . self::getHelp($field) . '</div>';
            return;
        }
        if ($type === self::TYPE_USER_GROUPS) {
            self::printUserGroups($id, $attributes['name'], $field);
            return;
        }
        $searchInputs = array(self::TYPE_USER => 'user', self::TYPE_VIDEO => 'videoAutocomplete', self::TYPE_PLAYLIST => 'Playlist');
        echo '<div class="form-group"><label for="' . ($searchInputs[$type] ?? '') . $id . '">' . self::esc($field['label']) . '</label>';
        $attributes += array('class' => 'form-control');
        $canClear = in_array($type, self::AUTOCOMPLETE_TYPES, true) && empty($field['required']);
        echo $canClear ? '<div class="content-editor-search"><div>' : '';
        switch ($type) {
            case self::TYPE_USER:
                Layout::getUserAutocomplete($value, $rawId);
                break;
            case self::TYPE_VIDEO:
                Layout::getVideoAutocomplete($value, $rawId);
                break;
            case self::TYPE_PLAYLIST:
                Layout::getPlaylistAutocomplete($value, $rawId);
                break;
            case self::TYPE_JSON:
                $attributes += array('spellcheck' => 'false');
                // no break, it is a textarea
            case self::TYPE_TEXTAREA:
                echo '<textarea' . self::getAttributes($attributes + array('rows' => 3)) . '>' . self::esc($value) . '</textarea>';
                break;
            case self::TYPE_SELECT:
            case self::TYPE_STATUS:
                echo '<select' . self::getAttributes($attributes) . '>';
                foreach (self::getFieldOptions($field) as $optionValue => $label) {
                    echo '<option value="' . self::esc($optionValue) . '"' . ((string) $optionValue === (string) $value ? ' selected' : '') . '>' . self::esc($label) . '</option>';
                }
                echo '</select>';
                break;
            default:
                $inputTypes = array(self::TYPE_NUMBER => 'number', self::TYPE_TIMESTAMP => 'datetime-local');
                $attributes += array('type' => $inputTypes[$type] ?? 'text', 'value' => $value);
                if ($type === self::TYPE_NUMBER || $type === self::TYPE_TIMESTAMP) {
                    $attributes += array('step' => 1);
                } elseif ($type === self::TYPE_DATE) {
                    $attributes += array('autocomplete' => 'off');
                }
                echo '<input' . self::getAttributes($attributes) . '>';
                break;
        }
        if ($canClear) {
            echo '</div><button type="button" class="btn btn-default" id="' . $id . 'Clear" title="' . __('Remove') . '" aria-label="' . __('Remove') . '"><i class="fas fa-times" aria-hidden="true"></i></button></div>';
        }
        echo self::getHelp($field) . '</div>';
    }

    private static function printUserGroups($id, $name, $field)
    {
        // Saving replaces all memberships, so the list cannot be paginated with the table.
        $groups = UserGroups::getAllUsersGroupsArray();
        echo "<details class=\"content-editor-section\" id=\"{$id}\"><summary>" . self::esc($field['label']) . ' <span class="badge"></span></summary><div>' . self::getHelp($field) . '<div class="content-choices">';
        foreach ($groups as $groupId => $groupName) {
            $groupId = intval($groupId);
            echo "<div><input class=\"userGroups\" type=\"checkbox\" value=\"{$groupId}\" name=\"{$name}[]\" id=\"{$id}{$groupId}\"> <label for=\"{$id}{$groupId}\">" . self::esc($groupName) . '</label></div>';
        }
        echo '</div></div></details>';
    }

    private static function getHelp($field)
    {
        return empty($field['help']) ? '' : '<p class="help-block">' . self::esc($field['help']) . '</p>';
    }

    private static function getAttributes($attributes)
    {
        $html = '';
        foreach ($attributes as $name => $value) {
            $html .= " {$name}=\"" . self::esc($value) . '"';
        }
        return $html;
    }
}
