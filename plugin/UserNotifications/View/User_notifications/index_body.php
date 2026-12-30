<?php
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../../videos/configuration.php';
}
if (!User::isAdmin()) {
    forbiddenPage('Admin only');
}
require_once $global['systemRootPath'] . 'objects/AVideoEditor.php';
AVideoEditor::printEditor(array(
    'name' => 'User_notifications',
    'url' => 'plugin/UserNotifications/View/User_notifications/',
    'icon' => 'fas fa-bell',
    'fields' => array(
        'title' => array('label' => __('Title')),
        'msg' => array('label' => __('Message'), 'type' => AVideoEditor::TYPE_TEXTAREA, 'required' => true),
        'users_id' => array('label' => __('User'), 'type' => AVideoEditor::TYPE_USER, 'name' => 'User_notificationsusers_id'),
        'type' => array('label' => __('Type'), 'type' => AVideoEditor::TYPE_SELECT, 'short' => true, 'options' => array_combine(UserNotifications::types, UserNotifications::types)),
        'priority' => array('label' => __('Priority'), 'type' => AVideoEditor::TYPE_SELECT, 'short' => true, 'options' => array_combine(range(1, 10), range(1, 10))),
        'status' => array('label' => __('Status'), 'type' => AVideoEditor::TYPE_STATUS),
        'icon' => array('label' => __('Icon'), 'type' => AVideoEditor::TYPE_HTML, 'id' => 'User_notificationsicon', 'html' => '<div class="form-group"><label for="User_notificationsicon">' . __('Icon') . '</label>' . Layout::getIconsSelect('User_notificationsicon', '', 'User_notificationsicon') . '</div>'),
        'image' => array('label' => __('Image'), 'advanced' => true),
        'href' => array('label' => __('Href'), 'advanced' => true),
        'onclick' => array('label' => __('Onclick'), 'advanced' => true, 'attributes' => array('spellcheck' => 'false')),
        'element_class' => array('label' => __('Element Class'), 'advanced' => true),
        'element_id' => array('name' => 'notification_element', 'label' => __('Element ID'), 'advanced' => true),
    ),
    'columns' => array(
        'id' => __('#'),
        'title' => array('title' => __('Title'), 'type' => 'main', 'sub' => array('msg')),
        'users_id' => array('title' => __('User'), 'text' => 'users_id_name'),
        'type' => __('Type'),
        'status' => __('Status'),
        'time_readed' => __('Read at'),
    ),
));
?>
<script type="text/javascript">
    avideoEditor.extend('User_notifications', {
        columns: {
            title: function (value, row) {
                return '<span class="content-editor-main">' + (row.icon ? '<i class="' + avideoEditor.esc(row.icon) + '" aria-hidden="true"></i> ' : '') + avideoEditor.esc(value) + '</span>';
            }
        }
    });
</script>
