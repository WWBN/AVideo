<?php
require_once dirname(__DIR__) . '/objects/dangerousConfigurations.php';

function getAdminPageWarningHTML($filename)
{
    global $global;
    $relativePath = substr(str_replace('\\', '/', $filename), strlen(str_replace('\\', '/', $global['systemRootPath'])));
    $pageMissing = !file_exists($filename);
    $messages = [];
    $link = '';
    $class = 'alert-danger';
    if (strpos($relativePath, 'plugin/') === 0) {
        $parts = explode('/', $relativePath);
        $pluginName = $parts[1];
        $label = htmlspecialchars($pluginName, ENT_QUOTES, 'UTF-8');
        if (!AVideoPlugin::exists($pluginName)) {
            $messages[] = sprintf(__('The %s plugin is not installed. Install it to use this feature.'), $label);
            $link = '<a class="btn btn-danger" href="https://streamphp.com/marketplace/">' . __('Plugin Store') . '</a>';
        } else {
            if (!AVideoPlugin::isEnabledByName($pluginName)) {
                $messages[] = sprintf(__('The %s plugin is installed but disabled. Enable it in Plugins to use this feature.'), $label);
                $class = 'alert-warning';
            }
            if ($pageMissing) {
                $messages[] = sprintf(__('The %s plugin is installed, but its administration page is unavailable. Update the plugin and try again.'), $label);
                $class = 'alert-danger';
            }
            if (!empty($messages)) {
                $link = '<a class="btn btn-default" href="' . htmlspecialchars($global['webSiteRootURL'] . 'admin/?browse_page=plugins', ENT_QUOTES, 'UTF-8') . '">' . __('Plugins') . '</a>';
            }
        }
    } elseif ($pageMissing) {
        $messages[] = __('This administration page is unavailable. Update AVideo and try again.');
    }
    if (empty($messages)) {
        return '';
    }
    return '<div class="alert ' . $class . '">' . implode(' ', $messages) . ' ' . $link . '</div>';
}

function createTable($pluginName, $filter = [])
{
    $plugin = AVideoPlugin::getObjectData($pluginName);
    list($helper, $info) = getAdminPluginFieldTexts($pluginName);
    $form = is_object($plugin) ? jsonToFormElements($plugin, $filter, $helper, $info) : [];
    // Advanced/experimental/deprecated settings go below a "More options" button, unless the page picked
    // the settings to show ($filter).
    $moreRows = [];
    if (empty($filter)) {
        foreach (array_keys($form) as $key) {
            if (!empty(getAdminPluginFieldCategories($key, $info))) {
                $moreRows[$key] = $form[$key];
                unset($form[$key]);
            }
        }
    }
    $disabledRows = [];
    if (isAdvancedConfigurationsDisabled()) {
        // Not editable on this site (see getDangerousPluginSettings()); listed without an input.
        foreach (getDangerousConfigKeys($pluginName) as $key) {
            if (isset($form[$key]) || isset($moreRows[$key])) {
                unset($form[$key], $moreRows[$key]);
                $disabledRows[] = "<tr class='admin-setting'><td class='admin-setting-info'><span class='admin-setting-name'>" . htmlspecialchars(getAdminPluginFieldLabel($key), ENT_QUOTES, 'UTF-8') . "</span> <code class='admin-setting-key'>" . htmlspecialchars($key, ENT_QUOTES, 'UTF-8') . "</code></td><td class='admin-setting-control'><small class='text-muted'>" . __('Disabled on this site') . "</small></td></tr>";
            }
        }
    }
    // admin-settings-has-more: the advanced/experimental/deprecated rows are hidden until "More options" (CSS).
    echo '<form class="adminOptionsForm' . (empty($moreRows) ? '' : ' admin-settings-has-more') . '">';
    echo '<input type="hidden" value="' . htmlspecialchars($pluginName, ENT_QUOTES, 'UTF-8') . '" name="pluginName"/>';
    echo '<input type="hidden" value="' . htmlspecialchars(implode('|', array_merge(array_keys($form), array_keys($moreRows))), ENT_QUOTES, 'UTF-8') . '" name="pluginsList"/>';
    echo AVideoPlugin::getDependencyWarningHTML($pluginName);
    echo '<table class="table table-hover admin-settings-table">';
    if (!AVideoPlugin::exists($pluginName)) {
        echo "<tr><td colspan='2'> " . sprintf(__('The %s plugin is not installed. Install it to use this feature.'), htmlspecialchars($pluginName, ENT_QUOTES, 'UTF-8')) . " </td></tr>";
    } else {
        echo implode('', $form);
        if (!empty($moreRows)) {
            // The hidden rows stay in the form, so saving keeps sending their current values.
            echo "<tr class='admin-settings-more-toggle'><td colspan='2'><button type='button' class='btn btn-default btn-sm admin-settings-more-btn' aria-expanded='false'>"
                . "<i class='fas fa-sliders-h' aria-hidden='true'></i> " . __('More options') . " <span class='badge'>" . count($moreRows) . "</span></button></td></tr>";
            echo implode('', $moreRows);
        }
        echo implode('', $disabledRows);
        if (!empty($form) || !empty($moreRows)) {
            echo "<tr class='admin-settings-save'><td colspan='2'><button type='submit' class='btn btn-primary'><i class='fa fa-save'></i> " . __('Save') . "</button></td></tr>";
        }
    }
    echo '</table><div class="admin-save-status" role="status" aria-live="polite"></div></form>';
}

/**
 * The names/descriptions (getDataObjectHelper()) and the advanced/experimental/deprecated flags
 * (getDataObjectInfo()) of a plugin's settings. getDataObjectInfo() runs getEmptyDataObject(), which is where
 * plugins register their helper texts, so it is read first.
 */
function getAdminPluginFieldTexts($pluginName)
{
    $p = AVideoPlugin::loadPlugin($pluginName);
    if (!is_object($p)) {
        return [[], []];
    }
    $info = $p->getDataObjectInfo();
    $helper = $p->getDataObjectHelper();
    return [is_array($helper) ? $helper : [], is_array($info) ? $info : []];
}

// 'advanced', 'experimental' and/or 'deprecated', from getDataObjectInfo().
function getAdminPluginFieldCategories($key, $info)
{
    $categories = [];
    if (empty($info[$key]) || !is_array($info[$key])) {
        return $categories;
    }
    foreach (['advanced', 'experimental', 'deprecated'] as $category) {
        if (!empty($info[$key]['is_' . $category])) {
            $categories[] = $category;
        }
    }
    return $categories;
}

/**
 * A readable label for a setting the plugin did not name in getDataObjectHelper():
 * "hidePrivateVideos" -> "Hide private videos", "backgroundRGB" -> "Background RGB".
 * Same rules as pluginParamHumanizeKey() in view/js/form2JSON.js (the Plugins page).
 */
function getAdminPluginFieldLabel($key)
{
    $acronyms = ['api', 'cdn', 'css', 'dvr', 'ftp', 'hls', 'html', 'http', 'https', 'id', 'ip', 'js', 'json', 'ppv', 'rgb', 'rtmp', 'seo', 'smtp', 'sql', 'ssl', 'svg', 'tv', 'ui', 'uri', 'url', 'vast', 'vod', 'vr', 'xml'];
    $key = (string) $key;
    // In a key written all in capitals (API_KEY) the capitals say nothing about acronyms.
    $allCapitals = !preg_match('/[a-z]/', $key);
    $text = preg_replace('/([a-z0-9])([A-Z])/', '$1 $2', $key);
    $text = preg_replace('/([A-Z]+)([A-Z][a-z])/', '$1 $2', $text);
    $text = preg_replace('/([a-zA-Z])([0-9])/', '$1 $2', $text);
    $text = preg_replace('/[_\-.]+/', ' ', $text);
    $words = preg_split('/\s+/', trim($text), -1, PREG_SPLIT_NO_EMPTY);
    if (empty($words)) {
        return $key;
    }
    foreach ($words as $index => $word) {
        $lower = strtolower($word);
        if (in_array($lower, $acronyms, true)) {
            $words[$index] = strtoupper($lower);
        } elseif (!$allCapitals && strlen($word) > 1 && $word === strtoupper($word) && preg_match('/[A-Z]/', $word)) {
            $words[$index] = $word;
        } else {
            $words[$index] = $lower;
        }
    }
    $words[0] = ucfirst($words[0]);
    return implode(' ', $words);
}

/**
 * Name, key, badges and description of one setting, for jsonToFormElements(). Helper names and descriptions
 * are written by the plugin (getDataObjectHelper()) and may contain markup, as on the Plugins page; a page's
 * $filter text replaces the description.
 */
function getAdminPluginFieldInfoHTML($key, $inputId, $helper = [], $info = [], $filterText = '')
{
    $keyHTML = htmlspecialchars($key, ENT_QUOTES, 'UTF-8');
    $hasName = !empty($helper[$key]['name']) && is_string($helper[$key]['name']);
    $name = $hasName ? $helper[$key]['name'] : htmlspecialchars(getAdminPluginFieldLabel($key), ENT_QUOTES, 'UTF-8');
    $html = "<label for='{$inputId}' class='admin-setting-name'>{$name}</label>";
    if (html_entity_decode(strip_tags($name), ENT_QUOTES, 'UTF-8') !== $key) {
        $html .= " <code class='admin-setting-key'>{$keyHTML}</code>";
    }
    $badges = [
        'advanced' => ['label-info', 'fas fa-sliders-h', 'Advanced'],
        'experimental' => ['label-warning', 'fas fa-flask', 'Experimental'],
        'deprecated' => ['label-danger', 'fas fa-ban', 'Deprecated'],
    ];
    foreach (getAdminPluginFieldCategories($key, $info) as $category) {
        list($class, $icon, $text) = $badges[$category];
        $html .= " <span class='label {$class}'><i class='{$icon}' aria-hidden='true'></i> " . __($text) . "</span>";
    }
    $description = '';
    if (!empty($filterText)) {
        $description = $filterText;
    } elseif (!empty($helper[$key]['description']) && is_string($helper[$key]['description'])) {
        $description = $helper[$key]['description'];
    }
    if ($description !== '' && strip_tags($description) !== strip_tags($name)) {
        if (filter_var($description, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $description)) {
            $description = "<a href='" . htmlspecialchars($description, ENT_QUOTES, 'UTF-8') . "' target='_blank' rel='noopener noreferrer'><i class='fas fa-question-circle' aria-hidden='true'></i> " . __('Help') . "</a>";
        }
        $html .= "<small class=\"form-text text-muted\">{$description}</small>";
    }
    return $html;
}

if (!class_exists('AdminPluginSettingsValidationException')) {
    // Rejected admin setting; the message is built only from setting names and fixed reasons.
    class AdminPluginSettingsValidationException extends InvalidArgumentException
    {
    }
}

// A setting is editable from an admin form only in the shapes jsonToFormElements() renders.
function isAdminPluginFieldEditable($value)
{
    if (is_scalar($value) || $value === null) {
        return true;
    }
    if (is_object($value) && isset($value->type) && property_exists($value, 'value')) {
        return $value->type === 'textarea' || is_array($value->type) || is_object($value->type) || (is_string($value->type) && is_scalar($value->value));
    }
    return false;
}

// The editable fields of a plugin come from its own data object; a posted pluginsList can only
// narrow this list, never add to it.
function getAdminPluginEditableFields($plugin)
{
    $fields = [];
    foreach (get_object_vars($plugin) as $key => $value) {
        if (isAdminPluginFieldEditable($value)) {
            $fields[] = $key;
        }
    }
    return $fields;
}

// Settings that need more than a type check before they can be stored.
function getAdminPluginFieldValidators()
{
    return [
        'MobileYPT' => [
            'androidAppUrl' => function ($value, &$error) {
                require_once dirname(__DIR__) . '/plugin/MobileYPT/AppDownload.php';
                return MobileYPTAppDownload::validUrl($value, 'android', $error);
            },
            'iosAppUrl' => function ($value, &$error) {
                require_once dirname(__DIR__) . '/plugin/MobileYPT/AppDownload.php';
                return MobileYPTAppDownload::validUrl($value, 'ios', $error);
            },
            'androidAppName' => 'validateAdminMobileAppName',
            'iosAppName' => 'validateAdminMobileAppName',
        ],
        'CustomizeAdvanced' => [
            'ffmpegParameters' => 'validateAdminFFmpegParametersSetting',
            'ageVerificationDiditAPIKey' => 'validateAdminDiditCredential',
            'ageVerificationDiditLiveAPIKey' => 'validateAdminDiditCredential',
            'ageVerificationDiditWebhookSecret' => 'validateAdminDiditCredential',
            'ageVerificationDiditLiveWebhookSecret' => 'validateAdminDiditCredential',
        ],
    ];
}

function validateAdminMobileAppName($value, &$error = '')
{
    require_once dirname(__DIR__) . '/plugin/MobileYPT/AppDownload.php';
    return MobileYPTAppDownload::validName($value, $error);
}

function validateAdminDiditCredential($value, &$error = '')
{
    require_once dirname(__DIR__) . '/plugin/CustomizeAdvanced/AgeVerificationDidit.php';
    // The plugin editor posts an object. The settings form posts its value.
    if (is_object($value) && ($value->type ?? '') === 'encrypted') {
        $value = $value->value ?? null;
    }
    if (is_string($value)) {
        if (!AgeVerificationDidit::looksEncrypted($value)) {
            return true;
        }
        // Unchanged masked fields must decrypt here to a credential, not another site's ciphertext.
        $plain = Plugin::isEncrypted($value);
        if (is_string($plain) && !AgeVerificationDidit::looksEncrypted($plain)) {
            return true;
        }
    }
    $error = 'Enter the original Didit credential. Encrypted settings cannot be copied between sites.';
    return false;
}

function validateAdminFFmpegParametersSetting($value, &$error = '')
{
    if (!function_exists('parseFFmpegConversionParameters')) {
        require_once dirname(__DIR__) . '/objects/functionsFFMPEG.php';
    }
    if (parseFFmpegConversionParameters($value, $reason) === false) {
        $error = "{$reason}. Use only allowed FFmpeg output options, for example: " . getFFmpegConversionDefaultParameters();
        return false;
    }
    return true;
}

/**
 * Checks a submitted value against the setting it replaces: selects must use one of their
 * options, numbers must be numeric, text has a size limit and no NUL bytes, and some settings
 * have their own validator (getAdminPluginFieldValidators()).
 */
function validateAdminPluginValue($pluginName, $key, $current, $value, &$error = '')
{
    $error = '';
    if (!is_scalar($value)) {
        $error = 'invalid value';
        return false;
    }
    $value = (string) $value;
    if (strlen($value) > 65535) {
        $error = 'is too long';
        return false;
    }
    if (strpos($value, "\0") !== false) {
        $error = 'contains a NUL byte';
        return false;
    }
    if (is_object($current)) {
        if (is_array($current->type) || is_object($current->type)) {
            $options = array_map('strval', array_keys((array) $current->type));
            if (!in_array($value, $options, true)) {
                $error = 'must be one of the listed options';
                return false;
            }
        } elseif ($current->type === 'number' && $value !== '' && !is_numeric($value)) {
            $error = 'must be a number';
            return false;
        }
    } elseif ((is_int($current) || is_float($current)) && $value !== '' && !is_numeric($value)) {
        $error = 'must be a number';
        return false;
    }
    // Plugin names are matched without case, like the database lookup that loaded the plugin.
    foreach (getAdminPluginFieldValidators() as $validatorPlugin => $validators) {
        if (strcasecmp($validatorPlugin, (string) $pluginName) === 0 && !empty($validators[$key])
            && !call_user_func_array($validators[$key], [$value, &$error])) {
            return false;
        }
    }
    return true;
}

// Merge only the fields represented by this form; unchecked checkboxes are absent from POST.
// Throws AdminPluginSettingsValidationException, without changing anything, if a value is rejected.
function applyAdminPluginValues($plugin, array $values, array $fields, $pluginName = '')
{
    $result = clone $plugin;
    $errors = [];
    foreach ($fields as $key) {
        if (!is_string($key) || !property_exists($result, $key) || !isAdminPluginFieldEditable($result->$key)) {
            continue;
        }
        $current = $result->$key;
        if (is_bool($current)) {
            $result->$key = isset($values[$key]) && in_array($values[$key], [true, 1, '1', 'true', 'on'], true);
        } elseif (array_key_exists($key, $values)) {
            if (!validateAdminPluginValue($pluginName, $key, $current, $values[$key], $error)) {
                $errors[] = "{$key}: {$error}";
                continue;
            }
            if (is_object($current)) {
                $result->$key = clone $current;
                $result->$key->value = $values[$key];
            } else {
                $result->$key = $values[$key];
            }
        }
    }
    if (!empty($errors)) {
        throw new AdminPluginSettingsValidationException('Settings not saved. ' . implode('; ', $errors));
    }
    return $result;
}

/**
 * One table row per editable setting of $json (a plugin data object), keyed by setting. $filter limits the
 * rows to its keys and gives each its description; $helper (getDataObjectHelper()) and $info
 * (getDataObjectInfo()) give the setting names, descriptions and advanced/experimental/deprecated badges.
 */
function jsonToFormElements($json, $filter = [], $helper = [], $info = [])
{
    $elements = [];
    foreach ($json as $keyJson => $valueJson) {
        if (!empty($filter) && empty($filter[$keyJson])) {
            continue;
        }
        $inputId = 'admin-setting-' . uniqid();
        $fieldName = htmlspecialchars($keyJson, ENT_QUOTES, 'UTF-8');
        $label = getAdminPluginFieldInfoHTML($keyJson, $inputId, $helper, $info, empty($filter[$keyJson]) ? '' : $filter[$keyJson]);
        $rowClass = 'admin-setting';
        foreach (getAdminPluginFieldCategories($keyJson, $info) as $category) {
            $rowClass .= " admin-setting-{$category}";
        }
        $input = '';
        if (is_object($valueJson)) {
            if (!isset($valueJson->type) || !property_exists($valueJson, 'value')) {
                continue;
            }
            if ($valueJson->type === 'textarea') {
                $input = "<textarea class='form-control jsonElement' id='{$inputId}' name='{$fieldName}' pluginType='object'>" . htmlspecialchars((string)$valueJson->value, ENT_QUOTES, 'UTF-8') . "</textarea>";
            } elseif (is_array($valueJson->type) || is_object($valueJson->type)) {
                $input = "<select class='form-control jsonElement' id='{$inputId}' name='{$fieldName}'  pluginType='object'>";
                foreach ($valueJson->type as $key => $value) {
                    $select = '';
                    if ($valueJson->value == $key) {
                        $select = "selected";
                    }
                    $input .= "<option value='" . htmlspecialchars($key, ENT_QUOTES, 'UTF-8') . "' {$select}>" . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . "</option>";
                }
                $input .= "</select>";
            } else {
                if (!is_string($valueJson->type) || !is_scalar($valueJson->value)) {
                    continue;
                }
                $input = "<input class='form-control jsonElement' id='{$inputId}' name='{$fieldName}' "
                . "pluginType='object' type='" . htmlspecialchars($valueJson->type, ENT_QUOTES, 'UTF-8') . "' value='" . htmlspecialchars((string)$valueJson->value, ENT_QUOTES, 'UTF-8') . "'/>";
            }
            $elements[$keyJson] = "<tr class='{$rowClass}'><td class='admin-setting-info'>{$label}</td><td class='admin-setting-control'>{$input}</td></tr>";
        } elseif (is_bool($valueJson)) {
            $input = '<div class="material-switch">
                                <input data-toggle="toggle" type="checkbox" id="' . $inputId . '" name="' . $fieldName . '" value="1" ' . ($valueJson ? "checked" : "") . ' >
                                <label for="' . $inputId . '" class="label-primary"></label>
                            </div>';
            $elements[$keyJson] = "<tr class='{$rowClass} admin-setting-boolean'><td class='admin-setting-info'>{$label}</td><td class='admin-setting-control'>{$input}</td></tr>";
        } elseif (is_scalar($valueJson) || $valueJson === null) {
            $input = "<input class='form-control jsonElement' id='{$inputId}' name='{$fieldName}' type='text' value='" . htmlspecialchars((string)$valueJson, ENT_QUOTES, 'UTF-8') . "'/>";
            $elements[$keyJson] = "<tr class='{$rowClass}'><td class='admin-setting-info'>{$label}</td><td class='admin-setting-control'>{$input}</td></tr>";
        }
    }
    return $elements;
}

function getPluginSwitch($pluginName)
{
    if (!AVideoPlugin::exists($pluginName)) {
        $input = '<a href="https://streamphp.com/marketplace/" class="btn btn-danger btn-sm btn-xs">'.__('Buy this plugin now').'</a>';
    } else {
        $plugin = AVideoPlugin::loadPluginIfEnabled($pluginName);
        $pluginForced = AVideoPlugin::loadPlugin($pluginName);
        $id = uniqid();
        $uuid = $pluginForced->getUUID();
        $input = '<div class="material-switch">
                                <input class="pluginSwitch" aria-label="' . htmlspecialchars($pluginName, ENT_QUOTES, 'UTF-8') . '" data-toggle="toggle" type="checkbox" id="' . $id . '" uuid="' . $uuid . '" name="' . $pluginName . '" value="1" ' . (!empty($plugin) ? "checked" : "") . ' >
                                <label for="' . $id . '" class="label-primary"></label>
                            </div>';
    }
    return $input;
}
