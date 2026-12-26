<?php

require_once dirname(__FILE__) . '/../../../videos/configuration.php';
require_once dirname(__FILE__) . '/../../../objects/bootGrid.php';
require_once dirname(__FILE__) . '/../../../objects/user.php';

class LiveTransmitionHistory extends ObjectYPT
{
    static $reconnectionTimeoutInMinutes = 10;
    protected $id;
    protected $title;
    protected $description;
    protected $key;
    protected $created;
    protected $modified;
    protected $created_php_time;
    protected $modified_php_time;
    protected $users_id;
    protected $live_servers_id;
    protected $finished;
    protected $domain;
    protected $json;
    protected $max_viewers_sametime;
    protected $total_viewers;
    protected $users_id_company;

    public static function getSearchFieldsNames()
    {
        return ['title', 'description'];
    }

    public static function getTableName()
    {
        return 'live_transmitions_history';
    }

    function getUsers_id_company(): int
    {
        return intval($this->users_id_company);
    }

    function setUsers_id_company($users_id_company): void
    {
        $this->users_id_company = intval($users_id_company);
    }

    public function getId()
    {
        return $this->id;
    }

    public function getTitle()
    {
        return $this->title;
    }

    public function getDescription()
    {
        return $this->description;
    }
    /**
     * @return string
     */
    public function getKey()
    {
        return $this->key;
    }

    public function getCreated()
    {
        return $this->created;
    }

    public function getModified()
    {
        return $this->modified;
    }

    /**
     *
     * @return int
     */
    public function getUsers_id()
    {
        return $this->users_id;
    }

    public function setId($id)
    {
        $this->id = $id;
    }

    public function getFinished()
    {
        return $this->finished;
    }

    public function getJson()
    {
        return $this->json;
    }

    public function setJson($json)
    {
        $this->json = $json;
    }

    public function setTitle($title)
    {
        global $global;
        $Char = "&zwnj;";
        $title = str_replace($Char, '', $title);
        $this->title = $title;
    }

    public function setDescription($description)
    {
        global $global;
        $this->description = $description;
    }

    public function setKey($key)
    {
        $this->key = $key;
    }

    public function setCreated($created)
    {
        $this->created = $created;
    }

    public function setModified($modified)
    {
        $this->modified = $modified;
    }

    public function setUsers_id($users_id)
    {
        $this->users_id = $users_id;
    }

    public function getLive_servers_id()
    {
        return intval($this->live_servers_id);
    }

    public function getModifiedTime()
    {
        return intval($this->modified_php_time);
    }

    public function getLive_index()
    {
        if (empty($this->key)) {
            return '';
        }
        $parameters = Live::getLiveParametersFromKey($this->key);
        return $parameters['live_index'];
    }

    public function getLive_cleanKey()
    {
        if (empty($this->key)) {
            return '';
        }
        $parameters = Live::getLiveParametersFromKey($this->key);
        return $parameters['cleanKey'];
    }

    function getMax_viewers_sametime()
    {
        return intval($this->max_viewers_sametime);
    }

    function getTotal_viewers()
    {
        return intval($this->total_viewers);
    }

    function setMax_viewers_sametime($max_viewers_sametime): void
    {
        $this->max_viewers_sametime = intval($max_viewers_sametime);
    }

    function setTotal_viewers($total_viewers): void
    {
        $this->total_viewers = intval($total_viewers);
    }
    /**
     *
     * @param int $liveTransmitionHistory_id
     * @return array
     */
    public static function getApplicationObject($liveTransmitionHistory_id)
    {
        global $global;
        $_playlists_id_live = @$_REQUEST['playlists_id_live'];
        unset($_REQUEST['playlists_id_live']);
        $lth = new LiveTransmitionHistory($liveTransmitionHistory_id);

        $users_id = $lth->getUsers_id();
        $key = $lth->getKey();
        $title = $lth->getTitle();
        $live_servers_id = intval($lth->getLive_servers_id());
        $playlists_id_live = 0;

        $type = 'LiveObject';

        if (preg_match("/.*_([0-9]+)/", $key, $matches)) {
            if (!empty($matches[1])) {
                $_REQUEST['playlists_id_live'] = intval($matches[1]);
                $playlists_id_live = $_REQUEST['playlists_id_live'];
                $imgJPG = PlayLists::getImage($_REQUEST['playlists_id_live']);
                $title = PlayLists::getNameOrSerieTitle($_REQUEST['playlists_id_live']);
            }
        }

        $p = AVideoPlugin::loadPlugin("Live");
        $imgJPG = $p->getLivePosterImage($users_id, $live_servers_id, $playlists_id_live, $lth->getLive_index());
        $imgGIF = $p->getLivePosterImage($users_id, $live_servers_id, $playlists_id_live, $lth->getLive_index(), 'webp');
        $link = Live::getLinkToLiveFromUsers_idAndLiveServer($users_id, $live_servers_id, $lth->getLive_index());
        $liveUsersEnabled = AVideoPlugin::isEnabledByName("LiveUsers");
        $LiveUsersLabelLive = ($liveUsersEnabled ? getLiveUsersLabelLive($key, $live_servers_id) : '');
        $uid = "{$type}_{$liveTransmitionHistory_id}";
        $title = Live::getTitleFromKey($key, $title);
        //getLiveApplicationModelArray($users_id, $title, $link, $imgJPG, $imgGIF, $type, $LiveUsersLabelLive='', $uid ='', $callback='', $startsOnDate='', $class='')

        $array = array(
            'users_id' => $users_id,
            'title' => $title,
            'link' => $link,
            'imgJPG' => $imgJPG,
            'imgGIF' => $imgGIF,
            'type' => $type,
            'LiveUsersLabelLive' => $LiveUsersLabelLive,
            'uid' => $uid,
            'callback' => '',
            'startsOnDate' => '',
            'class' => "live_{$key}",
            'description' => $lth->getDescription()
        );

        $obj = Live::getLiveApplicationModelArray($array);
        $obj['key'] = $key;
        $obj['live_servers_id'] = $live_servers_id;
        $obj['live_transmitions_history_id'] = $liveTransmitionHistory_id;
        $obj['isPrivate'] = self::isPrivate($liveTransmitionHistory_id);
        $obj['isPasswordProtected'] = self::isPasswordProtected($liveTransmitionHistory_id);
        $obj['isRebroadcast'] = self::isRebroadcast($liveTransmitionHistory_id);
        $obj['method'] = 'LiveTransmitionHistory::getApplicationObject';
        $_REQUEST['playlists_id_live'] = $_playlists_id_live;
        return $obj;
    }

    public static function isPrivate($liveTransmitionHistory_id)
    {
        $lth = new LiveTransmitionHistory($liveTransmitionHistory_id);
        $key = $lth->getKey();
        if (!empty($key)) {
            $lt = LiveTransmition::getFromKey($key);
            if(AVideoPlugin::isEnabledByName('VideoPlaylistScheduler')){
                if(VideoPlaylistScheduler::keyIsAPlaylistScheduler($key)){
                    if(VideoPlaylistScheduler::keyIsAHidden($key)){
                        return true;
                    }
                }
            }
            if (empty($lt['public'])) {
                return true;
            }
        }
        return false;
    }

    public static function isRebroadcast($liveTransmitionHistory_id)
    {
        $lth = new LiveTransmitionHistory($liveTransmitionHistory_id);
        $key = $lth->getKey();
        if (!empty($key)) {
            return Live::isRebroadcast($key);
        }
        return false;
    }

    public static function isPasswordProtected($liveTransmitionHistory_id)
    {
        $lth = new LiveTransmitionHistory($liveTransmitionHistory_id);
        $key = $lth->getKey();
        if (!empty($key)) {
            return Live::isPasswordProtected($key);
        }
        return false;
    }

    /** For socket broadcasts: never lists what only the logged user of this request may see. */
    public static function getStatsAndAddApplication($liveTransmitionHistory_id)
    {
        $stats = getStatsNotifications(false, false);
        $lth = new LiveTransmitionHistory($liveTransmitionHistory_id);
        /**
         * @var string $key
         */
        $key = $lth->getKey();
        $server = $lth->getLive_servers_id();
        foreach (['applications', 'hidden_applications'] as $list) {
            foreach ($stats[$list] ?? [] as $value) {
                $value = object_to_array($value);
                if (!empty($value['key']) && self::getCleankeyName($value['key']) === $key
                    && intval($value['live_servers_id'] ?? $server) === $server) {
                    return $stats;
                }
            }
        }
        $application = self::getApplicationObject($liveTransmitionHistory_id);
        if (!empty($application['isPrivate'])) {
            $stats['hidden_applications'][] = $application;
        } else {
            $stats['applications'][] = $application;
            $stats['countLiveStream']++;
        }

        $cacheName = LiveCacheHandler::$cacheTypeNotificationSuffix;
        $cacheHandler = new LiveCacheHandler();
        $cacheHandler->setSuffix($cacheName);
        $cacheHandler->setCache($stats);
        return $stats;
    }

    public static function getCleankeyName($key)
    {
        $parts = explode("_", $key);
        if (!empty($parts[1])) {
            $adaptive = ['hi', 'low', 'mid'];
            if (in_array($parts[1], $adaptive)) {
                return $parts[0];
            }
        }
        return $key;
    }

    /** For socket broadcasts, see getStatsAndAddApplication(). */
    public static function getStatsAndRemoveApplication($liveTransmitionHistory_id)
    {
        $stats = getStatsNotifications(false, false);
        $lth = new LiveTransmitionHistory($liveTransmitionHistory_id);

        $key = $lth->getKey();
        $server = $lth->getLive_servers_id();
        foreach (['applications', 'hidden_applications'] as $list) {
            foreach ($stats[$list] ?? [] as $k => $value) {
                $value = object_to_array($value);
                if (($value['key'] ?? '') === $key && intval($value['live_servers_id'] ?? $server) === $server) {
                    unset($stats[$list][$k]);
                }
            }
        }
        $stats['countLiveStream'] = count($stats['applications']);

        $cacheName = LiveCacheHandler::$cacheTypeNotificationSuffix;
        $cacheHandler = new LiveCacheHandler();
        $cacheHandler->setSuffix($cacheName);
        $cacheHandler->setCache($stats);

        return $stats;
    }

    public function setLive_servers_id($live_servers_id)
    {
        $this->live_servers_id = intval($live_servers_id);
    }

    /** Save a heartbeat audience sample without overwriting a larger concurrent sample. */
    public static function recordAudienceSample($historyId, $secondsInactive = 60)
    {
        $historyId = (int) $historyId;
        if ($historyId <= 0) {
            return false;
        }
        $secondsInactive = max(10, min(600, (int) $secondsInactive));
        $session = "CASE WHEN session_id IS NULL OR session_id = '' THEN CONCAT('row:', id) ELSE CONCAT('session:', session_id) END";
        $sql = "UPDATE live_transmitions_history h JOIN (
                    SELECT COUNT(DISTINCT {$session}) AS total,
                        COUNT(DISTINCT CASE WHEN modified >= NOW() - INTERVAL ? SECOND THEN {$session} END) AS online
                    FROM live_transmition_history_log WHERE live_transmitions_history_id = ?
                ) audience
                SET h.max_viewers_sametime = GREATEST(COALESCE(h.max_viewers_sametime, 0), audience.online),
                    h.total_viewers = GREATEST(COALESCE(h.total_viewers, 0), audience.total)
                WHERE h.id = ? AND h.finished IS NULL";
        return sqlDAL::writeSql($sql, 'iii', [$secondsInactive, $historyId, $historyId]);
    }

    public static function getAllFromUser($users_id = 0, $onlyWithViewers = false, $onlyActive = false, $limit = 0, $reportOrder = '')
    {
        global $global;
        $users_id = intval($users_id);
        $sql = "SELECT *, "
            . " (SELECT COUNT(DISTINCT CASE WHEN session_id IS NULL OR session_id = '' THEN CONCAT('row:', id) ELSE CONCAT('session:', session_id) END) FROM live_transmition_history_log WHERE live_transmitions_history_id=lth.id ) as total_viewers_from_history "
            . " FROM  " . static::getTableName() . " lth "
            . " WHERE 1=1 AND title NOT LIKE 'Restream test%'";

        if (!empty($users_id)) {
            $sql .= " AND (users_id = $users_id OR users_id_company = $users_id)  ";
        }
        if (!empty($onlyActive)) {
            $sql .= " AND (finished IS NULL) ";
        }

        if ($onlyWithViewers) {
            $sql .= " AND (total_viewers>0 OR (SELECT count(id) FROM  live_transmition_history_log WHERE live_transmitions_history_id=lth.id )>0) ";
        }
        $limit = intval($limit);
        $reportOrders = [
            'recent' => 'lth.created DESC, lth.id DESC',
            'views' => 'CASE WHEN lth.total_viewers > 0 THEN lth.total_viewers ELSE total_viewers_from_history END DESC, lth.id DESC',
            'peak' => 'lth.max_viewers_sametime DESC, lth.id DESC'
        ];
        if (isset($reportOrders[$reportOrder])) {
            // Reports use a fixed, validated order before LIMIT, independent of page request filters.
            $limit = max(1, min(100, $limit));
            $sql .= ' ORDER BY ' . $reportOrders[$reportOrder] . " LIMIT {$limit}";
        } elseif (!empty($limit)) {
            $sql .= "ORDER BY
            CASE
                WHEN finished IS NULL THEN 0
                ELSE 1
            END,
            modified DESC
            LIMIT {$limit}";
        } else {
            $sql .= self::getSqlFromPost();
        }
        //echo $sql;exit;
        $res = sqlDAL::readSql($sql);
        $fullData = sqlDAL::fetchAllAssoc($res);
        sqlDAL::close($res);
        $rows = [];
        if ($res != false) {
            foreach ($fullData as $row) {
                $row['activeStatus'] = empty($row['finished']) ? __('Active') : __('Inactive');
                if (empty($row['total_viewers'])) {
                    $row['total_viewers'] = $row['total_viewers_from_history'];
                }
                $rows[] = $row;
            }
        } else {
            ////die($sql . '\nError : (' . $global['mysqli']->errno . ') ' . $global['mysqli']->error);
        }
        return $rows;
    }

    public static function getAllActiveFromUser($users_id = 0)
    {
        return self::getAllFromUser($users_id, false, true);
    }

    public static function isLive($key, $live_servers_id = 0)
    {
        global $global, $lthIsLive;
        if(empty($lthIsLive)){
            $lthIsLive = array();
        }
        $index = "$key, $live_servers_id";

        if(isset($lthIsLive[$index])){
            return $lthIsLive[$index];
        }
        $row = self::getActiveLiveFromUser(0, $live_servers_id, $key);
        //var_dump($key, $row);exit;
        if (empty($row)) {
            $lthIsLive[$index] = false;
            return false;
        }
        $lthIsLive[$index] = self::getApplicationObject($row['id']);
        return $lthIsLive[$index];
    }

    public static function getLatest($key = '', $live_servers_id = null, $active = false, $users_id = 0, $categories_id = 0)
    {
        global $global, $getLatestSQL;

        // Security: use parameterized placeholders for all user-supplied values.
        $formats = '';
        $values = [];

        $sql = "SELECT
            lth.*,
            TIMESTAMPDIFF(SECOND, lth.modified, NOW()) AS seconds_since_modified,
            TIMESTAMPDIFF(SECOND, lth.finished, NOW()) AS seconds_since_finished,
            lt.id as live_transmitions_id,
            lt.categories_id
        FROM live_transmitions_history lth
        LEFT JOIN live_transmitions lt ON lth.users_id = lt.users_id
        WHERE 1=1 ";
        if (!empty($key)) {
            $sql .= " AND lth.`key` LIKE ? ";
            $formats .= 's';
            $values[] = $key . '%';
        }
        if (isset($live_servers_id)) {
            $sql .= " AND (lth.live_servers_id = " . intval($live_servers_id);

            if (empty($live_servers_id)) {
                $sql .= " OR lth.live_servers_id IS NULL ";
            }
            $sql .= " )";
        }
        if (!empty($users_id)) {
            $sql .= " AND (lth.users_id = " . intval($users_id) . " )";
        }
        if (!empty($categories_id)) {
            $sql .= " AND (lt.categories_id = " . intval($categories_id) . " )";
        }
        if (!empty($active)) {
            if (is_int($active)) {
                $sql .= " AND ((lth.modified_php_time >= " . strtotime("-{$active} minutes") . ") OR  (lth.modified >= DATE_SUB(NOW(), INTERVAL $active MINUTE) OR lth.finished IS NULL))";
            } else {
                $sql .= " AND finished IS NULL ";
            }
        }
        // ORDER BY also uses $key — bind it as a parameter to prevent injection.
        $sql .= " ORDER BY (CAST(lth.`key` AS BINARY) = ?) DESC, lth.created DESC, lth.id DESC LIMIT 1";
        $formats .= 's';
        $values[] = (string) $key;

        $getLatestSQL = $sql;
        //var_dump($sql, $key);exit;
        $res = sqlDAL::readSql($sql, $formats, $values);
        $data = sqlDAL::fetchAssoc($res);
        sqlDAL::close($res);
        //var_dump($sql, $data);exit;
        //_error_log($data);
        if (!empty($data)) {
            $row = $data;
        } else {
            if (is_int($active)) {
                _error_log("LiveTransmitionHistory::getLatest not found ($key, $live_servers_id, $active, $users_id, $categories_id) " . $sql);
            }
            $row = false;
        }
        return $row;
    }

    public static function finish($key)
    {
        $row = self::getLatest($key);
        if (empty($row) || empty($row['id']) || $row['key'] !== $key || !empty($row['finished'])) {
            return false;
        }

        return self::finishFromTransmitionHistoryId($row['id']);
    }

    // The callback or listing can race another request (including a reconnect that reuses this id).
    // sqlDAL returns true even for zero matches. LAST_INSERT_ID returns this id only to the winning writer.
    public static function changeStatusIfCurrent($row, $isLive, $fromCallback = false)
    {
        $id = intval($row['id'] ?? 0);
        if (!$id || isBot(false) || empty($row['finished']) === $isLive) {
            return false;
        }
        $sql = "UPDATE " . static::getTableName() . " SET id = LAST_INSERT_ID(id), finished = "
            . ($isLive ? "NULL, modified = NOW()" : "NOW()")
            . " WHERE id = ? AND finished <=> ? AND BINARY json <=> ? ";
        $values = [$id, $row['finished'] ?? null, $row['json'] ?? null];
        $formats = 'iss';
        if (!$fromCallback) {
            $sql .= " AND modified <=> ? ";
            $values[] = $row['modified'] ?? null;
            $formats .= 's';
        }
        $result = sqlDAL::writeSql($sql, $formats, $values);
        _mysql_commit();
        return $result !== true && intval($result) === $id;
    }

    public static function finishFromTransmitionHistoryId($live_transmitions_history_id)
    {
        if (isBot(false)) {
            return false;
        }
        global $global;
        //var_dump(debug_backtrace());exit;
        $live_transmitions_history_id = intval($live_transmitions_history_id);
        if (empty($live_transmitions_history_id)) {
            return false;
        }
        _error_log(debug_backtrace());
        $sql = "UPDATE " . static::getTableName() . " SET finished = now() WHERE id = {$live_transmitions_history_id} ";

        $insert_row = sqlDAL::writeSql($sql);
        _error_log("LiveTransmitionHistory::finishFromTransmitionHistoryId: live_transmitions_history_id=$live_transmitions_history_id users_id=" .  User::getId() . ' IP=' . getRealIpAddr() . ' ' . ($_SERVER['HTTP_USER_AGENT'] ?? '') . ' ' . json_encode(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)));

        _mysql_commit();

        Live::unfinishAllFromStats();
        return $insert_row;
    }


    public static function updateModifiedTime($live_transmitions_history_id)
    {
        global $global;
        $live_transmitions_history_id = intval($live_transmitions_history_id);
        if (empty($live_transmitions_history_id)) {
            return false;
        }
        //_error_log('updateModifiedTime: ' . json_encode(debug_backtrace()));
        $sql = "UPDATE " . static::getTableName() . " SET modified = now() WHERE id = {$live_transmitions_history_id} ";

        $insert_row = sqlDAL::writeSql($sql);
        _mysql_commit();

        //Live::unfinishAllFromStats();
        return $insert_row;
    }

    public static function unfinishFromTransmitionHistoryId($live_transmitions_history_id)
    {
        if (isBot(false)) {
            //_error_log("LiveTransmitionHistory::unfinishFromTransmitionHistoryId: isBot ");
            return false;
        }
        global $global, $unfinishFromTransmitionHistoryIdSQL;
        $live_transmitions_history_id = intval($live_transmitions_history_id);
        if (empty($live_transmitions_history_id)) {
            _error_log("LiveTransmitionHistory::unfinishFromTransmitionHistoryId: empty live_transmitions_history_id " . json_encode(debug_backtrace()));
            return false;
        }
        $sql = "UPDATE " . static::getTableName() . " SET finished = NULL WHERE id = {$live_transmitions_history_id} ";
        $unfinishFromTransmitionHistoryIdSQL = $sql;
        $insert_row = sqlDAL::writeSql($sql);
        _mysql_commit();
        return $insert_row;
    }

    public static function finishALL($olderThan = '')
    {
        if (isBot(false)) {
            return false;
        }
        $sql = "UPDATE " . static::getTableName() . " SET finished = now() WHERE finished IS NULL ";

        if (!empty($olderThan)) {
            $sql .= " modified < " . date('Y-m-d H:i:s', strtotime($olderThan));
        }

        $insert_row = sqlDAL::writeSql($sql);
        _error_log("LiveTransmitionHistory::finishALL: olderThan=$olderThan " . json_encode(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)));

        return $insert_row;
    }

    public static function deleteALL()
    {
        $sql = "DELETE FROM live_transmition_history_log WHERE id > 0 ";

        $insert_row = sqlDAL::writeSql($sql);

        $sql = "DELETE FROM live_transmitions_history WHERE id > 0 ";

        $insert_row = sqlDAL::writeSql($sql);

        return $insert_row;
    }

    public static function finishALLOffline()
    {
        $rows = self::getActiveLives();
        $modified = array();
        $keysChecked = array();
        foreach ($rows as $value) {
            if (in_array($value['key'], $keysChecked)) {
                _error_log("LiveTransmitionHistory::finishALLOffline the key {$value['key']} is in another history record and will be finished ");
                self::finishFromTransmitionHistoryId($value['id']);
                $modified[] = $value['id'];
                continue;
            }
            $keysChecked[] = $value['key'];
            $m3u8 = Live::getM3U8File($value['key'], true, true);
            $isURL200 = isValidM3U8Link($m3u8, true);
            if (empty($isURL200)) {
                _error_log('LiveTransmitionHistory::finishALLOffline will be finished ' . $m3u8);
                self::finishFromTransmitionHistoryId($value['id']);
                $modified[] = $value['id'];
            } else {
                _error_log('LiveTransmitionHistory::finishALLOffline still online ' . $m3u8);
            }
        }
        if (!empty($modified)) {
            deleteStatsNotifications(true);
        }
        return $modified;
    }

    public static function getLatestFromUser($users_id)
    {
        $rows = self::getLastsLiveHistoriesFromUser($users_id, 1);
        return @$rows[0];
    }

    public static function getLatestFromKey($key, $strict = false)
    {
        global $global, $_getLatestFromKey;
        if (!self::isTableInstalled(static::getTableName())) {
            _error_log("Save error, table " . static::getTableName() . " does not exists", AVideoLog::$ERROR);
            return false;
        }

        $sql = "SELECT * FROM " . static::getTableName() . " WHERE ";

        // Security: parameterized query to prevent SQL injection via stream key.
        if(!$strict){
            $parts = Live::getLiveParametersFromKey($key);
            $key = $parts['cleanKey'];
            $sql .= " `key` LIKE ? ";
            $bindFormats = 's';
            $bindValues = [$key . '%'];
        }else{
            $sql .= " CAST(`key` AS BINARY) = ? ";
            $bindFormats = 's';
            $bindValues = [$key];
        }

        $sql .= " ORDER BY modified DESC, id DESC LIMIT 1";

        $_getLatestFromKey = $sql;
        //var_dump($sql);exit;
        $res = sqlDAL::readSql($sql, $bindFormats, $bindValues);
        $data = sqlDAL::fetchAssoc($res);
        sqlDAL::close($res);
        if ($res) {
            $row = $data;
        } else {
            $row = false;
        }
        return $row;
    }

    public static function getLatestIndexFromKey($key)
    {
        $row = self::getLatestFromKey($key);
        return Live::getLiveIndexFromKey(@$row['key']);
    }

    public static function getLastsLiveHistoriesFromUser($users_id, $count = 10, $finishedOnly = false)
    {
        global $global;
        if(empty($users_id)){
            return false;
        }
        $sql = "SELECT * FROM " . static::getTableName() . " WHERE  `users_id` = ? ";
        if ($finishedOnly) {
            $sql .= " AND finished IS NOT NULL ";
        }
        $sql .= " ORDER BY created DESC LIMIT ?";

        $res = sqlDAL::readSql($sql, "ii", [$users_id, $count]);
        $fullData = sqlDAL::fetchAllAssoc($res);
        sqlDAL::close($res);
        $rows = [];
        if ($res != false) {
            foreach ($fullData as $row) {
                $log = LiveTransmitionHistoryLog::getAllFromHistory($row['id']);
                $row['totalUsers'] = count($log);
                $rows[] = $row;
            }
        } else {
            //die($sql . '\nError : (' . $global['mysqli']->errno . ') ' . $global['mysqli']->error);
        }
        return $rows;
    }

    public static function getActiveLives($live_servers_id = '', $checkLive = true, $users_id = 0, $categories_id = 0)
    {
        global $global;
        if (!self::isTableInstalled(static::getTableName())) {
            _error_log("Save error, table " . static::getTableName() . " does not exists", AVideoLog::$ERROR);
            return false;
        }
        $sql = "SELECT lth.*, lt.id as live_transmitions_id, lt.categories_id, "
            . " TIMESTAMPDIFF(SECOND, lth.modified, NOW()) AS seconds_since_modified ";
        $sql .= " FROM " . static::getTableName() . " lth ";
        $sql .= " LEFT JOIN live_transmitions lt ON lth.users_id = lt.users_id ";
        $sql .= " WHERE lth.finished IS NULL ";

        $formats = "";
        $values = [];

        if(!empty($users_id)){
            $sql .= ' AND lth.`users_id` = ? ';
            $formats .= "i";
            $values[] = $users_id;
        }

        if (!empty($categories_id)) {
            $sql .= ' AND (lt.`categories_id` = ? OR lt.`categories_id` IN (SELECT id FROM categories WHERE parentId = ?)) ';
            $formats .= "ii";
            $values[] = $categories_id;
            $values[] = $categories_id;
        }

        if (strtolower((string) $live_servers_id) == 'null') {
            $sql .= ' AND lth.`live_servers_id` IS NULL ';
        } else if (!empty($live_servers_id)) {
            $sql .= ' AND lth.`live_servers_id` = ? ';
            $formats .= "i";
            $values[] = $live_servers_id;
        }

        $sql .= " ORDER BY lth.created DESC";
        $res = sqlDAL::readSql($sql, $formats, $values);
        $fullData = sqlDAL::fetchAllAssoc($res);
        sqlDAL::close($res);
        if (empty($checkLive)) {
            return $fullData;
        }
        $rows = [];
        if ($res != false) {
            $total = count($fullData);
            foreach ($fullData as $row) {
                if ($total < 10 && ($row['seconds_since_modified'] ?? 0) > 3600) {
                    // a published stream whose playlist does not answer right now is still on the live server
                    if (Live::canFinishHistoryRowFromStats($row) && Live::reconcileHistoryRow($row, false)) {
                        continue;
                    }
                }
                $log = LiveTransmitionHistoryLog::getAllFromHistory($row['id']);
                $row['totalUsers'] = count($log);
                $rows[] = $row;
            }
        } else {
            //die($sql . '\nError : (' . $global['mysqli']->errno . ') ' . $global['mysqli']->error);
        }
        return $rows;
    }

    /**
     * Latest history row of exactly this stream key on this live server (0 = default server), with the seconds since
     * its last save and since its end, measured by the database clock (the same one that wrote them).
     *
     * @return array|false|null Row, missing row, or failed read.
     */
    public static function getLatestFromKeyAndServer($key, $live_servers_id = 0)
    {
        if (empty($key) || !is_string($key)) {
            return false;
        }
        $sql = "SELECT *, TIMESTAMPDIFF(SECOND, modified, NOW()) AS seconds_since_modified, "
            . " TIMESTAMPDIFF(SECOND, finished, NOW()) AS seconds_since_finished "
            . " FROM " . static::getTableName() . " WHERE CAST(`key` AS BINARY) = ? ";
        $formats = 's';
        $values = [$key];
        $live_servers_id = intval($live_servers_id);
        if (empty($live_servers_id)) {
            $sql .= " AND (live_servers_id IS NULL OR live_servers_id = 0) ";
        } else {
            $sql .= " AND live_servers_id = ? ";
            $formats .= 'i';
            $values[] = $live_servers_id;
        }
        $sql .= " ORDER BY created DESC, id DESC LIMIT 1";
        $res = sqlDAL::readSql($sql, $formats, $values, true);
        if (!$res) {
            return null;
        }
        $row = sqlDAL::fetchAssoc($res);
        sqlDAL::close($res);
        return empty($row) ? false : $row;
    }

    /**
     * Connection that publishes this transmission (nginx-rtmp "clientid" of on_publish), kept in the json column, so a
     * late on_publish_done of an earlier connection of the same key can be told apart (the reconnection reuses the row).
     */
    public function setPublisherClientId($clientid)
    {
        $clientid = self::normalizePublisherClientId($clientid);
        if ($clientid === '') {
            return false;
        }
        $json = json_decode((string) $this->json, true);
        if (!is_array($json)) {
            $json = [];
        }
        $json['publisher_clientid'] = $clientid;
        $this->json = json_encode($json);
        return true;
    }

    private function clearPublisherClientId()
    {
        $json = json_decode((string) $this->json, true);
        if (isset($json['publisher_clientid'])) {
            unset($json['publisher_clientid']);
            $this->json = json_encode((object) $json);
        }
    }

    public static function normalizePublisherClientId($clientid)
    {
        if (!is_scalar($clientid)) {
            return '';
        }
        return substr(preg_replace('/[^0-9a-z_-]/i', '', (string) $clientid), 0, 64);
    }

    public static function getPublisherClientIdFromJson($json)
    {
        $json = json_decode((string) $json, true);
        if (!is_array($json) || !isset($json['publisher_clientid'])) {
            return '';
        }
        return self::normalizePublisherClientId($json['publisher_clientid']);
    }

    /**
     * True when on_publish_done comes from another connection than the one that published the transmission last.
     * Unknown on either side (old rows, servers that send no clientid) is never "another connection".
     */
    public static function isPublishDoneFromAnotherConnection($json, $clientid)
    {
        $clientid = self::normalizePublisherClientId($clientid);
        $publisher = self::getPublisherClientIdFromJson($json);
        return $clientid !== '' && $publisher !== '' && $clientid !== $publisher;
    }

    public static function getActiveLiveFromUser($users_id, $live_servers_id = '', $key = '', $count = 1)
    {
        global $global;
        $sql = "SELECT *, TIMESTAMPDIFF(SECOND, modified, NOW()) AS seconds_since_modified FROM " . static::getTableName() . " WHERE finished IS NULL ";

        $formats = "";
        $values = [];

        if (!empty($users_id)) {
            $sql .= ' AND `users_id` = ? ';
            $formats .= "i";
            $values[] = $users_id;
        }
        if (!isset($live_servers_id) || strtolower($live_servers_id) == 'null') {
            $sql .= ' AND `live_servers_id` IS NULL ';
        } else if (!empty($live_servers_id)) {
            $sql .= ' AND `live_servers_id` = ? ';
            $formats .= "i";
            $values[] = $live_servers_id;
        }
        if (!empty($key)) {
            $sql .= ' AND CAST(`key` AS BINARY) = ? ';
            $formats .= "s";
            $values[] = $key;
        }

        $sql .= " ORDER BY created DESC LIMIT {$count}";
        //echo $sql;var_dump($values);exit;
        $res = sqlDAL::readSql($sql, $formats, $values);
        if ($count == 1) {
            $data = sqlDAL::fetchAssoc($res);
            sqlDAL::close($res);
            if ($res) {
                $row = $data;
            } else {
                $row = false;
            }
            if (empty($row)) {
                //_error_log('LiveTransmitionHistory::getActiveLiveFromUser: ' . $sql . " formats=$formats ".json_encode($values));
            }
            return $row;
        } else {
            $fullData = sqlDAL::fetchAllAssoc($res);
            sqlDAL::close($res);
            $rows = [];
            if ($res != false) {
                $total = count($fullData);
                foreach ($fullData as $row) {
                    if ($total < 10 && ($row['seconds_since_modified'] ?? 0) > 3600) {
                        // a published stream whose playlist does not answer right now is still on the live server
                        if (Live::canFinishHistoryRowFromStats($row) && Live::reconcileHistoryRow($row, false)) {
                            continue;
                        }
                    }
                    $log = LiveTransmitionHistoryLog::getAllFromHistory($row['id']);
                    $row['totalUsers'] = count($log);
                    $rows[] = $row;
                }
            } else {
                //die($sql . '\nError : (' . $global['mysqli']->errno . ') ' . $global['mysqli']->error);
            }
            return $rows;
        }
    }

    public function save()
    {
        return $this->saveIfStillMissing(null);
    }

    // Serialize the lookup and insert with on_publish. Two simultaneous listings may both have
    // seen a missing row. A reconciliation must also leave a newer callback's row untouched.
    public function saveIfStillMissing($previousId)
    {
        global $mysqlDatabase;
        if (!empty($this->id)) {
            return $this->saveHistory();
        }
        $lock = 'live_history_' . sha1($mysqlDatabase . ':' . intval($this->live_servers_id) . ':' . $this->key);
        $res = sqlDAL::readSql("SELECT GET_LOCK(?, 5) AS acquired", 's', [$lock], true);
        if (!$res) {
            return false;
        }
        $result = sqlDAL::fetchAssoc($res);
        sqlDAL::close($res);
        if (empty($result['acquired'])) {
            _error_log('Live history: could not acquire stream lock', AVideoLog::$WARNING);
            return false;
        }
        try {
            _mysql_commit();
            $row = self::getLatestFromKeyAndServer($this->key, $this->live_servers_id);
            if ($row === null) {
                return false;
            }
            $reuse = $row && (empty($row['finished']) || (is_numeric($row['seconds_since_finished'])
                && $row['seconds_since_finished'] <= self::$reconnectionTimeoutInMinutes * 60));
            if ($previousId !== null && ($reuse || intval($row['id'] ?? 0) !== intval($previousId))) {
                return false;
            }
            return $this->saveHistory($reuse ? $row : false);
        } finally {
            $res = sqlDAL::readSql("SELECT RELEASE_LOCK(?)", 's', [$lock], true);
            if ($res) {
                sqlDAL::close($res);
            }
        }
    }

    private function saveHistory($activeLive = false)
    {
        global $global, $LiveTransmitionHistorySaved;
        if(empty($LiveTransmitionHistorySaved)){
            $LiveTransmitionHistorySaved = 0;
        }
        $LiveTransmitionHistorySaved++;
        //_error_log("LiveTransmitionHistory::save: ". json_encode(debug_backtrace()));
        _mysql_commit();
        if ($activeLive) {
            $publisher = self::getPublisherClientIdFromJson($this->json);
            foreach ($activeLive as $key => $value) {
                if (property_exists($this, $key) && empty($this->$key) && !($key === 'title' && $this->title === '0')) {
                    $this->$key = $value;
                }
            }
            $this->json = $activeLive['json'];
            if ($publisher !== '') {
                $this->setPublisherClientId($publisher);
            } else {
                $this->clearPublisherClientId();
            }
            $this->finished = null;
        }
        if (empty($this->live_servers_id)) {
            $this->live_servers_id = 'NULL';
        }
        if (empty($this->finished)) {
            $this->finished = 'NULL';
        }
        if (empty($this->users_id_company)) {
            $this->users_id_company = 'NULL';
        }

        $latest = self::getLatestFromKey($this->key);
        if(!empty($latest) && $latest['users_id'] != $this->users_id){
            _error_log("LiveTransmitionHistory::save: ERROR this key is for user {$latest['users_id']} ($this->users_id, $this->live_servers_id, $this->key) users_id=".User::getId().' IP='.getRealIpAddr().' ' . json_encode(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)));
            $latest = self::getLatestFromUser($this->users_id);
            if(empty($latest)){
                _error_log("LiveTransmitionHistory::save: ERROR again, no latest key found");
                $this->key = _uniqid(); // SECURITY: CSPRNG value, not clock-based uniqid()
            }else{
                $this->key = $latest['key'];
            }
        }

        $this->max_viewers_sametime = intval($this->max_viewers_sametime);
        $this->total_viewers = intval($this->total_viewers);

        $id = parent::save();
        _error_log("LiveTransmitionHistory::save: id=$id ($this->users_id, $this->live_servers_id, $this->key) users_id=".User::getId().' IP='.getRealIpAddr().' ' . json_encode(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)));
        _mysql_commit();
        if($LiveTransmitionHistorySaved==1){ // clear only once per session
            $cacheHandler = new LiveCacheHandler();
            $cacheHandler->deleteCache();
        }
        return $id;
    }

    public static function deleteAllFromLiveServer($live_servers_id)
    {
        global $global;
        $live_servers_id = intval($live_servers_id);
        if (!empty($live_servers_id)) {
            global $global;
            $sql = "SELECT id FROM  " . static::getTableName() . " WHERE live_servers_id = ? ";

            $sql .= self::getSqlFromPost();
            $res = sqlDAL::readSql($sql, "i", [$live_servers_id]);
            $fullData = sqlDAL::fetchAllAssoc($res);
            sqlDAL::close($res);
            $rows = [];
            if ($res != false) {
                foreach ($fullData as $row) {
                    $lt = new LiveTransmitionHistory($row['id']);
                    $lt->delete();
                }
            }
        }
    }

    public function delete()
    {
        if (!empty($this->id)) {
            LiveTransmitionHistoryLog::deleteAllFromHistory($this->id);
        }
        return parent::delete();
    }

    public static function getLinkToLive($live_transmitions_history_id)
    {
        if (empty($live_transmitions_history_id)) {
            return false;
        }

        $lt = new LiveTransmitionHistory($live_transmitions_history_id);
        if (empty($lt->getUsers_id())) {
            return false;
        }
        return Live::getLinkToLiveFromUsers_idAndLiveServer($lt->getUsers_id(), $lt->getLive_servers_id(), $lt->getLive_index());
    }

    /**
     * True when the user owns this transmission or is its company account, the same scope as
     * getAllActiveFromUser() (the lives listed on the restream panel).
     */
    static function isFromUserOrCompany($live_transmitions_history_id, $users_id)
    {
        $users_id = intval($users_id);
        if (empty($users_id) || empty($live_transmitions_history_id)) {
            return false;
        }
        $lt = new LiveTransmitionHistory($live_transmitions_history_id);
        return intval($lt->getUsers_id()) === $users_id || $lt->getUsers_id_company() === $users_id;
    }

    static function getUsers_idOrCompany($live_transmitions_history_id)
    {
        $lt = new LiveTransmitionHistory($live_transmitions_history_id);
        $users_id = $lt->getUsers_id();
        if (!empty($lt->getUsers_id_company())) {
            $users_id = $lt->getUsers_id_company();
        }
        return $users_id;
    }
}
