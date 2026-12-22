<?php

require_once $global['systemRootPath'] . 'plugin/Plugin.abstract.php';
require_once __DIR__ . '/Objects/LoginAVideoBroker.php';

class LoginAVideo extends PluginAbstract
{
    public function getTags()
    {
        return [
            PluginTags::$FREE,
            PluginTags::$LOGIN,
        ];
    }

    public function getDescription()
    {
        $str = __('Sign in with Google, Facebook, Apple, LinkedIn, Microsoft and more through the shared YPT Login service (auth.ypt.me), with no app or keys to configure: enable the plugin and the buttons appear on the login page.');
        $str .= '<br><span class="text-warning"><i class="fas fa-exclamation-triangle"></i> '
            . __('Facebook, Apple and Microsoft give each app its own user IDs. If this site later switches to its own login app for one of them, only users with the same verified email will find their account again.')
            . '</span>';
        $str .= '<br><small>' . __('Administrator accounts must sign in with username and password.') . '</small>';
        return $str;
    }

    public function getName()
    {
        return 'LoginAVideo';
    }

    public function getUUID()
    {
        return 'f55a724a-cc5c-4c47-aaf3-d29f44695aee';
    }

    public function getPluginVersion()
    {
        return '1.0';
    }

    public function getEmptyDataObject()
    {
        // Enabling the plugin is the only setting.
        return new stdClass();
    }

    public function getLogin()
    {
        if (isAVideoMobileApp()) {
            // The mobile app login (plugin/MobileManager/oauth2.php) is not handled by the broker yet.
            return [];
        }
        return __DIR__ . '/view/loginButtons.php';
    }
}
