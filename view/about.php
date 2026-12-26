<?php
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../videos/configuration.php';
}
$metaDescription = "About Page";

$page = new Page('About', 'about');
?>
<div class="container">
    <div class="panel panel-default">
        <div class="panel-body">
            <?php
            $custom = '';
            if (AVideoPlugin::isEnabledByName("Customize")) {
                require_once $global['systemRootPath'] . 'plugin/Customize/Objects/ExtraConfig.php';
                $ec = new ExtraConfig();
                $custom = $ec->getAbout();
            }
            if (empty($custom)) {
            ?>
                <div class="content-reading">
                    <div class="content-page-header">
                        <h1 class="content-heading"><i class="fas fa-circle-info text-primary" aria-hidden="true"></i> <?php echo __('About'); ?></h1>
                    </div>
                    <p class="lead"><?php echo __("I would humbly like to thank God for giving me the necessary knowledge, motivation, resources and idea to be able to execute this project. Without God's permission this would never be possible."); ?></p>
                    <blockquote class="blockquote">
                        <p><?php echo __("For of Him, and through Him, and to Him, are all things: to whom be glory for ever. Amen."); ?></p>
                        <footer class="blockquote-footer"><?php echo __("Apostle Paul in"); ?> <cite title="Source Title"><?php echo __("Romans 11:36"); ?></cite></footer>
                    </blockquote>
                    <ul class="list-group">
                        <li class="list-group-item"><i class="fas fa-code-branch fa-fw text-primary" aria-hidden="true"></i> <?php printf(__("You are running AVideo version %s!"), $config->getVersion()); ?></li>
                        <li class="list-group-item"><i class="fas fa-upload fa-fw text-primary" aria-hidden="true"></i> <?php printf(__("You can upload max of %s!"), get_max_file_size()); ?></li>
                        <li class="list-group-item"><i class="fas fa-clock fa-fw text-primary" aria-hidden="true"></i> <?php printf(__("You have %s minutes of videos!"), number_format(getMinutesTotalVideosLength())); ?></li>
                        <li class="list-group-item"><i class="fas fa-desktop fa-fw text-primary" aria-hidden="true"></i> <?php echo __("You are using"); ?>: <?php echo getUserAgentInfo(); ?></li>
                    </ul>
                </div>
            <?php
            } else {
                echo $custom;
            }
            ?>
            <p class="text-right">
                <a href="<?php echo htmlspecialchars($global['webSiteRootURL'] . 'policies', ENT_QUOTES, 'UTF-8'); ?>"><?php echo __('Policies'); ?></a>
            </p>
        </div>
    </div>

</div>
<?php
$page->print();
?>