<?php

require_once dirname(__FILE__) . '/../../../videos/configuration.php';

class logincontrol_history extends ObjectYPT
{
    // Encoder callbacks and server-side logins (live recording: nginx sends no user agent, the CLI has none) also add
    // rows, each with a new device id. They are not a device of the user, so singleDeviceLogin must not compare with them.
    const ONLY_USER_DEVICES_SQL = "AND user_agent <> '' AND user_agent NOT REGEXP 'AVideo(Encoder|Streamer|Storage|Restreamer)'";
    const API_WITHOUT_USER_AGENT = 'API client (no User-Agent)';

    protected $id;
    protected $users_id;
    protected $uniqidV4;
    protected $ip;
    protected $user_agent;
    protected $confirmation_code;
    protected $status;

    public static function getSearchFieldsNames()
    {
        return ['uniqidV4','ip','user_agent','confirmation_code', self::getRelatedSearchField('users', 'user', 'users_id')];
    }

    public static function getTableName()
    {
        return 'logincontrol_history';
    }

    public static function getAllUsers()
    {
        global $global;
        $table = "users";
        $sql = "SELECT * FROM {$table} WHERE 1=1 ";

        //$sql .= self::getSqlFromPost();
        $res = sqlDAL::readSql($sql);
        $fullData = sqlDAL::fetchAllAssoc($res);
        sqlDAL::close($res);
        $rows = [];
        if ($res != false) {
            foreach ($fullData as $row) {
                $rows[] = $row;
            }
        }
        return $rows;
    }


    public function setId($id)
    {
        $this->id = intval($id);
    }

    public function setUsers_id($users_id)
    {
        $this->users_id = intval($users_id);
    }

    public function setUniqidV4($uniqidV4)
    {
        $this->uniqidV4 = $uniqidV4;
    }

    public function setIp($ip)
    {
        $this->ip = $ip;
    }

    public function setUser_agent($user_agent)
    {
        // stored raw UA reaches the admin Login History DataTable unescaped, so sanitize on write
        // column size: strict mode refuses the whole row, and singleDeviceLogin would sign this new login out
        $maxLength = 255;
        $agent = xss_esc($user_agent);
        $this->user_agent = mb_substr($agent, 0, $maxLength, 'UTF-8');
        // WebViews can append the app marker after a long browser string. Cookie-only checks need that marker.
        if ($agent !== $this->user_agent && isAVideoMobileApp($agent) && !isAVideoMobileApp($this->user_agent)) {
            global $AVideoMobileAPP_UA;
            $suffix = ' ' . $AVideoMobileAPP_UA;
            $this->user_agent = mb_substr($agent, 0, $maxLength - mb_strlen($suffix, 'UTF-8'), 'UTF-8') . $suffix;
        }
    }

    public function setConfirmation_code($confirmation_code)
    {
        $this->confirmation_code = $confirmation_code;
    }

    public function setStatus($status)
    {
        $this->status = $status;
    }


    public function getId()
    {
        return intval($this->id);
    }

    public function getUsers_id()
    {
        return intval($this->users_id);
    }

    public function getUniqidV4()
    {
        return $this->uniqidV4;
    }

    public function getIp()
    {
        return $this->ip;
    }

    public function getUser_agent()
    {
        return $this->user_agent;
    }

    public function getConfirmation_code()
    {
        return $this->confirmation_code;
    }

    public function getStatus()
    {
        return $this->status;
    }


    public static function getLastLogins($users_id, $limit=50)
    {
        global $global;
        $table = "users";
        $users_id = intval($users_id);
        $sql = "SELECT * FROM " . static::getTableName() . " WHERE  users_id = {$users_id} ORDER BY modified DESC LIMIT {$limit} ";
        $res = sqlDAL::readSql($sql);
        $fullData = sqlDAL::fetchAllAssoc($res);
        sqlDAL::close($res);
        $rows = [];
        if ($res != false) {
            foreach ($fullData as $row) {
                $row['device'] = self::getDeviceName($row['user_agent']);
                $row['ago'] = humanTimingAgo($row['created']);
                $row['time_ago'] = "{$row['created']} ({$row['ago']})";
                $row['type'] = ($row['status']!==logincontrol_history_status::$CONFIRMED) ? __("Failed login attempt") : __("Successfully logged in");
                $rows[] = $row;
            }
        }
        return $rows;
    }

    public static function getDeviceName($user_agent)
    {
        if ($user_agent === self::API_WITHOUT_USER_AGENT) {
            return self::API_WITHOUT_USER_AGENT;
        }
        // Stored rows can hold a raw (old) or already escaped user agent; the history table prints this as HTML
        return empty($user_agent) ? '' : xss_esc_once(getUserAgentInfo($user_agent));
    }

    public static function getLastLogin($users_id)
    {
        global $global;
        $users_id = intval($users_id);
        $sql = "SELECT * FROM " . static::getTableName() . " WHERE  users_id = ? " . self::ONLY_USER_DEVICES_SQL . " ORDER BY modified DESC, id DESC LIMIT 1";
        // I had to add this because the about from customize plugin was not loading on the about page http://127.0.0.1/AVideo/about
        $res = sqlDAL::readSql($sql, "i", [$users_id]);
        $data = sqlDAL::fetchAssoc($res);
        sqlDAL::close($res);
        if ($res) {
            $row = $data;
            if (!empty($row['created'])) {
                $row['device'] = self::getDeviceName($row['user_agent']);
                $row['ago'] = humanTimingAgo($row['created']);
                $row['time_ago'] = "{$row['created']} ({$row['ago']})";
                $row['type'] = ($row['status']!==logincontrol_history_status::$CONFIRMED) ? __("Failed login attempt") : __("Successfully logged in");
            } else {
                $row = false;
            }
        } else {
            $row = false;
        }
        return $row;
    }

    public static function getPreviewsLogin($users_id)
    {
        global $global;
        $users_id = intval($users_id);
        $sql = "SELECT * FROM " . static::getTableName() . " WHERE  users_id = ? ORDER BY modified DESC LIMIT 1, 1";
        // I had to add this because the about from customize plugin was not loading on the about page http://127.0.0.1/AVideo/about
        $res = sqlDAL::readSql($sql, "i", [$users_id]);
        $data = sqlDAL::fetchAssoc($res);
        sqlDAL::close($res);
        if ($res) {
            $row = $data;
            if (!empty($row)) {
                $row['device'] = self::getDeviceName($row['user_agent']);
                $row['ago'] = humanTimingAgo($row['created']);
                $row['time_ago'] = "{$row['created']} ({$row['ago']})";
                $row['type'] = ($row['status']!==logincontrol_history_status::$CONFIRMED) ? __("Failed login attempt") : __("Successfully logged in");
            }
        } else {
            $row = false;
        }
        return $row;
    }

    public static function getPreviewsConfirmedLogin($users_id)
    {
        global $global;
        $users_id = intval($users_id);
        $sql = "SELECT * FROM " . static::getTableName() . " WHERE  users_id = ?  AND status = '".logincontrol_history_status::$CONFIRMED."' ORDER BY modified DESC LIMIT 1, 1";
        // I had to add this because the about from customize plugin was not loading on the about page http://127.0.0.1/AVideo/about
        $res = sqlDAL::readSql($sql, "i", [$users_id]);
        $data = sqlDAL::fetchAssoc($res);
        sqlDAL::close($res);
        if ($res) {
            $row = $data;
            if (!empty($row)) {
                $row['device'] = self::getDeviceName($row['user_agent']);
                $row['ago'] = humanTimingAgo($row['created']);
                $row['time_ago'] = "{$row['created']} ({$row['ago']})";
                $row['type'] = ($row['status']!==logincontrol_history_status::$CONFIRMED) ? __("Failed login attempt") : __("Successfully logged in");
            }
        } else {
            $row = false;
        }
        return $row;
    }

    public static function getLastConfirmedLogin($users_id)
    {
        global $global;
        $users_id = intval($users_id);
        $sql = "SELECT * FROM " . static::getTableName() . " WHERE  users_id = ? AND status = '".logincontrol_history_status::$CONFIRMED."' " . self::ONLY_USER_DEVICES_SQL . " ORDER BY modified DESC, id DESC LIMIT 1";
        // I had to add this because the about from customize plugin was not loading on the about page http://127.0.0.1/AVideo/about
        $res = sqlDAL::readSql($sql, "i", [$users_id]);
        $data = sqlDAL::fetchAssoc($res);
        sqlDAL::close($res);
        if ($res) {
            $row = $data;
            if (!empty($row)) {
                $row['device'] = self::getDeviceName($row['user_agent']);
                $row['ago'] = humanTimingAgo($row['created']);
                $row['time_ago'] = "{$row['created']} ({$row['ago']})";
                $row['type'] = ($row['status']!==logincontrol_history_status::$CONFIRMED) ? __("Failed login attempt") : __("Successfully logged in");
            }
        } else {
            $row = false;
        }
        return $row;
    }

    public static function is2FAConfirmed($users_id, $uniqidV4)
    {
        global $global;
        $users_id = intval($users_id);
        $sql = "SELECT * FROM " . static::getTableName() . " WHERE  users_id = ? AND uniqidV4 = ? AND status = '".logincontrol_history_status::$CONFIRMED."' ORDER BY modified DESC, id DESC LIMIT 1";
        // I had to add this because the about from customize plugin was not loading on the about page http://127.0.0.1/AVideo/about
        $res = sqlDAL::readSql($sql, "is", [$users_id, $uniqidV4]);
        $data = sqlDAL::fetchAssoc($res);
        sqlDAL::close($res);
        if ($res) {
            $row = $data;
        } else {
            $row = false;
        }
        return $row;
    }

    public static function getLastLoginAttempt($users_id, $uniqidV4, $refreshCache = false)
    {
        global $global;
        $users_id = intval($users_id);
        $sql = "SELECT * FROM " . static::getTableName() . " WHERE  users_id = ? AND uniqidV4 = ? ORDER BY modified DESC, id DESC LIMIT 1";
        // I had to add this because the about from customize plugin was not loading on the about page http://127.0.0.1/AVideo/about
        // refreshCache: sqlDAL::readSql caches per request by SQL+values; a caller that just
        // inserted a matching row (e.g. LoginControl::createLog) must bypass the stale cache.
        $res = sqlDAL::readSql($sql, "is", [$users_id, $uniqidV4], $refreshCache);
        $data = sqlDAL::fetchAssoc($res);
        sqlDAL::close($res);
        if ($res) {
            $row = $data;
        } else {
            $row = false;
        }
        return $row;
    }
}

class logincontrol_history_status
{
    public static $WAITING_CONFIRMATION = 'w';
    public static $CONFIRMED = 'c';
}
