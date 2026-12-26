<?php
require_once '../../../videos/configuration.php';
require_once $global['systemRootPath'] . 'objects/user.php';
if (!User::isAdmin()) {
    header("Location: {$global['webSiteRootURL']}?error=" . __("You can not manager plugin add logo"));
    exit;
}
require_once $global['systemRootPath'] . 'objects/category.php';
$categories = Category::getAllCategories();
array_multisort(array_column($categories, 'hierarchyAndName'), SORT_ASC, $categories);
$groups = UserGroups::getAllUsersGroups();
$o = AVideoPlugin::getObjectData("PredefinedCategory");
$_page = new Page(array("Predefined Category"));
?>

<div class="container-fluid">
    <div class="panel panel-default" id="uploadDefaults">
        <?php echo Page::getPanelHeader(__('Default Category'), 'fas fa-layer-group', getTourHelpButton('view/predefinedCategory.help.json')); ?>
        <div class="panel-body">
            <p class="text-muted"><?php echo __('Changes are saved automatically and apply to new videos.'); ?></p>
            <div class="row">
                <div class="col-md-4">
                    <fieldset class="form-group" id="siteCategory">
                        <legend><?php echo __('Site Default Category'); ?></legend>
                        <div class="content-choices">
                            <?php foreach ($categories as $value) { ?>
                                <div>
                                    <input type="radio" name="radio" class="categoryRadio" id="radio<?php echo $value['id']; ?>" value="<?php echo $value['id']; ?>" <?php if ($o->defaultCategory == $value['id']) { ?>checked<?php } ?>>
                                    <label for="radio<?php echo $value['id']; ?>"><i class="<?php echo $value['iconClass']; ?>" aria-hidden="true"></i> <?php echo xss_esc_once($value['name']); ?></label>
                                </div>
                            <?php } ?>
                        </div>
                    </fieldset>
                </div>
                <div class="col-md-4">
                    <fieldset class="form-group" id="userCategory">
                        <legend><?php echo __('Default Category per User'); ?></legend>
                        <label for="usercategoryOwner"><?php echo __('Search User'); ?></label>
                        <div class="row">
                            <?php Layout::getUserAutocomplete(0, 'categoryOwner', ['status' => 'a', 'rowCount' => 10], 'selectCategoryOwner()'); ?>
                        </div>
                        <p class="help-block"><?php echo __('Select a user to choose a category.'); ?></p>
                        <div class="content-choices">
                            <div>
                                <input type="radio" name="radioUserCat" class="categoryGroupRadio" id="radioUserCat" value="0" disabled>
                                <label for="radioUserCat"><?php echo __('Use Site Default Category'); ?></label>
                            </div>
                            <?php foreach ($categories as $value) { ?>
                                <div>
                                    <input type="radio" name="radioUserCat" class="categoryGroupRadio" id="radioUserCat<?php echo $value['id']; ?>" value="<?php echo $value['id']; ?>" disabled>
                                    <label for="radioUserCat<?php echo $value['id']; ?>"><i class="<?php echo $value['iconClass']; ?>" aria-hidden="true"></i> <?php echo xss_esc_once($value['name']); ?></label>
                                </div>
                            <?php } ?>
                        </div>
                    </fieldset>
                </div>
                <div class="col-md-4">
                    <fieldset class="form-group" id="defaultGroups">
                        <legend><?php echo __('Site Default User Group'); ?></legend>
                        <p class="help-block"><?php echo __('Leave all groups unchecked for public videos.'); ?></p>
                        <div class="content-choices">
                            <?php foreach ($groups as $value) { ?>
                                <div>
                                    <input type="checkbox" class="groupRadio" id="groupRadio<?php echo $value['id']; ?>" value="<?php echo $value['id']; ?>" <?php if (!empty($o->{"AddVideoOnGroup_[{$value['id']}]_"})) { ?>checked<?php } ?>>
                                    <label for="groupRadio<?php echo $value['id']; ?>"><?php echo xss_esc_once($value['group_name']); ?></label>
                                </div>
                            <?php } ?>
                        </div>
                        <div class="content-toolbar content-form-actions">
                            <a class="btn btn-default" href="<?php echo $global['webSiteRootURL']; ?>usersGroups"><i class="fas fa-users" aria-hidden="true"></i> <?php echo __('User Groups'); ?></a>
                        </div>
                    </fieldset>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
    var userCategory = <?php echo _json_encode($o->userCategory ?? new stdClass()); ?>;

    function selectCategoryOwner() {
        var owner = Number($('#categoryOwner').val());
        var category = userCategory[owner] || 0;
        $('#userCategory .categoryGroupRadio').prop('disabled', !(owner > 0)).each(function () {
            this.checked = owner > 0 && this.value === String(category);
        });
    }

    $(function () {
        var placeholder = $('#user-imgcategoryOwner').attr('src');
        var savedCategory = $('#siteCategory :checked').val();
        var saving = false;
        $('#usercategoryOwner').autocomplete('option', 'focus', function () { return false; })
            .on('input', function () {
                $('#categoryOwner').val(0);
                $('#user-imgcategoryOwner').attr('src', placeholder);
                selectCategoryOwner();
            }).on('focus', function () {
                if (!this.value) {
                    $(this).autocomplete('search', '');
                }
            });

        $('#uploadDefaults .content-choices input').on('change', function () {
            var control = this;
            var data = {};
            if ($(control).hasClass('groupRadio')) {
                data = {groupRadio: control.checked, groupRadioValue: control.value};
            } else {
                data.category_id = control.value;
                if ($(control).hasClass('categoryGroupRadio')) {
                    var owner = Number($('#categoryOwner').val());
                    if (!Number.isSafeInteger(owner) || owner <= 0) {
                        selectCategoryOwner();
                        return;
                    }
                    data.user_id = owner;
                }
            }

            function restoreSelection() {
                if (data.groupRadioValue) {
                    control.checked = !data.groupRadio;
                } else if (data.user_id) {
                    selectCategoryOwner();
                } else {
                    $('#siteCategory .categoryRadio').each(function () {
                        this.checked = this.value === savedCategory;
                    });
                }
            }
            if (saving) {
                restoreSelection();
                return;
            }
            saving = true;
            modal.showPleaseWait();
            $.ajax({
                url: webSiteRootURL + 'plugin/PredefinedCategory/page/editorSave.php',
                type: 'post',
                data: data,
                dataType: 'json',
                success: function (response) {
                    if (!response || response.error || !response.userCategory) {
                        restoreSelection();
                        avideoToastError(__('Request failed'));
                        return;
                    }
                    savedCategory = String(response.defaultCategory);
                    userCategory = response.userCategory;
                    selectCategoryOwner();
                    avideoToastSuccess(__('Saved'));
                },
                error: function () {
                    restoreSelection();
                    avideoToastError(__('Request failed. Please check your connection.'));
                },
                complete: function () {
                    saving = false;
                    modal.hidePleaseWait();
                }
            });
        });
    });
</script>
<?php
$_page->print();
?>
