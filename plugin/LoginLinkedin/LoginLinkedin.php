<?php

require_once $global['systemRootPath'] . 'plugin/Plugin.abstract.php';

class LoginLinkedin extends PluginAbstract {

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
        $str = "<strong class='text-danger'>Deprecated.</strong> Use the LoginSocialPlatforms plugin instead: it needs no ID or Key. Check first that LinkedIn is active at auth.ypt.me.<br>";
        $str .= "Login with {$name} OAuth Integration";
        $str .= "<br><a href='{$obj->linkToDevelopersPage}'>Get {$name} ID and Key</a>"
        . "<br>Valid OAuth redirect URIs: <strong>{$global['webSiteRootURL']}objects/login.json.php?type=$name</strong>"
        . "<br>For mobile a Valid OAuth redirect URIs: <strong>{$global['webSiteRootURL']}plugin/MobileManager/oauth2.php?type=$name</strong>";
        return $str;
    }

    public function getName() {
        return "LoginLinkedin";
    }

    public function getUUID() {
        return "4c75d6a2-b261-4d37-b0fa-bf42c8fa98f5";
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
        $obj->class = "btn btn-primary btn-block"; 
        $obj->icon = "fab fa-linkedin-in"; 
        $obj->type = "LinkedIn"; 
        $obj->linkToDevelopersPage = "https://www.linkedin.com/secure/developer";         
        return $obj;
    }
    
}
