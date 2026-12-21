<?php

/**
 * Title of one simultaneous stream of a user ("Individual Stream Titles" in the Live panel).
 *
 * A user with Live "allowMultipleLivesPerUser" publishes several streams with the same key and a
 * different index: <key>-1, <key>-2 ... (the index is what the public URL /live/<server>/<channel>/<index>
 * carries). live_transmitions keeps one title per user, the default one. This table keeps an optional
 * title per (user, index), so it survives restarts, reconnections, a new stream key and a change of
 * live server. Streams whose title comes from another feature (Live Schedule, PlayLists, Rebroadcaster,
 * VideoPlaylistScheduler) never use it.
 *
 * Titles are stored as plain text and HTML-escaped by getCustomTitleHTMLFromKey(), the same shape
 * live_transmitions.title has (LiveTransmition::setTitle() stores it escaped).
 */
class LiveStreamTitle
{
    const TABLE = 'live_stream_titles';
    const MAX_TITLE_LENGTH = 255;
    const MAX_INDEX_LENGTH = 100;

    /** @var array<int, array<string, string>> plain titles per users_id, for this request */
    private static $titlesFromUser = [];

    public static function getTableName()
    {
        return self::TABLE;
    }

    public static function isTableInstalled()
    {
        return class_exists('ObjectYPT') && ObjectYPT::isTableInstalled(self::TABLE);
    }

    /**
     * Same characters Live::getLiveKeyFromRequest() keeps in an index.
     */
    public static function normalizeIndex($live_index)
    {
        if (!is_scalar($live_index)) {
            return '';
        }
        $live_index = preg_replace('/[^0-9a-z-]/i', '', (string) $live_index);
        if ($live_index === 'false') {
            return '';
        }
        return substr($live_index, 0, self::MAX_INDEX_LENGTH);
    }

    /**
     * Plain text, one line, at most MAX_TITLE_LENGTH characters.
     */
    public static function normalizeTitle($title)
    {
        if (!is_scalar($title)) {
            return '';
        }
        $title = strip_tags((string) $title);
        // &zwnj; is the marker Live::getTitleFromKey() uses for an already decorated title
        $title = str_replace(['&zwnj;', "\u{200C}", "\u{200B}", "\u{FEFF}"], '', $title);
        $title = preg_replace('/\s+/u', ' ', $title);
        if (!is_string($title) || !preg_match('/[^\s\p{Cf}]/u', $title)) {
            return '';
        }
        $title = trim($title);
        if (function_exists('mb_substr')) {
            return trim(mb_substr($title, 0, self::MAX_TITLE_LENGTH, 'UTF-8'));
        }
        return trim(substr($title, 0, self::MAX_TITLE_LENGTH));
    }

    /**
     * Index of a stream whose title may be set here, or '' when the key has no index or its title
     * belongs to another feature.
     */
    public static function getCustomizableIndexFromKey($key)
    {
        $index = self::getOrdinaryIndexFromKey($key);
        return $index !== '' && !empty(AVideoPlugin::getDataObject('Live')->allowMultipleLivesPerUser) ? $index : '';
    }

    /** Identify ordinary history rows even after simultaneous streaming has been turned off. */
    public static function getOrdinaryIndexFromKey($key)
    {
        if (empty($key) || !is_string($key) || !str_contains($key, '-') || !class_exists('Live')) {
            return '';
        }
        $parameters = Live::getLiveParametersFromKey($key);
        if (!empty($parameters['playlists_id_live'])) {
            return '';
        }
        $live_index = self::normalizeIndex($parameters['live_index']);
        // Reject partial matches (adaptive/playlist suffixes and truncated or stripped indexes).
        if ($live_index === '' || $key !== $parameters['cleanKey'] . '-' . $live_index) {
            return '';
        }
        // These formats stay reserved even if the plugin that generated them is now disabled.
        if (preg_match('/(?:^|-)(?:(?:ps|inputBroadcast|outputBroadcast)-[0-9]+|RB-[0-9]+-|loop[0-9]+)/', $live_index)) {
            return '';
        }
        if (AVideoPlugin::isEnabledByName('PlayLists') && class_exists('Playlists_schedules') && Playlists_schedules::iskeyPlayListScheduled($key)) {
            return '';
        }
        if (AVideoPlugin::isEnabledByName('Rebroadcaster') && class_exists('Rebroadcaster')) {
            $rb = Rebroadcaster::isKeyARebroadcast($key);
            if (!empty($rb)) {
                return '';
            }
        }
        if (AVideoPlugin::isEnabledByName('VideoPlaylistScheduler') && class_exists('VideoPlaylistScheduler')) {
            if (VideoPlaylistScheduler::keyIsAPlaylistScheduler($key) || VideoPlaylistScheduler::keyIsAPlaylistLoop($key)) {
                return '';
            }
        }
        return $live_index;
    }

    /**
     * @return array<string, string> plain titles keyed by index
     */
    public static function getAllFromUser($users_id)
    {
        $users_id = intval($users_id);
        if (empty($users_id)) {
            return [];
        }
        if (isset(self::$titlesFromUser[$users_id])) {
            return self::$titlesFromUser[$users_id];
        }
        $titles = [];
        if (self::isTableInstalled()) {
            try {
                $sql = "SELECT live_index, title FROM " . self::TABLE . " WHERE users_id = ? ORDER BY id ASC";
                $res = sqlDAL::readSql($sql, 'i', [$users_id], true);
                if ($res) {
                    while ($row = sqlDAL::fetchAssoc($res)) {
                        $title = self::normalizeTitle($row['title']);
                        if ($title !== '') {
                            $titles[(string) $row['live_index']] = $title;
                        }
                    }
                    sqlDAL::close($res);
                }
            } catch (\Throwable $th) {
                _error_log('LiveStreamTitle::getAllFromUser ' . $th->getMessage(), AVideoLog::$ERROR);
            }
        }
        self::$titlesFromUser[$users_id] = $titles;
        return $titles;
    }

    /**
     * @return string the plain title set for this stream, or ''
     */
    public static function getTitle($users_id, $live_index)
    {
        $live_index = self::normalizeIndex($live_index);
        if ($live_index === '') {
            return '';
        }
        $titles = self::getAllFromUser($users_id);
        return isset($titles[$live_index]) ? $titles[$live_index] : '';
    }

    /**
     * @return string the HTML-escaped title set for the stream of this key, or ''
     */
    public static function getCustomTitleHTMLFromKey($users_id, $key)
    {
        if (empty($users_id) || empty($key) || !is_string($key) || strpos($key, '-') === false) {
            return '';
        }
        $live_index = self::getCustomizableIndexFromKey($key);
        return htmlspecialchars(self::getTitle($users_id, $live_index), ENT_QUOTES, 'UTF-8');
    }

    /**
     * Saves the title of one stream; an empty title removes it, so the stream uses the default title again.
     *
     * @return bool
     */
    public static function setTitle($users_id, $live_index, $title)
    {
        $users_id = intval($users_id);
        $live_index = self::normalizeIndex($live_index);
        $title = self::normalizeTitle($title);
        if (empty($users_id) || $live_index === '' || !self::isTableInstalled()) {
            return false;
        }
        unset(self::$titlesFromUser[$users_id]);
        if ($title === '') {
            $sql = "DELETE FROM " . self::TABLE . " WHERE users_id = ? AND live_index = ?";
            return (bool) sqlDAL::writeSql($sql, 'is', [$users_id, $live_index]);
        }
        $sql = "INSERT INTO " . self::TABLE . " (users_id, live_index, title, created, modified) VALUES (?, ?, ?, NOW(), NOW()) "
            . " ON DUPLICATE KEY UPDATE title = ?, modified = NOW()";
        return (bool) sqlDAL::writeSql($sql, 'isss', [$users_id, $live_index, $title, $title]);
    }

    /**
     * Keeps the title of the stream that is running now in step with a change, so the history,
     * the API (activeLives) and the notifications show the new one.
     *
     * @return int how many active history rows were updated
     */
    public static function updateActiveHistoryTitle($users_id, $userKey, $live_index, $titleHTML)
    {
        $users_id = intval($users_id);
        $live_index = self::normalizeIndex($live_index);
        if (empty($users_id) || empty($userKey) || $live_index === '' || !class_exists('LiveTransmitionHistory')) {
            return 0;
        }
        $key = Live::cleanUpKey($userKey) . '-' . $live_index;
        // Match the binary index in live_stream_titles even on a case-insensitive history table.
        $where = " WHERE users_id = ? AND CAST(`key` AS BINARY) = ? AND finished IS NULL";
        $sql = "SELECT id FROM " . LiveTransmitionHistory::getTableName() . $where . " FOR UPDATE";
        $res = sqlDAL::readSql($sql, 'is', [$users_id, $key], true);
        if (!$res) {
            throw new \RuntimeException('Could not read active live history');
        }
        $count = 0;
        while (sqlDAL::fetchAssoc($res)) {
            $count++;
        }
        sqlDAL::close($res);
        if ($count) {
            $sql = "UPDATE " . LiveTransmitionHistory::getTableName() . " SET title = ?" . $where;
            if (!sqlDAL::writeSql($sql, 'sis', [str_replace('&zwnj;', '', (string) $titleHTML), $users_id, $key])) {
                throw new \RuntimeException('Could not update active live history');
            }
        }
        return $count;
    }

    /**
     * "Stream #2", or the index itself when it is not a number.
     */
    public static function getStreamLabel($live_index)
    {
        $live_index = self::normalizeIndex($live_index);
        if ($live_index === '') {
            return __('Main stream');
        }
        if (ctype_digit($live_index)) {
            return __('Stream') . ' #' . $live_index;
        }
        return __('Stream') . ' ' . $live_index;
    }

    /**
     * Streams listed in the Live panel: the ones live now, the ones with a saved title and the next one.
     * Nothing here carries the stream key.
     *
     * @param int $users_id
     * @param string $userKey live_transmitions.key of that user
     * @param string $nextIndex index of the key the panel shows to start a new stream
     * @return array
     */
    public static function getPanelStreams($users_id, $userKey, $nextIndex = '')
    {
        $users_id = intval($users_id);
        $userKey = Live::cleanUpKey((string) $userKey);
        if (empty($users_id) || empty($userKey)) {
            return [];
        }
        $titles = self::getAllFromUser($users_id);
        $streams = [];

        // The notification builder checks readiness and can finish an unrelated, starting live.
        // Read this owner's unfinished rows without running any liveness checks.
        $applications = LiveTransmitionHistory::getActiveLives('', false, $users_id) ?: [];
        foreach ($applications as $application) {
            if (empty($application['key']) || !is_string($application['key'])) {
                continue;
            }
            $parameters = Live::getLiveParametersFromKey($application['key']);
            if ($parameters['cleanKey'] !== $userKey) {
                continue;
            }
            $live_index = self::normalizeIndex($parameters['live_index']);
            if (isset($streams[$live_index])) {
                continue;
            }
            $isMain = $live_index === '';
            if (($isMain && $application['key'] !== $userKey) || (!$isMain && self::getCustomizableIndexFromKey($application['key']) === '')) {
                // its title comes from a schedule, playlist or rebroadcast
                continue;
            }
            $server = intval($application['live_servers_id']);
            $streams[$live_index] = [
                'live_index' => $live_index,
                'label' => self::getStreamLabel($live_index),
                'status' => $isMain ? 'main' : 'live',
                'isLive' => true,
                'thumbnail' => Live::getLivePosterImageRelativePath($users_id, $server, 0, 0, $live_index, 'jpg', 0, true, false),
                'link' => Live::getLinkToLiveFromUsers_idAndLiveServer($users_id, $server, $live_index),
                'title' => $isMain ? '' : (isset($titles[$live_index]) ? $titles[$live_index] : ''),
                'editable' => !$isMain,
            ];
        }

        foreach ($titles as $live_index => $title) {
            $live_index = (string) $live_index;
            if (isset($streams[$live_index]) || self::getCustomizableIndexFromKey($userKey . '-' . $live_index) === '') {
                continue;
            }
            $streams[$live_index] = self::getOfflinePanelStream($users_id, $live_index, $title, 'offline');
        }

        $nextIndex = self::normalizeIndex($nextIndex);
        $nextIndex = self::getCustomizableIndexFromKey($userKey . '-' . $nextIndex);
        if ($nextIndex !== '' && !isset($streams[$nextIndex])) {
            $streams[$nextIndex] = self::getOfflinePanelStream($users_id, $nextIndex, '', 'next');
        } elseif ($nextIndex !== '' && $streams[$nextIndex]['status'] === 'offline') {
            $streams[$nextIndex]['status'] = 'next';
        }

        $order = ['main' => 0, 'live' => 1, 'next' => 2, 'offline' => 3];
        uasort($streams, function ($a, $b) use ($order) {
            if ($order[$a['status']] !== $order[$b['status']]) {
                return $order[$a['status']] - $order[$b['status']];
            }
            return strnatcasecmp($a['live_index'], $b['live_index']);
        });
        return array_values($streams);
    }

    private static function getOfflinePanelStream($users_id, $live_index, $title, $status)
    {
        $live_servers_id = Live::getLiveServersIdRequest();
        return [
            'live_index' => $live_index,
            'label' => self::getStreamLabel($live_index),
            'status' => $status,
            'isLive' => false,
            'thumbnail' => getURL(Live::getPosterThumbsImage($users_id, $live_servers_id)),
            'link' => Live::getLinkToLiveFromUsers_idAndLiveServer($users_id, $live_servers_id, $live_index),
            'title' => $title,
            'editable' => true,
        ];
    }

    /**
     * For tests.
     */
    public static function clearRequestCache()
    {
        self::$titlesFromUser = [];
    }
}
