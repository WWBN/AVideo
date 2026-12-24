<?php

require_once $global['systemRootPath'] . 'plugin/Plugin.abstract.php';

class LoginGoogle extends PluginAbstract {

    public function getTags() {
        return array(
            PluginTags::$FREE,
            PluginTags::$LOGIN,
            PluginTags::$DEPRECATED,
        );
    }
    public function getDescription() {
        global $global;
        $obj = $this->getLogin();
        $name = $obj->type;
        $str = "<strong class='text-danger'>Deprecated.</strong> Use the LoginSocialPlatforms plugin instead: it needs no ID or Key.<br>";
        $str .= "Login with {$name} OAuth Integration";
        $str .= "<br><a href='{$obj->linkToDevelopersPage}'>Get {$name} ID and Key</a>"
        . "<br>Valid OAuth redirect URIs: <strong>{$global['webSiteRootURL']}objects/login.json.php?type=$name</strong>"
        . "<br>For mobile a Valid OAuth redirect URIs: <strong>{$global['webSiteRootURL']}plugin/MobileManager/oauth2.php?type=$name</strong>";
        return $str;
    }

    public function getName() {
        return "LoginGoogle";
    }

    public function getUUID() {
        return "15240814-8c31-4f15-a355-48715fac13f3";
    }

    public function getPluginVersion() {
        return "1.0";   
    }    
        
    public function getEmptyDataObject() {
        global $global;
        $obj = new stdClass();
                
        $obj->id = "";
        $obj->key = "";
        return $obj;
    }
    
    public function getLogin() {
        $obj = new stdClass();
        $obj->class = "btn btn-danger btn-block"; 
        $obj->icon = "fab fa-google"; 
        $obj->type = "Google"; 
        $obj->linkToDevelopersPage = "https://console.developers.google.com/apis/credentials";         
        return $obj;
    }
    
}
