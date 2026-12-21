<?php

/**
 * Videos manager (view/managerVideos_body.php): the "More options" actions a person pinned to the row actions.
 * Stored per account as a short ordered list of action keys (the data-manager-action attribute of the action
 * element, e.g. "core.thumbnail" or "SubtitleSwitcher.upload") in users_blob, under a type fixed here. The list only
 * changes the presentation: a key never grants anything, and each row only shows the actions it already has.
 *
 * users_blob has no unique (users_id, type) key and User::saveBlob() reads before inserting, so changes go through
 * update(), which serializes them per account with a named lock and applies the operation to the stored list
 * (another browser's change made in the meantime is kept).
 */
class VideoManagerPinnedActions
{
    const BLOB_TYPE = 'videosManagerPinnedActions';
    const MAX_ACTIONS = 3;
    const MAX_KEY_LENGTH = 64;
    // "<owner>.<action>": the owner is "core" or the plugin name, the action a short identifier of that owner.
    const KEY_PATTERN = '/^[A-Za-z][A-Za-z0-9_]{0,39}\.[A-Za-z0-9][A-Za-z0-9_.-]{0,39}$/D';
    const OPERATION_PIN = 'pin';
    const OPERATION_UNPIN = 'unpin';
    const OPERATION_RESTORE = 'restore';
    const LOCK_TIMEOUT_SECONDS = 5;
    const STORAGE_VERSION = 1;

    public static function isValidKey($key)
    {
        return is_string($key) && strlen($key) <= self::MAX_KEY_LENGTH && preg_match(self::KEY_PATTERN, $key) === 1;
    }

    /** Valid, unique keys in their order, at most MAX_ACTIONS; anything else is dropped. */
    public static function normalize($actions)
    {
        $list = [];
        if (!is_array($actions)) {
            return $list;
        }
        foreach ($actions as $key) {
            if (count($list) >= self::MAX_ACTIONS) {
                break;
            }
            if (self::isValidKey($key) && !in_array($key, $list, true)) {
                $list[] = $key;
            }
        }
        return $list;
    }

    public static function decode($blob)
    {
        if (!is_string($blob) || $blob === '') {
            return [];
        }
        $data = json_decode($blob, true);
        if (!is_array($data) || !isset($data['actions'])) {
            return [];
        }
        return self::normalize($data['actions']);
    }

    public static function encode($actions)
    {
        return json_encode(['v' => self::STORAGE_VERSION, 'actions' => self::normalize($actions)]);
    }

    /** The saved list, or the default (empty) when there is none or it cannot be read: reading never blocks the list. */
    public static function get($users_id)
    {
        $users_id = intval($users_id);
        if ($users_id <= 0) {
            return [];
        }
        try {
            $rows = self::readRows($users_id);
            return empty($rows) ? [] : self::decode($rows[0]['blob']);
        } catch (\Throwable $th) {
            _error_log('VideoManagerPinnedActions::get ' . $th->getMessage(), AVideoLog::$ERROR);
            return [];
        }
    }

    /**
     * Applies one operation to the stored list of $users_id and returns
     * ['error' => bool, 'msg' => string, 'actions' => saved list, 'limitReached' => bool].
     */
    public static function update($users_id, $operation, $key = '')
    {
        $response = ['error' => true, 'msg' => __('Your pinned actions could not be saved. Please try again.'), 'actions' => [], 'limitReached' => false];
        $users_id = intval($users_id);
        if ($users_id <= 0) {
            return $response;
        }
        if (!in_array($operation, [self::OPERATION_PIN, self::OPERATION_UNPIN, self::OPERATION_RESTORE], true)) {
            $response['msg'] = __('Invalid request');
            return $response;
        }
        if ($operation !== self::OPERATION_RESTORE && !self::isValidKey($key)) {
            $response['msg'] = __('Invalid request');
            return $response;
        }
        $lockName = self::getLockName($users_id);
        if (!self::acquireLock($lockName)) {
            return $response;
        }
        try {
            $rows = self::readRows($users_id);
            $current = empty($rows) ? [] : self::decode($rows[0]['blob']);
            $next = $current;
            if ($operation === self::OPERATION_RESTORE) {
                $next = [];
            } elseif ($operation === self::OPERATION_UNPIN) {
                $next = array_values(array_filter($current, function ($item) use ($key) {
                    return $item !== $key;
                }));
            } elseif (!in_array($key, $current, true)) {
                if (count($current) >= self::MAX_ACTIONS) {
                    $response['msg'] = sprintf(__('You can pin up to %d actions. Unpin one in this menu or use Restore default to free a space.'), self::MAX_ACTIONS);
                    $response['actions'] = $current;
                    $response['limitReached'] = true;
                    return $response;
                }
                $next[] = $key;
            }
            if (!self::writeRows($users_id, $rows, $next)) {
                $response['actions'] = $current;
                return $response;
            }
            return ['error' => false, 'msg' => '', 'actions' => $next, 'limitReached' => count($next) >= self::MAX_ACTIONS];
        } catch (\Throwable $th) {
            _error_log('VideoManagerPinnedActions::update ' . $th->getMessage(), AVideoLog::$ERROR);
            return $response;
        } finally {
            self::releaseLock($lockName);
        }
    }

    /** Rows of this type for the account, newest first (only this type is ever read or written here). */
    private static function readRows($users_id)
    {
        $sql = 'SELECT id, `blob` FROM users_blob WHERE users_id = ? AND `type` = ? ORDER BY id DESC';
        // A write does not invalidate sqlDAL's per-request read cache.
        $res = sqlDAL::readSql($sql, 'is', [$users_id, self::BLOB_TYPE], true);
        if ($res === false) {
            throw new \RuntimeException('users_blob read failed');
        }
        $rows = [];
        while ($row = sqlDAL::fetchAssoc($res)) {
            $rows[] = $row;
        }
        sqlDAL::close($res);
        return $rows;
    }

    private static function writeRows($users_id, $rows, $actions)
    {
        $blob = self::encode($actions);
        if (empty($rows)) {
            $sql = 'INSERT INTO users_blob (`blob`, users_id, `type`, created, modified) VALUES (?, ?, ?, NOW(), NOW())';
            return (bool) sqlDAL::writeSql($sql, 'sis', [$blob, $users_id, self::BLOB_TYPE]);
        }
        $id = intval($rows[0]['id']);
        if (!sqlDAL::writeSql('UPDATE users_blob SET `blob` = ?, modified = NOW() WHERE id = ?', 'si', [$blob, $id])) {
            return false;
        }
        if (count($rows) > 1) {
            // Older copies of this type only (left by a concurrent first save before this lock existed).
            sqlDAL::writeSql('DELETE FROM users_blob WHERE users_id = ? AND `type` = ? AND id <> ?', 'isi', [$users_id, self::BLOB_TYPE, $id]);
        }
        return true;
    }

    private static function getLockName($users_id)
    {
        global $mysqlDatabase;
        // MySQL lock names are limited to 64 characters.
        return 'avideo_vmpins_' . sha1($mysqlDatabase . '|' . intval($users_id));
    }

    private static function acquireLock($name)
    {
        try {
            $res = sqlDAL::readSql('SELECT GET_LOCK(?, ?) AS locked', 'si', [$name, self::LOCK_TIMEOUT_SECONDS], true);
            if ($res === false) {
                return false;
            }
            $row = sqlDAL::fetchAssoc($res);
            sqlDAL::close($res);
            return intval($row['locked'] ?? 0) === 1;
        } catch (\Throwable $th) {
            _error_log('VideoManagerPinnedActions lock failed: ' . $th->getMessage(), AVideoLog::$ERROR);
            return false;
        }
    }

    private static function releaseLock($name)
    {
        try {
            $res = sqlDAL::readSql('SELECT RELEASE_LOCK(?) AS released', 's', [$name], true);
            if ($res !== false) {
                sqlDAL::close($res);
            }
        } catch (\Throwable $th) {
            _error_log('VideoManagerPinnedActions lock release failed: ' . $th->getMessage(), AVideoLog::$ERROR);
        }
    }
}
