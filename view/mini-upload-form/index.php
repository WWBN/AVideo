<?php
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../../videos/configuration.php';
}
require_once $global['systemRootPath'] . 'objects/functions.php';

require_once $global['systemRootPath'] . 'objects/user.php';
if (!User::canUpload()) {
    header("location: {$global['webSiteRootURL']}user");
    exit;
}
?>
<!DOCTYPE html>
<html lang="<?php echo getLanguage(); ?>">
    <head>
        <title><?php echo __("Upload your file") . $config->getPageTitleSeparator() . $config->getWebSiteTitle(); ?></title>

        <?php
        include $global['systemRootPath'] . 'view/include/head.php';
        ?>

        <link href="<?php echo getURL('view/mini-upload-form/assets/css/style.css'); ?>" rel="stylesheet" />
    </head>

    <body class="<?php echo $global['bodyClass']; ?>">
        <?php
        include $global['systemRootPath'].'view/include/navbar.php';
        ?>

        <div class="container">
            <div class="panel panel-default uploadPage">
                <div class="panel-heading">
                    <h1 class="panel-title"><i class="fas fa-cloud-upload-alt" aria-hidden="true"></i> <?php echo __("Upload your file"); ?></h1>
                </div>
                <div class="panel-body">
                    <?php include $global['systemRootPath'] . 'plugin/CustomizeAdvanced/localEncoderPromo.php'; ?>
                    <form id="upload" method="post" action="<?php echo $global['webSiteRootURL'] . "view/mini-upload-form/upload.php"; ?>" enctype="multipart/form-data">
                        <div id="drop">
                            <i class="fas fa-cloud-upload-alt" aria-hidden="true"></i>
                            <span class="uploadDropText"><?php echo __("Drop Here"); ?></span>
                            <span class="uploadBrowse btn btn-primary" aria-hidden="true"><?php echo __("Browse files"); ?></span>
                            <input type="file" name="upl" multiple aria-label="<?php echo htmlspecialchars(__("Browse files"), ENT_QUOTES, 'UTF-8'); ?>" />
                        </div>

                        <ul>
                            <!-- The file uploads will be shown here -->
                        </ul>
                    </form>
                </div>
                <div class="panel-footer">
                    <ul class="list-unstyled uploadNotes">
                        <li>
                            <i class="fas fa-info-circle" aria-hidden="true"></i>
                            <?php echo __("Your maximum file size is:"), " <strong>", get_max_file_size(), "</strong>"; ?>
                        </li>
                        <li>
                            <i class="fas fa-exclamation-circle" aria-hidden="true"></i>
                            <?php echo __("This page works only with MP3, MP4, and OGG files, if you have or need any other format, try to install your own <a href='https://github.com/WWBN/AVideo-Encoder' class='btn btn-warning btn-xs'>encoder</a> or use the <a href='https://encoder1.wwbn.net/' class='btn btn-warning btn-xs'>public</a> one", true); ?>
                        </li>
                        <?php
                        if (!empty($global['videoStorageLimitMinutes'])) {
                            $secondsTotal = getMinutesTotalVideosLength(); ?>
                            <li class="text-warning">
                                <i class="fas fa-hdd" aria-hidden="true"></i>
                                <?php printf(__("You have about %s minutes left of video storage!"), ($global['videoStorageLimitMinutes']-$secondsTotal)); ?>
                            </li>
                            <?php
                        }
                        ?>
                    </ul>
                </div>
            </div>
        </div><!--/.container-->

<?php
include $global['systemRootPath'].'view/include/footer.php';
?>


        <!-- jQuery File Upload and its dependencies -->
        <script src="<?php echo getURL('view/mini-upload-form/assets/js/jquery.ui.widget.js'); ?>"></script>
        <script src="<?php echo getURL('view/mini-upload-form/assets/js/jquery.iframe-transport.js'); ?>"></script>
        <script src="<?php echo getURL('view/mini-upload-form/assets/js/jquery.fileupload.js'); ?>"></script>
        <script src="<?php echo getURL('view/mini-upload-form/assets/js/upload-box.js'); ?>"></script>
        <script src="<?php echo getURL('view/mini-upload-form/assets/js/script.js'); ?>"></script>
    </body>
</html>
