<?php
if (User::isAdmin()) {
    $files1 = scandir($global['systemRootPath'] . "updatedb/");
    $updateFiles = [];
    foreach ($files1 as $value) {
        preg_match("/updateDb.v([0-9.]*).sql/", $value, $match);
        if (!empty($match)) {
            if ($config->currentVersionLowerThen($match[1])) {
                $updateFiles[] = ['filename' => $match[0], 'version' => $match[1]];
            }
        }
    }
    if (!empty($updateFiles)) {
        //not updated system
        ?>
        <div class="alert alert-danger">
            <strong><?php echo __('Database-update needed'); ?> </strong> <a href="<?php echo htmlspecialchars($global['webSiteRootURL'] . 'view/siteHealth.php', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>"><i class="fas fa-heartbeat" aria-hidden="true"></i> <?php echo htmlspecialchars(__('Site Health'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></a> | <a href="<?php echo $global['webSiteRootURL']; ?>update"><?php echo __('You have version ') . $updateFiles[0]['version'] . " " . __('installed, but your database is not up to date. This could lead to bugs. Please go to the update site.'); ?></a>
        </div>
        <?php
    }
}
?>
