<?php

global $global;
require_once $global['systemRootPath'] . 'plugin/Plugin.abstract.php';

class TheaterButton extends PluginAbstract {

    public function getTags() {
        return array(
            PluginTags::$FREE,
            PluginTags::$PLAYER,
            PluginTags::$LAYOUT,
        );
    }

    public function getDescription() {
        return "Add next theater switch button to the control bar";
    }

    public function getName() {
        return "TheaterButton";
    }

    public function getUUID() {
        return "f7596843-51b1-47a0-8bb1-b4ad91f87d6b";
    }

    public function getPluginVersion() {
        return "1.1";
    }

    public function getEmptyDataObject() {
        $obj = new stdClass();
        $obj->show_switch_button = true;
        $obj->compress_is_default = false;
        return $obj;
    }

    public function getHeadCode() {
        global $global;
        if (!$this->showButton()) {
            return "";
        }
        $tmp = "mainVideo";
        if (!empty($_SESSION['type'])) {
            if (($_SESSION['type'] == "audio") || ($_SESSION['type'] == "linkAudio")) {
                $tmp = "mainVideo";
            }
        }
        $css = '<link href="' .getURL('plugin/TheaterButton/style.css') .'" rel="stylesheet" type="text/css"/>';
        $css .= '<script>var videoJsId = "' . $tmp . '";</script>';
        $labels = array('expand' => __('Expand'), 'compress' => __('Compress'));
        $css .= '<script>var isCompressed = ' . (self::isCompressed()?"true":"false") . ';';
        $css .= 'var avideoTheaterLabels = ' . json_encode($labels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) . ';</script>';
        $css .= '<style>
@media (min-width: 992px) {
    body.ypt-is-compressed #modeYoutubeBottomContent {
        width: 100%;
        float: none;
        clear: both;
    }
    body.ypt-is-compressed #yptRightBar {
        clear: both;
    }
}
@media (prefers-reduced-motion: reduce) {
    #modeYoutubeTop .main-video { transition: none; }
}
</style>';
        return $css;
    }

    public function getJSFiles() {
        global $global, $autoPlayVideo, $isEmbed;
        if (!$this->showButton()) {
            return "";
        }
        $obj = $this->getDataObject();
        
        if (!empty($obj->show_switch_button)) {
            //var_dump(debug_backtrace());exit;
            return array("plugin/TheaterButton/script.js", "plugin/TheaterButton/addButton.js");
        }
        return array("plugin/TheaterButton/script.js");
    }

    public function getFooterCode() {
        global $global, $autoPlayVideo, $isEmbed;
        if (!$this->showButton()) {
            return "";
        }
        $obj = $this->getDataObject();
        $js = '';
        
        PlayerSkins::getStartPlayerJS("if(document.getElementById('modeYoutubeTop') && videojs.getComponent('Theater') != null){
    var theaterBar = player.getChild('controlBar');
    var theaterIndex = theaterBar.getChild('PictureInPictureToggle') ? getPlayerButtonIndex('PictureInPictureToggle') + 1 : getPlayerButtonIndex('fullscreenToggle') - 1;
    var theaterControl = theaterBar.addChild('Theater', {}, theaterIndex);
    theaterControl.el().id = 'avideoTheaterButton';
    updateTheaterButton();
}");
        return $js;
    }

    private function showButton() {
        if(!isAVideoPlayer()){
            return false;
        }
        if (isMobile() || isEmbed()) {
            return false;
        }
        if (isVideo() || isLive() || isAudio()) {
            return true;
        }
        return false;
    }

    static function isCompressed() {
        if (!isset($_COOKIE['compress'])) {
            $obj = AVideoPlugin::getDataObject('TheaterButton');
            return $obj->compress_is_default ? true : false;
        }
        return (!empty($_COOKIE['compress']) && $_COOKIE['compress'] !== 'false') ? true : false;
    }
    
    public function getWatchActionButton($videos_id) {
        global $global;
        if (isMobile()) {
            return;
        }
        echo '<span class="hidden-sm hidden-xs">';
        include $global['systemRootPath'] . 'plugin/TheaterButton/actionButton.php';
        echo '</span>';
    }

}
