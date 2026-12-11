<?php
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../videos/configuration.php';
}

$videos_id = intval(@$_REQUEST['videos_id']);

if (empty($videos_id)) {
    forbiddenPage('Videos ID empty');
}

if (!Video::canEdit($videos_id)) {
    forbiddenPage('You cannot edit this video');
}
// head.php, managerVideosLight_imageTime.php and saveThumbnail.php read the id with getVideos_id(),
// which uses the v= parameter before videos_id; pin it to the id checked above.
setVideos_id($videos_id);

if (!empty($_REQUEST['imageTime'])) {
    $isModeYouTube = 1;
}

$video = new Video('', '', $videos_id);
$title = $video->getTitle();
$description = $video->getDescription();
$categories_id = $video->getCategories_id();
$videoFilename = $video->getFilename();
$videoPoster = Video::getPoster($videos_id);
?>
<!DOCTYPE html>
<html lang="<?php echo getLanguage(); ?>">

<head>
    <title><?php echo __("Edit Video"); ?></title>
    <?php
    include $global['systemRootPath'] . 'view/include/head.php';
    ?>
    <link href="<?php echo getURL('view/css/video-editor.css'); ?>" rel="stylesheet" />
    <script src="<?php echo getURL('view/js/video-editor.js'); ?>"></script>
    <style>
        <?php
        if (!empty($advancedCustom->hideEditAdvancedFromVideosManager)) {
        ?>.command-edit {
            display: none !important;
        }

        <?php
        }
        ?>
    </style>
</head>

<body>
    <?php
    include $global['systemRootPath'] . 'view/include/navbar.php';
    ?>
    <main class="container-fluid video-editor-page">
        <div class="panel panel-default video-editor-card">
            <header class="panel-heading video-editor-heading">
                <?php if (!empty($videoPoster)) { ?>
                    <img class="video-editor-heading-thumb" src="<?php echo htmlspecialchars($videoPoster, ENT_QUOTES, 'UTF-8'); ?>" alt="">
                <?php } else { ?>
                    <div class="video-editor-heading-icon"><i class="fas fa-edit" aria-hidden="true"></i></div>
                <?php } ?>
                <div class="video-editor-heading-text"><h1><?php echo __('Edit video'); ?></h1><p class="text-muted"><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></p></div>
            </header>
                <nav class="video-editor-quick-nav" aria-label="<?php echo htmlspecialchars(__('Video settings'), ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="video-editor-segmented">
                    <?php
                    $url = "{$global['webSiteRootURL']}view/managerVideosLight.php";
                    $url = addQueryStringParameter($url, 'avideoIframe', 1);
                    $url = addQueryStringParameter($url, 'videos_id', $videos_id);

                    $assets = array();
                    $assets['image'] = array(
                        'button' => array(
                            'url' => addQueryStringParameter($url, 'image', 1),
                            'label' => "<i class=\"far fa-image\" aria-hidden=\"true\"></i> " . __('Upload thumbnail')
                        ),
                        'include' => $global['systemRootPath'] . 'view/managerVideosLight_image.php'
                    );
                    $assets['imageTime'] = array(
                        'button' =>array(
                            'url' => addQueryStringParameter($url, 'imageTime', 1),
                            'label' => "<i class=\"fas fa-photo-video\" aria-hidden=\"true\"></i> " . __('Choose frame'),
                        ),
                        'include' => $global['systemRootPath'] . 'view/managerVideosLight_imageTime.php'
                    );
                    $assets['meta'] = array(
                        'button' =>array(
                            'url' => addQueryStringParameter($url, 'image', 0),
                            'label' => "<i class=\"fas fa-align-left\" aria-hidden=\"true\"></i> " . __('Title and description')
                        ),
                        'include' => $global['systemRootPath'] . 'view/managerVideosLight_meta.php'
                    );

                    $index = '';
                    if (!empty($_REQUEST['image'])) {
                        $index = 'image';
                    } else if (!empty($_REQUEST['imageTime'])) {                        
                        $index = 'imageTime';
                    } else {
                        $index = 'meta';
                    }

                    foreach (['meta', 'image', 'imageTime'] as $assetKey) {
                        $value = $assets[$assetKey]['button'];
                        ?>
                        <a href="<?php echo htmlspecialchars($value['url'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-default <?php echo $assetKey === $index ? 'active' : ''; ?>" <?php echo $assetKey === $index ? 'aria-current="page"' : ''; ?>>
                            <?php
                            echo $value['label']
                            ?>
                        </a>
                        <?php
                    }

                    ?>
                    </div>
                    <a href="<?php echo $global['webSiteRootURL']; ?>mvideos?avideoIframe=1&video_id=<?php echo $videos_id; ?>" class="btn btn-primary command-edit">
                        <i class="fas fa-sliders-h" aria-hidden="true"></i> <?php echo __('Full editor'); ?>
                    </a>
                </nav>
            <div class="panel-body">
                <div class="video-editor-section-heading">
                    <h2><?php echo $index === 'meta' ? __('Title and description') : ($index === 'image' ? __('Upload thumbnail') : __('Choose frame')); ?></h2>
                    <p class="text-muted"><?php echo $index === 'meta' ? __('Update the main details. Use the full editor for privacy and advanced settings.') : ($index === 'image' ? __('Upload an image and adjust its crop before saving.') : __('Pause the video at the frame you want to use as its thumbnail.')); ?></p>
                </div>
                <?php
                include $assets[$index]['include'];
                ?>
            </div>
        </div>
    </main>
    <?php
    include $global['systemRootPath'] . 'view/include/footer.php';
    ?>
</body>

</html>
