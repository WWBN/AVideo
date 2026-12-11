<?php
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../videos/configuration.php';
}
require_once $global['systemRootPath'] . 'objects/video.php';

forbidIfNotPost();
forbidIfIsUntrustedRequest('uploadPoster');

$obj = new stdClass();
$obj->error = true;
$obj->users_id = User::getId();
$obj->videos_id = intval($_REQUEST['video_id']);
if (!Video::canEdit($obj->videos_id)) {
    $obj->msg = 'You can\'t edit this file';
    die(json_encode($obj));
}
$obj->videos_id = intval($obj->videos_id);

header('Content-Type: application/json');
// A list of permitted file extensions
$allowed = ['jpg', 'jpeg', 'gif', 'pjpg', 'pgif', 'webp', 'png', 'bmp'];
$type = is_string($_GET['type'] ?? null) ? strtolower($_GET['type']) : '';
if (!in_array($type, $allowed, true)) {
    $obj->msg = "UploadPoster FIle extension not allowed";
    _error_log($obj->msg);
    die(json_encode($obj));
}
if (isset($_FILES['file_data']) && $_FILES['file_data']['error'] == 0) {
    $extension = strtolower(pathinfo($_FILES['file_data']['name'], PATHINFO_EXTENSION));
    if (!in_array(strtolower($extension), $allowed)) {
        $obj->msg = "File extension error [{$_FILES['file_data']['name']}], we allow only (" . implode(",", $allowed) . ")";
        die(json_encode($obj));
    }
    $imageInfo = @getimagesize($_FILES['file_data']['tmp_name']);
    if (!$imageInfo || !in_array($imageInfo[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP, IMAGETYPE_BMP], true)) {
        $obj->msg = __('Invalid image');
        $obj->error = $obj->msg;
        die(json_encode($obj));
    }
    $extension = image_type_to_extension($imageInfo[2], false);
    $video = new Video("", "", $obj->videos_id, true);
    if (!empty($video)) {
        $ext = ".jpg";
        switch ($type) {
            case "jpg":
            case "jpeg":
                $ext = ".jpg";
                if ($imageInfo[2] !== IMAGETYPE_JPEG) {
                    $ext = "_convertToJPG.{$extension}";
                }
                break;
            case "pjpg":
                $ext = "_portrait.jpg";
                if ($imageInfo[2] !== IMAGETYPE_JPEG) {
                    $ext = "_portrait_convertToJPG.{$extension}";
                }
                break;
            case "gif":
                $ext = ".gif";
                break;
            case "webp":
                $ext = ".webp";
                break;
            case "pgif":
                $ext = "_portrait.gif";
                break;
        }
        /**
         * This is when is using in a non file_dataoaded movie
         */
        $paths = Video::getPaths($video->getFilename(), true);
        $destination = $paths['path'] . $video->getFilename() . $ext;
        if (!move_uploaded_file($_FILES['file_data']['tmp_name'], $destination)) {
            $obj->msg = "Error on move_file_uploaded_file(" . $_FILES['file_data']['tmp_name'] . ", " . $destination;
            die(json_encode($obj));
        } else {
            if (preg_match('/_convertToJPG/', $ext)) {
                $new_destination = str_replace('_convertToJPG.' . $extension, '.jpg', $destination);
                if (convertImage($destination, $new_destination, 100)) {
                    unlink($destination);
                } else {
                    unlink($destination);
                    $obj->msg = __('The thumbnail could not be saved. Please choose a valid image and try again.');
                    $obj->error = $obj->msg;
                    die(json_encode($obj));
                }
            }
            // delete thumbs from poster
            Video::deleteThumbs($video->getFilename());
        }
        Video::clearCache($obj->videos_id, true);
        $obj->clearFirstPageCache = clearFirstPageCache();
        if ($type === 'jpg' || $type === 'jpeg') {
            $obj->posterURL = $paths['url'] . $video->getFilename() . '.jpg';
        }
        unset($obj->error);
        die(json_encode($obj));
        echo '{}';
        exit;
    } else {
        $obj->msg = "Video Not found";
        die(json_encode($obj));
    }
}
$obj->msg = "\$_FILES Error";
$obj->FILES = $_FILES;
die(json_encode($obj));
