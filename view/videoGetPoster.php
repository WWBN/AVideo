<?php
require_once '../videos/configuration.php';

if (Video::canViewStatus($_REQUEST['videos_id'])) {
    $poster = Video::getPoster($_REQUEST['videos_id']);
} else {
    $poster = ImagesPlaceHolders::getVideoPlaceholder(ImagesPlaceHolders::$RETURN_URL);
}

header("Location: {$poster}");
exit;
