<?php

global $global;
require_once $global['systemRootPath'] . 'plugin/Plugin.abstract.php';
require_once $global['systemRootPath'] . 'plugin/ReportVideo/Objects/videos_reported.php';
require_once $global['systemRootPath'] . 'objects/autoload.php';

class ReportVideo extends PluginAbstract
{
    public function getTags()
    {
        return array(
            PluginTags::$RECOMMENDED,
            PluginTags::$FREE,
        );
    }
    public function getDescription()
    {
        return "Create a button to report videos with inappropriate content";
    }

    public function getName()
    {
        return "ReportVideo";
    }

    public function getUUID()
    {
        return "b5e223db-785b-4436-8f7b-f297860c9be0";
    }

    public function getEmptyDataObject()
    {
        $obj = new stdClass();
        $obj->emailLogo = "";

        return $obj;
    }

    public function getPluginVersion()
    {
        return "2.3";
    }

    public function getPluginMenu()
    {
        global $global;
        $filename = $global['systemRootPath'] . 'plugin/ReportVideo/pluginMenu.html';
        return file_get_contents($filename);
    }

    /**
     * Free text typed by the reporter: no HTML, at most 255 chars (videos_reported.obs)
     */
    public static function sanitizeReportReason($obs)
    {
        if (!is_scalar($obs)) {
            return '';
        }
        $obs = trim(strip_tags((string) $obs));
        $obs = preg_replace('/\s+/', ' ', $obs);
        if (function_exists('mb_substr')) {
            $obs = mb_substr($obs, 0, 255);
        } else {
            $obs = substr($obs, 0, 255);
        }
        return $obs;
    }

    public function updateScript()
    {
        global $global;
        //update version 2.0
        if (AVideoPlugin::compareVersion($this->getName(), "2.0") < 0) {
            $sqls = file_get_contents($global['systemRootPath'] . 'plugin/ReportVideo/install/updateV2.0.sql');
            $sqlParts = explode(";", $sqls);
            foreach ($sqlParts as $value) {
                sqlDal::writeSql(trim($value));
            }
        }
        //update version 2.1
        if (AVideoPlugin::compareVersion($this->getName(), "2.1") < 0) {
            $sqls = file_get_contents($global['systemRootPath'] . 'plugin/ReportVideo/install/updateV2.1.sql');
            $sqlParts = explode(";", $sqls);
            foreach ($sqlParts as $value) {
                sqlDal::writeSql(trim($value));
            }
        }
        return true;
    }
    public function getWatchActionButton($videos_id)
    {
        global $global, $video;
        if (!isVideo()) {
            return '';
        }
        $videoId = Video::getIdFromVideoVar($video) ?: intval($videos_id);
        if (empty($videoId)) {
            return '';
        }
        if (!is_array($video) || empty($video['id'])) {
            $video = Video::getVideoLight($videoId);
            if (empty($video)) {
                $video = ['id' => $videoId];
            }
        }
        include $global['systemRootPath'] . 'plugin/ReportVideo/actionButton.php';

        if (isVideo() && !empty($video['users_id'])) {
            $users_id = $video['users_id'];
            echo self::actionButtonBlockUser($users_id);
        }
    }

    public function send($email, $subject, $body)
    {
        if (empty($email)) {
            return false;
        }

        global $global, $config;

        //Create a new PHPMailer instance
        $mail = new \PHPMailer\PHPMailer\PHPMailer;
        setSiteSendMessage($mail);
        //Set who the message is to be sent from
        $mail->setFrom($config->getContactEmail(), $config->getWebSiteTitle());
        //Set who the message is to be sent to
        $mail->addAddress($email);
        //$mail->addAddress($config->getContactEmail());
        //Set the subject line
        $mail->Subject = $subject;
        $mail->msgHTML($body);

        //send the message, check for errors
        if ($mail->send()) {
            _error_log("Notification email sent [{$subject}]");
            return true;
        } else {
            _error_log("Notification email FAIL [{$subject}] - " . $mail->ErrorInfo);
            return false;
        }
    }

    private function replaceText($users_id, $videos_id, $text)
    {
        $user = new User($users_id);
        $userName = $user->getNameIdentificationBd();

        $video = new Video("", "", $videos_id);
        $videoName = $video->getTitle();
        $videoLink = Video::getPermaLink($videos_id);

        $words = array($userName, $videoName, $videoLink);
        $replace = array('{user}', '{videoName}', '{videoLink}');

        return str_replace($replace, $words, $text);
    }

    private function getTemplateText($videos_id, $message)
    {
        global $global, $config;
        $obj = $this->getDataObject();
        $text = file_get_contents("{$global['systemRootPath']}plugin/ReportVideo/template.html");
        $video = new Video("", "", $videos_id);
        $videoName = $video->getTitle();
        $images = Video::getImageFromFilename($video->getFilename());
        $videoThumbs = "<img src='{$images->thumbsJpg}'/>";
        $videoLink = Video::getPermaLink($videos_id);
        $logo = "<img src='{$obj->emailLogo}'/>";
        $siteTitle = $config->getWebSiteTitle();
        $footer = "";
        $message = html_entity_decode($message);

        $words = array($logo, $videoName, $videoThumbs, $videoLink, $siteTitle, $footer, $message);
        $replace = array('{logo}', '{videoName}', '{videoThumbs}', '{videoLink}', '{siteTitle}', '{footer}', '{message}');

        return str_replace($replace, $words, $text);
    }

    /**
     * Stores a report and notifies by email.
     * @param int $users_id the reporter
     * @param int $videos_id the reported video
     * @param string $obs optional reason typed by the reporter (kept in videos_reported.obs, 255 chars)
     */
    public function report($users_id, $videos_id, $obs = '')
    {
        global $global, $config;
        $obs = self::sanitizeReportReason($obs);
        // check if this user already report this video
        $report = VideosReported::getFromDbUserAndVideo($users_id, $videos_id);
        $resp = new stdClass();
        $resp->error = true;
        $resp->msg = "Report not made";
        // true once the report row exists, even when the notification emails fail
        $resp->saved = false;

        if (empty($report)) {
            //save it on the database
            $reportObj = new VideosReported(0);
            $reportObj->setUsers_id($users_id);
            $reportObj->setVideos_id($videos_id);
            $reportObj->setObs($obs);
            if ($reportObj->save()) {
                $resp->saved = true;
                $message = __("The <a href='{videoLink}'>{videoName}</a> video was reported as inappropriate from {user} ");
                if (!empty($obs)) {
                    // getTemplateText() decodes entities, so escape twice to keep the reason as text
                    $message .= '<br>' . __('Reason') . ': ' . htmlspecialchars(htmlspecialchars($obs));
                }
                $body = $this->getTemplateText($videos_id, $this->replaceText($users_id, $videos_id, $message));
                $subject = $this->replaceText($users_id, $videos_id, __("The {videoName} video was reported as inappropriate"));
                // notify video owner from user id
                $user = new User($users_id);
                $email = $user->getEmail();
                $videoOwnerSent = $this->send($email, $subject, $body);

                // notify site owner from configuratios email
                $siteOwnerEmail = $config->getContactEmail();
                $siteOwnerSent = $this->send($siteOwnerEmail, $subject, $body);

                if (!$videoOwnerSent && !$siteOwnerSent) {
                    $resp->msg = sprintf(__('We could not notify anyone (%s), but we marked it as inappropriate'), $email . ', ' . $siteOwnerEmail);
                } elseif (!$videoOwnerSent) {
                    $resp->msg = sprintf(__('We could not notify the video owner %s, but we marked it as inappropriate'), $email);
                } elseif (!$siteOwnerSent) {
                    $resp->msg = sprintf(__('We could not notify the video owner %s, but we marked it as inappropriate'), $siteOwnerEmail);
                } else {
                    $resp->error = false;
                    $resp->msg = __('This video was reported to our team, we will review it soon');
                }
            } else {
                $resp->msg = __('Error on report this video');
            }
        } else {
            $resp->msg = __('You already reported this video');
        }
        if ($resp->error === true) {
            _error_log('Report Video: ' . $resp->msg);
        }
        return $resp;
    }

    public function block($users_id, $reported_users_id)
    {
        global $global, $config;
        // Check whether this user already reported this video
        $report = VideosReported::getFromDbUserAndReportedUser($users_id, $reported_users_id);
        $resp = new stdClass();
        $resp->error = true;
        $resp->msg = 'Block not made';
        $resp->reported_users_id = intval($reported_users_id);
        $resp->users_id = intval($users_id);

        if (empty($report)) {
            //save it on the database
            $reportObj = new VideosReported(0);
            $reportObj->setUsers_id($users_id);
            $reportObj->setReported_users_id($reported_users_id);
            if ($reportObj->save()) {
                $resp->msg = "";
                $resp->error = false;
                self::clearVideoListsCache();
            } else {
                $resp->msg = __("Error on block this user");
            }
        } else {
            $resp->msg = __("User already blocked");
        }
        if ($resp->error === true) {
            _error_log("Block User: " . $resp->msg);
        }
        return $resp;
    }

    public function unBlock($users_id, $reported_users_id)
    {
        global $global, $config;
        // Check whether this user already reported this video
        $report = VideosReported::getFromDbUserAndReportedUser($users_id, $reported_users_id);
        $resp = new stdClass();
        $resp->error = true;
        $resp->msg = 'Block not made';

        if (!empty($report)) {
            //save it on the database
            $reportObj = new VideosReported($report['id']);
            if ($reportObj->delete()) {
                $resp->msg = "";
                $resp->error = false;
                self::clearVideoListsCache();
            } else {
                $resp->msg = __("Error on unblock this user");
            }
        } else {
            $resp->msg = __("User already unblocked");
        }
        if ($resp->error === true) {
            _error_log("Block user: " . $resp->msg);
        }
        return $resp;
    }

    /**
     * Video lists are cached per user and request (VideosListCacheHandler, 1 hour in the API);
     * a block changes what the blocker may see, so invalidate before returning to the app.
     */
    private static function clearVideoListsCache()
    {
        try {
            $videosListCache = new VideosListCacheHandler();
            $videosListCache->deleteCache(false, false);
        } catch (\Throwable $th) {
            _error_log('ReportVideo clearVideoListsCache: ' . $th->getMessage());
        }
    }

    public static function isBlocked($reported_users_id, $users_id = 0, $exact = false)
    {
        global $global, $config;
        if (empty($users_id)) {
            $users_id = User::getId();
        }
        $users_id = intval($users_id);
        // Posting decisions must not depend on the legacy list's row limit.
        if ($exact) {
            return !empty(VideosReported::getFromDbUserAndReportedUser($users_id, $reported_users_id));
        }
        $reportedUsersId = VideosReported::getAllReportedUsersIdFromUser($users_id);
        return in_array($reported_users_id, $reportedUsersId);
    }

    public static function getAllReportedUsersIdFromUser($users_id=0, $allBlocks = false)
    {
        if (empty($users_id)) {
            $users_id = User::getId();
        }
        $users_id = intval($users_id);
        return VideosReported::getAllReportedUsersIdFromUser($users_id, $allBlocks);
    }

    public static function buttonBlockUser($users_id)
    {
        if ($users_id == User::getId()) {
            return '';
        }
        global $global, $config;

        $filePath = $global['systemRootPath'] . 'plugin/ReportVideo/buttonBlockUser.php';
        $varsArray=array('users_id'=>$users_id);
        $button = getIncludeFileContent($filePath, $varsArray);

        return $button;
    }

    public static function actionButtonBlockUser($users_id)
    {
        if ($users_id == User::getId()) {
            return '';
        }
        global $global, $config;

        $filePath = $global['systemRootPath'] . 'plugin/ReportVideo/actionButtonBlockUser.php';
        $varsArray=array('users_id'=>$users_id);
        $button = getIncludeFileContent($filePath, $varsArray);
        return $button;
    }
}
