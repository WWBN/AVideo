<?php
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../videos/configuration.php';
}
require_once $global['systemRootPath'] . 'objects/user.php';
if (!User::isLogged()) {
    header("Location: {$global['webSiteRootURL']}?error=" . __("You can not manage comments"));
    exit;
}
require_once $global['systemRootPath'] . 'objects/comment.php';
$_page = new Page(array('Comments'));
?>
<div class="container-fluid">
    <div class="panel panel-default">
        <?php echo Page::getPanelHeader(__('Comments'), 'fas fa-comments',
            '<a class="btn btn-default" href="' . $global['webSiteRootURL'] . 'myComments"><i class="fas fa-comment-dots" aria-hidden="true"></i> ' . __('My Comments') . '</a>'); ?>
        <div class="panel-body">
            <?php
            include $global['systemRootPath'] . 'view/videoComments.php';
            ?>
        </div>
    </div>
</div>
<?php
$_page->print();
?>