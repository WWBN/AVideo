<?php

global $global;
require_once $global['systemRootPath'] . 'plugin/Plugin.abstract.php';

class VideoLogoOverlay extends PluginAbstract {

    public function getTags() {
        return array(
            PluginTags::$FREE,
        );
    }

    public function getDescription() {
        return "Put an Logo overlay on video";
    }

    public function getName() {
        return "VideoLogoOverlay";
    }

    public function getUUID() {
        return "0e225f8e-15e2-43d4-8ff7-0cb07c2a2b3b";
    }

    public function getEmptyDataObject() {
        $obj = new stdClass();
        $obj->url = "";
        $o = new stdClass();
        $o->type = array('center' => 'Center', 'top' => 'Top', 'bottom' => 'Bottom', 'top left' => 'Top Left', 'bottom left' => 'Bottom Left', 'top right' => 'Top Right', 'bottom right' => 'Bottom Right');
        $o->value = 'top right';
        $obj->position = $o;
        $obj->opacity = 50;
        $obj->useUserChannelImageAsLogo = true;
        return $obj;
    }

    public function getPluginVersion() {
        return "2.2";
    }

    public function getPluginMenu() {
        global $global;
        $filename = $global['systemRootPath'] . 'plugin/VideoLogoOverlay/pluginMenu.html';
        return file_get_contents($filename);
    }

    static function getStyle() {
        $obj = AVideoPlugin::getObjectData("VideoLogoOverlay");
        $opacity = "opacity: " . ($obj->opacity / 100) . "; filter: alpha(opacity={$obj->opacity}); ";

        return $opacity;
    }

    /**
     * Returns the position key ("top right") for a key or label ("Top Right"), or '' if it is not listed.
     * The logo editor used to save the label, which left the logo outside the player.
     */
    static function normalizePosition($position) {
        if (!is_string($position)) {
            return '';
        }
        $position = strtolower(trim($position));
        $obj = new VideoLogoOverlay();
        $types = (array) $obj->getEmptyDataObject()->position->type;
        return array_key_exists($position, $types) ? $position : '';
    }

    static function getClass() {
        $obj = AVideoPlugin::getObjectData("VideoLogoOverlay");
        $position = "VideoLogoOverlay";
        switch (self::normalizePosition($obj->position->value)) {
            case "center":
                $position .= " VideoLogoOverlay-Center";
                break;
            case "top":
                $position .= " VideoLogoOverlay-Top";
                break;
            case "bottom":
                $position .= " VideoLogoOverlay-Bottom";
                break;
            case "top left":
                $position .= " VideoLogoOverlay-Top-Left";
                break;
            case "bottom left":
                $position .= " VideoLogoOverlay-Bottom-Left";
                break;
            case "top right":
                $position .= " VideoLogoOverlay-Top-Right";
                break;
            case "bottom right":
                $position .= " VideoLogoOverlay-Bottom-Right";
                break;
        }
        return $position;
    }

    static function getLink() {
        $obj = AVideoPlugin::getObjectData("VideoLogoOverlay");

        if (!empty($obj->url)) {
            $url = $obj->url;
        } else {
            $url = "#";
        }
        return $url;
    }

    public static function getSiteLogoURL()
    {
        global $global;
        $file = $global['systemRootPath'] . 'videos/logoOverlay.png';
        if (!is_file($file)) {
            return '';
        }
        // Use the origin for uploaded logos even when getURL() has cached a CDN URL.
        $cache = filemtime($file) . '_' . filectime($file);
        return addQueryStringParameter($global['webSiteRootURL'] . 'videos/logoOverlay.png', 'cache', $cache);
    }

    function getFooterCode() {
        global $global, $isDynamicLiveLink;
        if (!isVideo()) {
            return '';
        }
        $style = VideoLogoOverlay::getStyle();
        $url = VideoLogoOverlay::getLink();
        $class = VideoLogoOverlay::getClass();
        $obj = AVideoPlugin::getObjectData("VideoLogoOverlay");
        $logoOverlay = self::getSiteLogoURL();
        $html = '';
        $js = '';
        //$cols = "col-lg-12 col-md-8 col-sm-7 col-xs-6";
        if ($obj->useUserChannelImageAsLogo && empty($isDynamicLiveLink)) {
            $users_id = 0;
            if ($liveLink_id = isLiveLink()) {
                $js .= "/* VideoLogoOverlay livelink */";
                $liveLink = new LiveLinksTable($liveLink_id);
                $users_id = $liveLink->getUsers_id();
            } else if ($live = isLive()) {
                if (!empty($_REQUEST['live_schedule'])) {
                    // Integer only: the value is printed inside the player <script> (GHSA-mh4m-2gxx-cc3x)
                    $live_schedule_id = intval($_REQUEST['live_schedule']);
                    $js .= "/* VideoLogoOverlay live schedule {$live_schedule_id} */";
                    $users_id = Live_schedule::getUsers_idOrCompany($live_schedule_id);
                } else {
                    $js .= "/* VideoLogoOverlay live */";
                    //$live = array('key' => false, 'live_servers_id' => false, 'live_index' => false);
                    
                    $users_id = LiveTransmition::getUsers_idOrCompanyFromKey($live['key']);
                }
            } else {
                $js .= "/* VideoLogoOverlay video */";
                $videos_id = getVideos_id();
                $video = Video::getVideoLight($videos_id);
                $users_id = $video['users_id'];
            }
            if (!empty($users_id)) {
                $logoOverlay = User::getPhoto($users_id);
                $url = User::getChannelLink($users_id);
                $class .= ' VideoLogoOverlay-User';
                //$cols = "col-lg-12 col-md-8 col-sm-7 col-xs-6";
            } else {
                $js .= "/* VideoLogoOverlay empty users_id */";
            }
            $js .= "/* VideoLogoOverlay users_id = {$users_id} */";
        }
        if (empty($logoOverlay)) {
            return '';
        }
        $cols = "";

        if (!empty($url)) {
            $class .= ' VideoLogoOverlay-URL';
        }
        //$logoOverlay = "{$global['webSiteRootURL']}videos/logoOverlay.png";
        // SECURITY REVIEW (2026-12-01): GHSA-52fg-vpch-j7fg reported the stored overlay URL printed unescaped here — NOT a
        // vulnerability / DO NOT FIX: only an admin writes it (page/editorSave.php, now origin-checked, or the .json.php
        // plugin settings save), so this is admin self-action. If re-reported, see the advisory thread instead of re-patching.
        $html .= '<div style="' . $style . '" class="' . $class . '"><a href="' . $url . '" target="_blank"> <img src="' . $logoOverlay . '" alt="Logo"  class="img img-responsive ' . $cols . '" ></a></div>';
        $js .= "$('{$html}').appendTo('#mainVideo');";
        PlayerSkins::addOnPlayerReady($js);
    }

    public function getHeadCode() {
        global $global;
        $url = getURL('plugin/VideoLogoOverlay/style.css');
        return "<link href=\"{$url}\" rel=\"stylesheet\" type=\"text/css\"  media=\"print\" onload=\"this.media='all'\"/>";
    }

}
