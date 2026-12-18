<?php
$isFirstPage = 1;
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once __DIR__ . '/../../../videos/configuration.php';
}
require_once $global['systemRootPath'] . 'objects/video.php';
require_once $global['systemRootPath'] . 'objects/category.php';

if (AVideoPlugin::isEnabledByName('PlayLists')) {
    PlayLists::loadScripts();
}
$obj = AVideoPlugin::getObjectData("YouPHPFlix2");
$_page = new Page(array(''));
// The standalone layout preview does not receive the disabled plugin's head hook.
if (!AVideoPlugin::isEnabledByName('YouPHPFlix2')) {
    $_page->setExtraStyles(['plugin/YouPHPFlix2/view/css/style.css']);
}
$_page->setIncludeInHead(array('plugin/YouPHPFlix2/view/modeFlixHead.php'));
?>
<div class="container-fluid nopadding flickity-area" id="mainContainer" style="display:none;">
    <h1 class="sr-only"><?php echo htmlspecialchars(getSearchVar() !== '' ? __('Search') . ' · ' . getSearchVar() : __('Explore'), ENT_QUOTES, 'UTF-8'); ?></h1>
    <?php
    include $global['systemRootPath'] . 'plugin/YouPHPFlix2/view/modeFlixBody.php';
    ?>
</div>

<?php
include $global['systemRootPath'] . 'plugin/YouPHPFlix2/view/modeFlixFooter.php';
?>
<?php
$_page->print();
?>
