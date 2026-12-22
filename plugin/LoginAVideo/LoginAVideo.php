<?php
// Existing installations can still have LoginAVideo in plugins.dirName or in the enabled-plugin cache.
require_once dirname(__DIR__) . '/LoginSocialPlatforms/LoginSocialPlatforms.php';

class LoginAVideo extends LoginSocialPlatforms
{
    public function hidePlugin()
    {
        // The canonical plugin is listed once, with the original UUID and settings.
        return true;
    }
}
