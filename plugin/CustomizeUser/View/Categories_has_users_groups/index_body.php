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
    'name' => 'Categories_has_users_groups',
    'url' => 'plugin/CustomizeUser/View/Categories_has_users_groups/',
    'icon' => 'fas fa-users',
    'fields' => array(
        'categories_id' => array('label' => __('Category'), 'type' => AVideoEditor::TYPE_HTML, 'id' => 'Categories_has_users_groupscategories_id', 'html' => '<div class="form-group"><label for="Categories_has_users_groupscategories_id">' . __('Category') . '</label>' . Layout::getCategorySelect('categories_id', '', 'Categories_has_users_groupscategories_id') . '</div>'),
        'users_groups_id' => array('label' => __('User Group'), 'type' => AVideoEditor::TYPE_HTML, 'id' => 'Categories_has_users_groupsusers_groups_id', 'html' => '<div class="form-group"><label for="Categories_has_users_groupsusers_groups_id">' . __('User Group') . '</label>' . Layout::getUserGroupsSelect('users_groups_id', '', 'Categories_has_users_groupsusers_groups_id') . '</div>'),
        'status' => array('label' => __('Status'), 'type' => AVideoEditor::TYPE_STATUS),
    ),
    'columns' => array(
        'id' => __('#'),
        'name' => array('title' => __('Category'), 'type' => 'main'),
        'group_name' => __('User Group'),
        'status' => __('Status'),
    ),
));
