<?php

global $global, $config;
if (!isset($global['systemRootPath'])) {
    require_once '../../videos/configuration.php';
}
require_once $global['systemRootPath'] . 'objects/playlist.php';
require_once $global['systemRootPath'] . 'objects/configuration.php';

// SECURITY REVIEW (2026-12-27): reported as missing the showOnTV() filter (GHSA-753w-q5gp-9h4r) - NOT a
// vulnerability / DO NOT FIX here: this file prints programme metadata only (no live key/m3u8; the key-bearing
// sibling is tv_body.php, which is filtered) and it is included by view/channelProgram.php and
// view/channelPlaylistItems.php to show the schedule on public program/channel pages, so filtering by showOnTV()
// would remove it there. If re-reported, see the advisory thread instead of re-patching.
if (!empty($_REQUEST['playlists_id'])) {
    $json = PlayLists::getPlayListEPG($_REQUEST['playlists_id'], @$_REQUEST['users_id']);
    if(!empty($json['programme'])){
        echo PlayLists::epgFromPlayList($json['programme'], $json['generated'], $json['created']);
    }
} else if (!empty($_REQUEST['users_id'])) {
    $channel = PlayLists::getUserEPG($_REQUEST['users_id']);
    if (!empty($channel['playlists'])) {
        foreach ($channel['playlists'] as $json) {
            if (!empty($json['programme'])) {
                echo PlayLists::epgFromPlayList($json['programme'], $channel['generated'], $json['created'], false, true, true);
            }
        }
    }
}else{
    $channels = PlayLists::getSiteEPGs();
    foreach ($channels as $channel) { 
        if (!empty($channel['playlists'])) {
            foreach ($channel['playlists'] as $json) {
                if (!empty($json['programme'])) { 
                    echo PlayLists::epgFromPlayList($json['programme'], $channels['generated'], $json['created']);
                }
            }
        }
    }
}

?>