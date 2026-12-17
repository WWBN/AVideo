<?php
require_once dirname(__FILE__) . '/../../../videos/configuration.php';
require_once dirname(__FILE__) . '/../../../objects/user.php';

class VideosReported extends ObjectYPT {

    protected $id, $obs, $videos_id, $users_id, $status, $reported_users_id;

    static function getSearchFieldsNames() {
        return array();
    }

    static function getTableName() {
        return 'videos_reported';
    }

    static function getFromDbUserAndVideo($users_id, $videos_id) {
        global $global;
        if(!self::isTableInstalled()){
            _error_log("We cannot report/block users yet, you need to install the tables", AVideoLog::$ERROR);
            return array();
        }

        $sql = "SELECT * FROM " . static::getTableName() . " WHERE  users_id = ? AND videos_id = ? LIMIT 1";
        // I had to add this because the about from customize plugin was not loading on the about page http://127.0.0.1/AVideo/about
        $res = sqlDAL::readSql($sql,"ii",array($users_id, $videos_id));
        $data = sqlDAL::fetchAssoc($res);
        sqlDAL::close($res);
        if ($res) {
            $row = $data;
        } else {
            $row = false;
        }
        return $row;
    }

    static function getFromDbUserAndReportedUser($users_id, $reported_users_id) {
        global $global;
        if(!self::isTableInstalled()){
            _error_log("We cannot report/block users yet, you need to install the tables", AVideoLog::$ERROR);
            return array();
        }

        $sql = "SELECT * FROM " . static::getTableName() . " WHERE  users_id = ? AND reported_users_id = ? LIMIT 1";
        // I had to add this because the about from customize plugin was not loading on the about page http://127.0.0.1/AVideo/about
        $res = sqlDAL::readSql($sql,"ii",array($users_id, $reported_users_id));
        $data = sqlDAL::fetchAssoc($res);
        sqlDAL::close($res);
        if ($res) {
            $row = $data;
        } else {
            $row = false;
        }
        return $row;
    }

    static function getAllReportedUsersIdFromUser($users_id, $allBlocks = false) {
        global $global;

        if(!self::isTableInstalled()){
            _error_log("We cannot report/block users yet, you need to install the tables", AVideoLog::$ERROR);
            return array();
        }

        $users_id = intval($users_id);
        if(empty($users_id)){
            return array();
        }

        if(!self::isTableInstalled()){
            return array();
        }

        // Website comment lists need every block. Preserve the original query for API and video lists.
        $sql = "SELECT reported_users_id FROM " . static::getTableName() . " WHERE  users_id = ?"
             . ($allBlocks ? " AND reported_users_id IS NOT NULL" : " LIMIT 1000");

        $res = sqlDAL::readSql($sql,"i",array($users_id));
        $fullData = sqlDAL::fetchAllAssoc($res);
        sqlDAL::close($res);
        $rows = array();
        if ($res != false) {
            foreach ($fullData as $row) {
                $rows[] = $row['reported_users_id'];
            }
        } else {
            die($sql . '\nError : (' . $global['mysqli']->errno . ') ' . $global['mysqli']->error);
        }
        return $rows;
    }

    /**
     * Video reports (rows with a videos_id) for the admin listing, newest first.
     */
    static function getAllReports($limit = 500) {
        global $global;
        if(!self::isTableInstalled()){
            return array();
        }
        $limit = intval($limit);
        if ($limit <= 0) {
            $limit = 500;
        }
        $sql = "SELECT r.*, v.title AS video_title, v.status AS video_status, v.users_id AS video_users_id, "
            . " u.user AS reporter_user FROM " . static::getTableName() . " r "
            . " LEFT JOIN videos v ON v.id = r.videos_id "
            . " LEFT JOIN users u ON u.id = r.users_id "
            . " WHERE r.videos_id IS NOT NULL ORDER BY r.created DESC LIMIT ?";
        $res = sqlDAL::readSql($sql, "i", array($limit));
        $fullData = sqlDAL::fetchAllAssoc($res);
        sqlDAL::close($res);
        if ($res == false) {
            return array();
        }
        return $fullData;
    }

    function getId() {
        return $this->id;
    }

    function getObs() {
        return $this->obs;
    }

    function getVideos_id() {
        return $this->videos_id;
    }

    function getUsers_id() {
        return $this->users_id;
    }

    function setId($id) {
        $this->id = $id;
    }

    function setObs($obs) {
        $this->obs = $obs;
    }

    function setVideos_id($videos_id) {
        $this->videos_id = $videos_id;
    }

    function setUsers_id($users_id) {
        $this->users_id = $users_id;
    }

    function getStatus() {
        return $this->status;
    }

    function getReported_users_id() {
        return $this->reported_users_id;
    }

    function setStatus($status) {
        $this->status = $status;
    }

    function setReported_users_id($reported_users_id) {
        $this->reported_users_id = $reported_users_id;
    }

    function save() {
        if(empty($this->status)){
            $this->status = 'a';
        }

        $saved = parent::save();
        if($saved){
            if(!class_exists('Cache')){
                AVideoPlugin::loadPlugin('Cache');
            }
            Cache::deleteFirstPageCache();
        }
        return $saved;

    }

    public function delete() {
        $deleted = parent::delete();
        if($deleted){

            if(!class_exists('Cache')){
                AVideoPlugin::loadPlugin('Cache');
            }
            Cache::deleteFirstPageCache();
        }
        return $deleted;
    }

}
