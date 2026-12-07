<?php
require_once dirname(__FILE__) . '/../../videos/configuration.php';
require_once $global['systemRootPath'] . 'plugin/TopMenu/Objects/MenuItem.php';
require_once $global['systemRootPath'] . 'plugin/TopMenu/Objects/Menu.php';
global $config;

$menuItem = new MenuItem($_GET['id'] ?? 0);
// Only active items of active menus are public, as in the rendered menus (GHSA-m6fv-2j96-39j2); admins can preview any item
if (!User::isAdmin()) {
    $menu = new Menu($menuItem->getTopMenu_id());
    if (!AVideoPlugin::loadPluginIfEnabled('TopMenu') || empty($menuItem->getId()) || $menuItem->getStatus() !== 'active' || $menu->getStatus() !== 'active') {
        forbiddenPage('Page not found');
    }
}
$url = $menuItem->getUrl();
?>
<!DOCTYPE html>
<html lang="<?php echo getLanguage(); ?>">

<head>
    <title><?php echo htmlspecialchars($menuItem->getTitle(), ENT_QUOTES, 'UTF-8') . $config->getPageTitleSeparator() . $config->getWebSiteTitle(); ?></title>
    <?php
    include $global['systemRootPath'] . 'view/include/head.php';
    ?>
    <style>
        #mainFooter {
            display: none;
        }
    </style>
</head>
<?php
if (!empty($url) && strpos($url, 'iframe:') !== false) {
    $url = str_replace("iframe:", "", $url);
?>

    <body class="<?php echo $global['bodyClass']; ?>" style="margin:0px;overflow:hidden">
        <?php
        include $global['systemRootPath'] . 'view/include/navbar.php';
        ?>
        <iframe src="<?php echo htmlspecialchars($url, ENT_QUOTES, 'UTF-8'); ?>" frameborder="0" style="height:100%;width:100%" height="100%" width="100%"></iframe>

        <?php
        include $global['systemRootPath'] . 'view/include/footer.php';
        ?>
    </body>
<?php
} else {
?>

    <body class="<?php echo $global['bodyClass']; ?>">
        <?php
        include $global['systemRootPath'] . 'view/include/navbar.php';
        ?>
        <div class="container">
            <div class="panel panel-default">
                <div class="panel-body">
                    <?php echo $menuItem->getText(); ?>
                </div>
            </div>
        </div>
        <?php
        include $global['systemRootPath'] . 'view/include/footer.php';
        ?>
        <script>
            $(document).ready(function() {});
        </script>
    </body>
<?php
}
?>

</html>
