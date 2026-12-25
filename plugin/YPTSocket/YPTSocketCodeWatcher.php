<?php

// Only worker.php, the long-running PHP process of the Node server, instantiates this. No shared state or PID lookup.
class YPTSocketCodeWatcher
{
    const CHECK_INTERVAL = 30;

    private $root;
    private $startup;
    private $candidate;
    private $nextCheck;

    public function __construct($root)
    {
        $this->root = $root;
        $this->startup = $this->fingerprint();
        $this->nextCheck = hrtime(true) + self::CHECK_INTERVAL * 1000000000;
    }

    public function hasChanged()
    {
        $now = hrtime(true);
        if ($now < $this->nextCheck) {
            return false;
        }
        $this->nextCheck = $now + self::CHECK_INTERVAL * 1000000000;

        // A pull can replace several files. Require two complete, matching scans.
        $current = $this->fingerprint();
        if ($current === null || $current === $this->startup) {
            $this->candidate = null;
            return false;
        }
        $stable = $current === $this->candidate;
        $this->candidate = $current;
        return $stable;
    }

    private function fingerprint()
    {
        $hashes = '';
        // Read the directory literally, including brackets in Windows installation paths.
        foreach (['plugin/YPTSocket/' => '/^[^.].*\.php$/sD', 'objects/' => '/^functions.*\.php$/sD'] as $dir => $pattern) {
            $files = preg_grep($pattern, @scandir($this->root . $dir, SCANDIR_SORT_NONE) ?: []);
            if (!$files) {
                return null;
            }
            sort($files, SORT_STRING);
            foreach ($files as $name) {
                $file = $this->root . $dir . $name;
                // A file may disappear between listing and opening it.
                $hash = @md5_file($file);
                if ($hash === false) {
                    return null;
                }
                $hashes .= $file . "\0" . $hash;
            }
        }
        return md5($hashes);
    }
}
