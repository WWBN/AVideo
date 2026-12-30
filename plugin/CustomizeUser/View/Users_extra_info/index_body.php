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
    'name' => 'Users_extra_info',
    'url' => 'plugin/CustomizeUser/View/Users_extra_info/',
    'icon' => 'fas fa-address-book',
    'order' => array(array(5, 'asc')),
    'fields' => array(
        'field_name' => array('label' => __('Field Name'), 'required' => true, 'decode' => true),
        'field_type' => array('label' => __('Field Type'), 'type' => AVideoEditor::TYPE_SELECT, 'required' => true, 'short' => true, 'options' => array_map('__', Users_extra_info::getTypesOptionArray())),
        'order' => array('label' => __('Order'), 'type' => AVideoEditor::TYPE_SELECT, 'short' => true, 'options' => range(0, 19)),
        'field_options' => array('label' => __('Field Options'), 'type' => AVideoEditor::TYPE_TEXTAREA, 'help' => __('One per line'), 'attributes' => array('rows' => '6')),
        'field_default_value' => array('label' => __('Field Default Value'), 'decode' => true),
        'status' => array('label' => __('Status'), 'type' => AVideoEditor::TYPE_STATUS, 'value' => 'a', 'options' => array_map('__', Users_extra_info::$status_options)),
        'parameters' => array('type' => AVideoEditor::TYPE_HIDDEN),
    ),
    'columns' => array(
        'id' => __('#'),
        'field_name' => array('title' => __('Field Name'), 'type' => 'main', 'sub' => array('field_options')),
        'field_type' => __('Field Type'),
        'field_default_value' => __('Field Default Value'),
        'status' => __('Status'),
        'order' => __('Order'),
    ),
));
?>
<script type="text/javascript">
    $(function () {
        $('#Users_extra_infofield_type').on('change', function () {
            $('#Users_extra_infofield_options').parent().toggle($(this).val() === 'select');
        }).trigger('change');
    });
    avideoEditor.extend('Users_extra_info', {
        onEdit: function () { $('#Users_extra_infofield_type').trigger('change'); },
        onReset: function () { $('#Users_extra_infofield_type').trigger('change'); }
    });
</script>
