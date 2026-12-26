<?php
require_once '../../../videos/configuration.php';
require_once $global['systemRootPath'] . 'objects/user.php';
if (!User::isAdmin()) {
    forbiddenPage("You are not admin");
    exit;
}
$_page = new Page(array('Bookmarks'));
$_page->loadBasicCSSAndJS();
?>
<div class="container-fluid">
    <div class="panel panel-default">
        <div class="panel-heading content-page-header">
            <h1 class="content-heading"><i class="fas fa-bookmark text-primary" aria-hidden="true"></i> <?php echo __('Bookmarks'); ?></h1>
            <div class="content-toolbar">
                <?php echo getTourHelpButton('plugin/Bookmark/page/editor.help.json'); ?>
            </div>
        </div>
        <div class="panel-body content-editor">
            <?php include __DIR__ . '/editorForm.php'; ?>
            <div>
                <?php include __DIR__ . '/editorTable.php'; ?>
            </div>
        </div>
    </div>
</div>
<?php
$_page->print();
?>