<?php
global $global, $config, $isChannel;
if (!isset($global['systemRootPath'])) {
    require_once '../videos/configuration.php';
}
$isChannel = 1;
require_once $global['systemRootPath'] . 'objects/user.php';
require_once $global['systemRootPath'] . 'objects/video.php';
require_once $global['systemRootPath'] . 'objects/playlist.php';
require_once $global['systemRootPath'] . 'objects/subscribe.php';
require_once $global['systemRootPath'] . 'plugin/Gallery/functions.php';
_session_write_close();
$user_id = isChannel();
$user = new User($user_id);
if ($user->getStatus() === 'i') {
    forbiddenPage(__("This user is inactive"));
}
$isMyChannel = $user_id == User::getId();

$channelPassword = User::getProfilePassword($user_id);
if (!empty($channelPassword)) {
    forbiddenPage('This channel is password protected', false, $channelPassword);
}
// Use the same public listing and playback checks for saving and displaying a feature.
$channelFeaturedVideos = static function ($ownerId, $wantedId = null) {
    $request = [$_GET, $_POST, $_REQUEST];
    $choices = [];
    try {
        unset($_GET['channelName'], $_REQUEST['channelName'], $_GET['search'], $_REQUEST['search'], $_POST['searchPhrase'], $_REQUEST['searchPhrase'], $_GET['sort'], $_REQUEST['sort']);
        $_POST['sort'] = ['id' => 'DESC'];
        $_POST['rowCount'] = $_REQUEST['rowCount'] = 100;
        $ids = $wantedId === null ? [] : [$wantedId];
        $total = $wantedId === null ? (int) Video::getTotalVideos('a', $ownerId, false, false, true, false) : 1;
        for ($pageNumber = 1, $read = 0; $read < $total; $pageNumber++) {
            $_GET['current'] = $_POST['current'] = $_REQUEST['current'] = $pageNumber;
            $rows = Video::getAllVideos('a', $ownerId, false, $ids, false, false, true, false);
            if (empty($rows) || !is_array($rows)) {
                break;
            }
            $read += count($rows);
            foreach ($rows as $row) {
                $id = (int) ($row['id'] ?? 0);
                if ($id < 1 || ($wantedId !== null && $id !== $wantedId)
                    || (int) ($row['users_id'] ?? 0) !== (int) $ownerId
                    || ($row['status'] ?? '') !== 'a' || ($row['type'] ?? '') !== 'video'
                    || empty($row['filename']) || !is_string($row['title'] ?? null) || trim($row['title']) === ''
                    || !empty($row['isPrivate']) || !empty($row['isUnlisted'])
                    || !canWatchVideoIncludingPassword($id)) {
                    continue;
                }
                foreach (Video::getTags($id) ?: [] as $tag) {
                    if (($tag->label ?? '') === __('Group')) {
                        continue 2;
                    }
                }
                $choices[$id] = ['title' => $row['title']];
            }
        }
    } catch (\Throwable $th) {
        _error_log($th->getMessage(), AVideoLog::$ERROR);
        return [];
    } finally {
        [$_GET, $_POST, $_REQUEST] = $request;
    }
    return $choices;
};

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['channelAction'] ?? '') === 'saveFeaturedVideo') {
    forbidIfIsUntrustedRequest('channelFeaturedVideo', false);
    if (!User::isLogged() || (int) $user_id < 1 || (int) User::getId() !== (int) $user_id
        || (int) $user->getBdId() !== (int) $user_id) {
        forbiddenPage(__('Permission denied'), true);
    }
    $saved = false;
    $choice = $_POST['featuredVideo'] ?? null;
    if (is_string($_POST['globalToken'] ?? null) && isGlobalTokenValid()
        && is_string($choice) && preg_match('/^(?:0|[1-9][0-9]*)$/D', $choice)
        && (string) (int) $choice === $choice) {
        $choiceId = (int) $choice;
        if ($choiceId === 0 || isset($channelFeaturedVideos($user_id, $choiceId)[$choiceId])) {
            try {
                $saved = $user->addExternalOptions('channelFeaturedVideoId', $choiceId) !== false;
            } catch (\Throwable $th) {
                _error_log($th->getMessage(), AVideoLog::$ERROR);
            }
        }
    }
    $returnURL = $global['webSiteRootURL'] . 'channel/' . rawurlencode($user->getChannelName());
    header('Location: ' . $returnURL . '?featuredResult=' . ($saved ? 'saved' : 'failed') . '#channelFeaturedSettings', true, 303);
    exit;
}
AVideoPlugin::getChannel($user_id, $user);
$metaDescription = " Channel - {$_GET['channelName']}";

$page = new Page(array($_GET['channelName'],"Channel"), 'userChannel');
$page->setExtraStyles(['plugin/Gallery/view/discovery.css']);
$page->setExtraScripts(['plugin/Gallery/view/discovery.js']);
$global['galleryDiscovery'] = true;
$page->setIncludeInHead(array('view/channelHead.php'));
$page->setIncludeInFooter(array('plugin/YouPHPFlix2/view/modeFlixFooter.php'));
$page->setIncludeFooter(false);
?>
<div class="container-fluid channel-page galleryCards">
    <?php
    include $global['systemRootPath'] . 'view/channelBody.php';
    ?>
</div>
<?php
$page->print(false);
?>
