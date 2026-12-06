<?php
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../videos/configuration.php';
}
?>
<!DOCTYPE html>
<html>
    <head>
        <title><?php echo $config->getWebSiteTitle(); ?></title>
        <?php
        $videos_id = getVideos_id();
        getOpenGraph($videos_id);
        getLdJson($videos_id);
        ?>
    </head>
    <body>
    </body>
</html>
