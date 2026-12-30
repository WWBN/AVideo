<?php

// The generic cache and PID helpers have no atomic handoff from a web request to a CLI worker.
class VideoPathsRefresh extends VideoCacheHandler
{
    const REFRESH_AFTER = 600;
    const RETRY_AFTER = 30;
    const WORKERS = 2;

    public $file;
    public $stale = false;
    private $name;
    private $includeS3;
    private $device;
    private $variant;
    private $prefix;
    private $generation;
    private $slot;
    private $legacy;
    private $lifetime;
    private $snapshot;
    private $mainBytes;

    public function __construct($filename, $includeS3, $device = null, $variant = null)
    {
        global $global;
        parent::__construct($filename, 0, true);
        $this->name = $filename;
        $this->includeS3 = (int)(bool)$includeS3;
        $this->device = $device ?? getDeviceName('web');
        $request = getRequestUniqueString();
        $this->variant = $variant ?? sha1($this->device . "\0" . $request);
        $this->slot = abs(crc32($filename) % self::WORKERS);
        $this->lifetime = (int)maxLifetime();
        $this->setSuffix('getVideosPaths_' . $this->includeS3);
        $dir = getVideosDir() . 'permanentCache' . DIRECTORY_SEPARATOR . 'getVideosPaths_';
        $this->prefix = $dir . sha1($global['webSiteRootURL'] . "\0" . $filename) . '_';
        $this->file = $this->prefix . $this->variant . '_' . $this->includeS3 . '.tmp';
        $this->generation = $this->generation();
        // Old desktop snapshots have no variant metadata. Never seed another device or request from them.
        if ($this->variant === sha1($this->device . "\0") && in_array($this->device, ['web', 'androidMobileDesktopMode'], true)
            && $this->generation === '' && !strpbrk($filename, "/\\")) {
            $this->legacy = $dir . $filename . '_' . $this->includeS3 . '.tmp';
        }
    }

    private function generation()
    {
        $file = $this->prefix . 'version';
        clearstatcache(true, $file);
        return is_file($file) ? (string)json_decode((string)@file_get_contents($file), true) : '';
    }

    protected function getCacheName($suffix)
    {
        // The worker has no HTTP request. Carry only the digest, never the request values.
        return $this->getCacheSubdir() . md5($this->prefix . $suffix) . '_' . $this->variant . $this->generation . '.cache';
    }

    private function refreshAfter()
    {
        return $this->lifetime > 0 ? min(self::REFRESH_AFTER, max(1, (int)($this->lifetime * 0.9))) : self::REFRESH_AFTER;
    }

    private function stamp()
    {
        clearstatcache(true, $this->file);
        $stat = is_file($this->file) ? @stat($this->file) : false;
        if (!$stat) {
            return null;
        }
        // Atomic replacement changes the inode. Native Windows may report zero.
        $identity = $stat['ino'] ?: @sha1_file($this->file);
        return $stat['mtime'] . '_' . $stat['size'] . '_' . $identity;
    }

    public function cached()
    {
        // An older session/file entry can survive a rejected main cache write.
        $stamp = $this->stamp();
        if ($stamp === null || ($this->lifetime > 0 && time() - (int)$stamp >= max(1, (int)($this->lifetime * 0.9)))) {
            return null;
        }
        $cache = $this->getCache($this->suffix, 0);
        if (empty($cache)) {
            return null;
        }
        $entry = object_to_array(_json_decode($cache));
        return ($entry['stamp'] ?? null) === $stamp ? self::paths($entry['paths'] ?? null) : null;
    }

    private static function paths($value)
    {
        if (!is_array($value)) {
            return null;
        }
        foreach ($value as $format => $sources) {
            if ($format === 'mp4' || $format === 'webm') {
                if (!is_array($sources) || count(array_filter($sources, 'is_string')) !== count($sources)) {
                    return null;
                }
            } elseif ($format === 'm3u8') {
                if (!is_string($sources['url'] ?? null)) {
                    return null;
                }
            } elseif (!in_array($format, ['mp3', 'zip', 'pdf'], true) || !is_string($sources)) {
                return null;
            }
        }
        return $value;
    }

    public function temporary()
    {
        clearstatcache(true, $this->file);
        $file = $this->file;
        if ($this->legacy && !is_file($file)) {
            $file = $this->legacy;
        }
        clearstatcache(true, $file);
        if (!is_file($file)) {
            $this->snapshot = null;
            return null;
        }
        $content = @file_get_contents($file);
        $paths = $content !== false ? json_decode($content, true) : null;
        $modified = (int)@filemtime($file);
        $this->snapshot = $modified . '_' . sha1((string)$content);
        $age = time() - $modified;
        $this->stale = $age >= $this->refreshAfter();
        if ($this->lifetime > 0 && $age >= $this->lifetime) {
            return null;
        }
        return self::paths($paths);
    }

    private static function base($slot)
    {
        // Stay outside deleteALLCache's replaceable directory, like ObjectCacheMaintenance.
        return rtrim(ObjectYPT::getTmpCacheDir(), '/\\') . '.video-paths-' . $slot;
    }

    private static function lock($file, $nonBlocking = false)
    {
        if (!is_dir(dirname($file))) {
            make_path($file);
        }
        $handle = @fopen($file, 'c');
        if ($handle && function_exists('posix_geteuid') && posix_geteuid() === 0) {
            // A cron run as root can create a lock before the first web request.
            @chmod($file, 0666);
        }
        if (!$handle || !flock($handle, LOCK_EX | ($nonBlocking ? LOCK_NB : 0))) {
            if ($handle) {
                fclose($handle);
            }
            return false;
        }
        return $handle;
    }

    private static function replace($file, $value)
    {
        $json = json_encode($value);
        if ($json === false) {
            return false;
        }
        // Each destination has one writer under the gate. A crash leaves at most one reusable staging file.
        $stage = $file . '.new';
        if (@file_put_contents($stage, $json) === strlen($json) && @rename($stage, $file)) {
            return true;
        }
        @unlink($stage);
        _error_log('Video path cache publication failed', AVideoLog::$ERROR);
        return false;
    }

    private static function transaction($slot, $callback)
    {
        $base = self::base($slot);
        $gate = self::lock($base . '.lock');
        if (!$gate) {
            _error_log('Cannot lock the video path queue', AVideoLog::$ERROR);
            return false;
        }
        try {
            $file = $base . '.queue';
            $state = is_file($file) ? (json_decode((string)@file_get_contents($file), true) ?: []) : [];
            $before = $state;
            $result = $callback($state);
            if ($state !== $before && !self::replace($file, $state)) {
                return false;
            }
            return $result;
        } finally {
            fclose($gate);
        }
    }

    public function enqueue($command)
    {
        $ticket = self::transaction($this->slot, function (&$state) {
            $key = basename($this->file);
            $now = time();
            if (!isset($state['jobs'][$key])) {
                // A reader may have seen stale data just before another worker published.
                if ($this->generation !== $this->generation() || $this->temporary() === null || !$this->stale
                    || ($state['retry'][$key] ?? 0) > $now) {
                    return false;
                }
                $state['jobs'][$key] = [$this->name, $this->includeS3, $this->device, $this->variant, $this->snapshot, bin2hex(random_bytes(8))];
            }
            if (($state['started'] ?? 0) + self::RETRY_AFTER > $now) {
                return false;
            }
            // A timeout can recover a failed start, never evict a live worker.
            $free = self::lock(self::base($this->slot) . '.worker.lock', true);
            if (!$free) {
                return false;
            }
            fclose($free);
            if (isset($state['ticket']) && count($state['jobs']) > 1) {
                // Put a possibly crashed provider behind the remaining videos on recovery.
                $first = array_key_first($state['jobs']);
                $state['jobs'][$first] = array_shift($state['jobs']);
            }
            $state['started'] = $now;
            return $state['ticket'] = $this->slot . bin2hex(random_bytes(12));
        });
        if ($ticket) {
            // execAsync returning an empty array is normal on Linux. Only a worker can acknowledge a start.
            try {
                if (execAsync($command . ' ' . $ticket) === false) {
                    _error_log('Video path worker launch failed', AVideoLog::$ERROR);
                }
            } catch (\Throwable $th) {
                _error_log('Video path worker launch failed', AVideoLog::$ERROR);
            }
        }
    }

    public static function drain($ticket)
    {
        global $forceDeviceType, $global;
        if (!preg_match('/^[01][0-9a-f]{24}$/D', $ticket)) {
            return;
        }
        $slot = (int)$ticket[0];
        $worker = self::transaction($slot, static function (&$state) use ($ticket, $slot) {
            if (($state['ticket'] ?? '') !== $ticket) {
                return false;
            }
            return self::lock(self::base($slot) . '.worker.lock', true);
        });
        if (!$worker) {
            return;
        }
        $counts = ['computed' => 0, 'temporary' => 0, 'main' => 0];
        $previousDevice = $forceDeviceType;
        $resolutions = $global['avideo_resolutions'] ?? [];
        try {
            while (true) {
                $job = self::transaction($slot, function (&$state) use ($ticket, &$worker) {
                    if (($state['ticket'] ?? '') !== $ticket) {
                        return false;
                    }
                    if (empty($state['jobs'])) {
                        unset($state['ticket'], $state['started']);
                        // Release while still holding the gate so a racing enqueue always wakes a consumer.
                        fclose($worker);
                        $worker = null;
                        return false;
                    }
                    return reset($state['jobs']);
                });
                if (!$job) {
                    break;
                }
                [$filename, $includeS3, $forceDeviceType, $variant] = $job;
                $global['avideo_resolutions'] = $resolutions;
                // A batch must not reuse the previous device's source URLs or negative file lookups.
                unset($GLOBALS['videosPaths'][$filename]);
                $GLOBALS['VideoGetSourceFile'] = [];
                $GLOBALS['_getCache'] = [];
                clearstatcache();
                $refresh = new self($filename, $includeS3, $forceDeviceType, $variant);
                $videos = null;
                try {
                    $videos = Video::_getVideosPaths($filename, (bool)$includeS3);
                    $counts['computed']++;
                } catch (\Throwable $th) {
                    _error_log('Video path refresh failed', AVideoLog::$ERROR);
                }
                if (!$refresh->finish($job, $videos)) {
                    break;
                }
                $counts['temporary'] += (int)isset($refresh->mainBytes);
                $counts['main'] += (int)($refresh->mainBytes > 0);
            }
        } finally {
            $forceDeviceType = $previousDevice;
            $global['avideo_resolutions'] = $resolutions;
            if ($worker) {
                fclose($worker);
            }
        }
        return $counts;
    }

    private function finish($job, $videos)
    {
        return self::transaction($this->slot, function (&$state) use ($job, $videos) {
            $key = basename($this->file);
            if (($state['jobs'][$key] ?? null) !== $job) {
                return true;
            }
            unset($state['jobs'][$key]);
            $this->temporary();
            if ($this->snapshot !== $job[4]) {
                return true;
            }
            $state['retry'] = array_filter($state['retry'] ?? [], static fn($until) => $until > time());
            if (!is_array($videos) || !$this->publish($videos)) {
                $state['retry'][$key] = time() + self::RETRY_AFTER;
            }
            return true;
        });
    }

    private function publish($videos)
    {
        global $_getCache;
        if ($this->generation !== $this->generation()) {
            return false;
        }
        if (!is_dir(dirname($this->file))) {
            make_path($this->file);
        }
        if (!self::replace($this->file, $videos)) {
            return false;
        }
        unset($GLOBALS['_getVideoType'][$this->name]);
        $entry = ['stamp' => $this->stamp(), 'paths' => $videos];
        $response = $this->setCache($entry);
        $this->mainBytes = (int)($response['bytes'] ?? 0);
        $_getCache[$this->getCacheName($this->suffix)] = $entry;
        return true;
    }

    public function rebuild($try, $force)
    {
        // Only cold/explicit synchronous builds wait for each other. Never wait for the CLI provider call.
        $lock = self::lock(self::base($this->slot) . '.build-' . (crc32($this->file) % 32) . '.lock');
        try {
            if (!$force && ($paths = $this->temporary()) !== null) {
                return $paths;
            }
            $videos = Video::_getVideosPaths($this->name, (bool)$this->includeS3, $try);
            if ($lock && is_array($videos)) {
                self::transaction($this->slot, function (&$state) use ($videos) {
                    if ($this->generation === $this->generation()) {
                        unset($state['jobs'][basename($this->file)], $state['retry'][basename($this->file)]);
                        $this->publish($videos);
                    }
                });
            }
            return $videos;
        } finally {
            if ($lock) {
                fclose($lock);
            }
        }
    }

    public function saveLegacy($file, $videos)
    {
        return self::transaction($this->slot, function (&$state) use ($file, $videos) {
            return $this->generation === $this->generation() && self::replace($file, $videos);
        });
    }

    public function invalidate()
    {
        self::transaction($this->slot, function (&$state) {
            foreach ($state['jobs'] ?? [] as $key => $job) {
                if ($job[0] === $this->name) {
                    unset($state['jobs'][$key]);
                }
            }
            unset($GLOBALS['_getVideoType'][$this->name]);
            if (!is_dir(dirname($this->file))) {
                make_path($this->file);
            }
            if (self::replace($this->prefix . 'version', bin2hex(random_bytes(8)))) {
                foreach (glob($this->prefix . '*.tmp') ?: [] as $file) {
                    @unlink($file);
                }
            }
        });
    }
}
