<?php
global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../videos/configuration.php';
}
require_once $global['systemRootPath'].'objects/subscribe.php';
if (!empty($_GET['user']) && !empty($_GET['pass'])) {
    $user = new User(0, $_GET['user'], $_GET['pass']);
    $user->login(false, true);
}
if (!User::isLogged()) {
    return false;
}
header('Content-Type: application/json');

$user_id = User::getId();

$Subscribes = Subscribe::getSubscribedChannels($user_id);
// latestVideos rows carry the channel owner's joined users columns (GHSA-f6qq-wf89-hp83)
foreach ($Subscribes as $subscribeKey => $subscribe) {
    if (empty($subscribe['latestVideos']) || !is_array($subscribe['latestVideos'])) {
        continue;
    }
    foreach ($subscribe['latestVideos'] as $videoKey => $video) {
        removeSensitiveUserFields($Subscribes[$subscribeKey]['latestVideos'][$videoKey]);
    }
}
$total = Subscribe::getTotalSubscribedChannels($user_id);
echo '{  "current": '. getCurrentPage().',"rowCount": '.getRowCount().', "total": '.$total.', "rows":'. json_encode($Subscribes).'}';
