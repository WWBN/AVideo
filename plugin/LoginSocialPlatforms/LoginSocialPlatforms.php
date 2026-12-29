<?php

require_once $global['systemRootPath'] . 'plugin/Plugin.abstract.php';
require_once __DIR__ . '/Objects/LoginSocialPlatformsBroker.php';

class LoginSocialPlatforms extends PluginAbstract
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
        $str = __('Choose which sign-in providers to offer through YPT Login (auth.ypt.me). All are selected by default. Only available providers appear, and separate login plugins keep their own buttons.');
        $str .= '<br><span class="text-warning"><i class="fas fa-exclamation-triangle"></i> '
            . __('Facebook, Apple and Microsoft give each app its own user IDs. If this site later switches to its own login app for one of them, only users with the same verified email will find their account again.')
            . '</span>';
        $str .= '<br><small>' . __('Administrator accounts must sign in with username and password.') . '</small>';
        return $str;
    }

    public function getName()
    {
        return 'LoginSocialPlatforms';
    }

    public function getUUID()
    {
        return 'f55a724a-cc5c-4c47-aaf3-d29f44695aee';
    }

    public function getPluginVersion()
    {
        return '1.4';
    }

    public function getEmptyDataObject()
    {
        $settings = new stdClass();
        foreach (LoginAVideoBroker::PROVIDER_LABELS as $label) {
            $field = 'enable' . $label;
            $settings->$field = true;
            $this->addDataObjectHelper($field, $label === 'Twitter' ? 'X (Twitter)' : $label);
        }
        // PluginAbstract merges defaults before the provider filter sees the stored selection.
        $saved = self::getObjectDataFromDatabase($this->getUUID());
        $automatic = LoginAVideoBroker::selectedProviders($saved) === null;
        foreach (LoginAVideoBroker::ADDED_PROVIDERS as $id) {
            $field = 'enable' . LoginAVideoBroker::PROVIDER_LABELS[$id];
            if (!isset($saved->$field)) {
                $settings->$field = $automatic;
            }
        }
        return $settings;
    }

    /** Saved switches of providers that were removed from the list must not come back in the settings form. */
    public function getDataObject()
    {
        return (object) array_intersect_key((array) parent::getDataObject(), (array) $this->getEmptyDataObject());
    }

    public function getPluginMenu()
    {
        if (!User::isAdmin()) {
            return '';
        }
        return '<button type="button" class="btn btn-primary btn-xs btn-block" onclick="avideoModalIframe(webSiteRootURL+\'plugin/LoginSocialPlatforms/report.php\')">'
            . '<i class="fas fa-chart-bar"></i> ' . __('Usage report') . '</button>';
    }

    public function executeEveryDay()
    {
        require_once __DIR__ . '/Objects/LoginSocialPlatformsUsage.php';
        LoginSocialPlatformsUsage::purge();
    }

    public function getLogin()
    {
        if (isAVideoMobileApp()) {
            // The mobile app login (plugin/MobileManager/oauth2.php) is not handled by the broker yet.
            return [];
        }
        if (LoginAVideoBroker::selectedProviders($this->getDataObject()) === []) {
            return [];
        }
        return __DIR__ . '/view/loginButtons.php';
    }
}
