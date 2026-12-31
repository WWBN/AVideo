<?php

global $global;
require_once $global['systemRootPath'] . 'plugin/Plugin.abstract.php';
require_once $global['systemRootPath'] . 'plugin/Bookmark/Objects/BookmarkTable.php';

class Bookmark extends PluginAbstract
{
    /** Suggested chapters are never closer than this, in seconds. */
    const SUGGESTED_MIN_SECONDS = 30;
    const SUGGESTED_TITLE_LENGTH = 60;
    const SUGGESTED_TITLE_MIN_LENGTH = 10;

    public function getDescription() {
        $txt = "You can add bookmarks in a video or audio clip to highlight interest points or select Chapters.";
        $help = "<br><small><a href='https://github.com/WWBN/AVideo/wiki/Bookmark-Plugin' target='_blank'><i class='fas fa-question-circle'></i> Help</a></small>";

        return $txt . $help;
    }

    public function getName()
    {
        return "Bookmark";
    }

    public function getUUID()
    {
        return "27570956-dc62-46e3-ace9-86c6e8f9c84b";
    }

    public function getPluginMenu()
    {
        global $global;
        $filename = $global['systemRootPath'] . 'plugin/Bookmark/pluginMenu.html';
        return file_get_contents($filename);
    }

    public function getFooterCode()
    {
        global $global;
        $videos_id = getVideos_id();
        if (!empty($videos_id)) {
            $rows = BookmarkTable::getAllFromVideo($videos_id);
            //var_dump($rows);exit;
            if (!empty($rows)) {
                include $global['systemRootPath'] . 'plugin/Bookmark/footer.php';
            }
        }
    }

    public function getVideosManagerListButton()
    {
        global $global;

        $btn = '';
        $btn .= '<button type="button" class="btn btn-default btn-light btn-sm btn-xs btn-block " onclick="avideoModalIframeFull(webSiteRootURL+\\\'plugin/Bookmark/editorVideo.php?videos_id=\'+ row.id +\'\\\');" ><i class="fas fa-bookmark"></i> '.__('Add Bookmarks').'</button>';
        return $btn;
    }

    static function parseTimeString($str)
    {
        $pattern = "/\s*(\d{2}:\d{2}(?::\d{2})?)\s*-\s*(.+)$/m";
        preg_match_all($pattern, $str, $matches, PREG_SET_ORDER);

        $result = [];

        foreach ($matches as $match) {
            // Normalize time format to HH:MM:SS
            $timeParts = explode(":", $match[1]);
            if (count($timeParts) == 2) {
                $match[1] = $match[1] . ":00";
            }

            $result[] = [
                'seconds' => timeToSecondsInt($match[1]),
                'time' => $match[1],
                'text' => $match[2]
            ];
        }
        // Sort the array by time
        usort($result, function ($a, $b) {
            return $a['seconds'] -  $b['seconds'];
        });
        return $result;
    }

    private static function getPlayerChapters($rows)
    {
        // BookmarkTable returns rows ordered by timeInSeconds.
        $chapters = [];
        foreach ($rows as $row) {
            $start = $row['timeInSeconds'] ?? null;
            if (!is_numeric($start) || !is_finite((float) $start) || $start < 0) {
                continue;
            }
            $chapters[] = [
                'start' => (float) $start,
                'title' => html_entity_decode((string) ($row['name'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')
            ];
        }
        return $chapters;
    }

    /** Spoken lines of a WebVTT file, in order: [['start' => seconds, 'end' => seconds, 'text' => string], ...] */
    private static function parseTranscript($vtt)
    {
        $vtt = str_replace(["\r\n", "\r"], "\n", mb_scrub((string) $vtt, 'UTF-8'));
        $time = '(?:(\d+):)?(\d{1,2}):(\d{2}(?:[.,]\d+)?)';
        $cues = [];
        foreach (preg_split('/\n[ \t]*\n/', $vtt) as $block) {
            if (!preg_match("/^{$time}[ \t]+-->[ \t]+{$time}[^\n]*\n(.+)$/ms", $block, $match)) {
                continue;
            }
            $text = html_entity_decode(strip_tags($match[7]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            // Sound descriptions such as [Music] or (applause) are not speech.
            $text = preg_replace('/\[[^\]]*\]|\([^)]*\)|[♪♫]/u', ' ', $text);
            $text = trim(preg_replace('/\s+/u', ' ', $text));
            if ($text === '') {
                continue;
            }
            $cues[] = [
                'start' => (int) $match[1] * 3600 + (int) $match[2] * 60 + (float) str_replace(',', '.', $match[3]),
                'end' => (int) $match[4] * 3600 + (int) $match[5] * 60 + (float) str_replace(',', '.', $match[6]),
                'text' => $text,
            ];
        }
        usort($cues, function ($a, $b) {
            return $a['start'] <=> $b['start'];
        });
        return $cues;
    }

    /** First words spoken from this line on, up to the end of the sentence. */
    private static function getTranscriptTitle($cues, $index)
    {
        $text = '';
        for ($i = $index; $i < count($cues) && mb_strlen($text, 'UTF-8') <= self::SUGGESTED_TITLE_LENGTH; $i++) {
            $text = trim($text . ' ' . $cues[$i]['text']);
        }
        $text = preg_replace('/^(?:[-–—>\s]+)/u', '', $text);
        $sentences = preg_split('/(?<=[.!?])\s|(?<=[。！？])/u', $text);
        $text = array_shift($sentences);
        // "Okay." or "Hi." alone says nothing about the chapter.
        while (mb_strlen($text, 'UTF-8') < self::SUGGESTED_TITLE_MIN_LENGTH && !empty($sentences)) {
            $text .= ' ' . array_shift($sentences);
        }
        if (mb_strlen($text, 'UTF-8') > self::SUGGESTED_TITLE_LENGTH) {
            $text = mb_substr($text, 0, self::SUGGESTED_TITLE_LENGTH + 1, 'UTF-8');
            // Do not cut a word. Languages without spaces are cut at the limit.
            $space = mb_strrpos($text, ' ', 0, 'UTF-8');
            $text = mb_substr($text, 0, $space ?: self::SUGGESTED_TITLE_LENGTH, 'UTF-8');
        }
        $text = preg_replace('/[\s.,;:。，、]+$/u', '', $text);
        return mb_strtoupper(mb_substr($text, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($text, 1, null, 'UTF-8');
    }

    /**
     * Chapters for a video from its subtitles, without AI: about 10 at most, each one starting where the speaker
     * pauses or ends a sentence. Empty when the subtitles are too short to be useful.
     * @return array [['time' => seconds, 'title' => string], ...]
     */
    public static function getChaptersFromTranscript($vtt, $duration = 0)
    {
        $cues = self::parseTranscript($vtt);
        if (empty($cues)) {
            return [];
        }
        $duration = $duration > 0 ? $duration : end($cues)['end'];
        $step = max(self::SUGGESTED_MIN_SECONDS, $duration / 10);
        // The first chapter must start at zero. It has no title when nobody speaks in the first part.
        $chapters = [['time' => 0, 'title' => $cues[0]['start'] < $step / 2 ? self::getTranscriptTitle($cues, 0) : '']];
        for ($target = $step; $target < $duration - $step / 2; $target += $step) {
            $best = null;
            $bestScore = 0;
            foreach ($cues as $index => $cue) {
                if ($index === 0 || abs($cue['start'] - $target) > $step / 3) {
                    continue;
                }
                $previous = $cues[$index - 1];
                $score = min(3, max(0, $cue['start'] - $previous['end']))
                    + (preg_match('/[.!?。！？]["\'”’]?$/u', $previous['text']) ? 1.5 : 0)
                    - abs($cue['start'] - $target) / $step;
                if ($best === null || $score > $bestScore) {
                    $best = $index;
                    $bestScore = $score;
                }
            }
            if ($best !== null) {
                $chapters[] = ['time' => (int) floor($cues[$best]['start']), 'title' => self::getTranscriptTitle($cues, $best)];
            }
        }
        return count($chapters) >= 3 ? $chapters : [];
    }

    /** Suggested chapters of a video that has subtitles (uploaded, or transcribed by another plugin). */
    public static function getSuggestedChapters($videos_id, $duration = 0)
    {
        $video = new Video('', '', $videos_id);
        $filename = $video->getFilename();
        if (empty($filename)) {
            return [];
        }
        $path = getVideosDir() . $filename . DIRECTORY_SEPARATOR . $filename;
        // <filename>.vtt is the default subtitle, <filename>.<language>.vtt the other ones
        foreach (array_merge(["{$path}.vtt"], glob("{$path}.*.vtt") ?: []) as $file) {
            if (!is_file($file) || strpos(basename($file), "{$filename}.Chapters.") === 0) {
                continue;
            }
            $chapters = self::getChaptersFromTranscript(file_get_contents($file), $duration);
            if (!empty($chapters)) {
                return $chapters;
            }
        }
        return [];
    }

    private static function parseDescriptionChapters($description)
    {
        // Preserve editor line breaks before removing the remaining markup.
        $text = preg_replace('~<(?:br|/?(?:p|li|div|h[1-6]))\b[^>]*>~i', "\n", $description);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $pattern = '~^\s*(?:[-*•\[(]\s*)?((?:[0-9]{1,2}:)?[0-9]{1,2}:[0-5][0-9])(?![0-9]|:[0-9])\s*[\])]?\s*[-–—:.]?\s*(.*)$~u';
        $chapters = [];
        $previous = -1;
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            if (!preg_match($pattern, $line, $match)) {
                continue;
            }
            $title = trim($match[2]);
            $parts = array_reverse(explode(':', $match[1]));
            if ($title === '' || (isset($parts[2]) && (int) $parts[1] >= 60)) {
                continue;
            }
            $start = (int) $parts[0] + (int) $parts[1] * 60 + (int) ($parts[2] ?? 0) * 3600;
            if (empty($chapters) && $start !== 0) {
                return [];
            }
            if ($start <= $previous) {
                continue;
            }
            $chapters[] = ['start' => $start, 'title' => mb_substr($title, 0, 100, 'UTF-8')];
            $previous = $start;
        }
        return count($chapters) >= 3 ? $chapters : [];
    }

    static function generateChaptersHTML($videos_id, $description = null)
    {
        $ChaptersData = self::getPlayerChapters(BookmarkTable::getAllFromVideo($videos_id));
        $html = '';
        if (empty($ChaptersData) && is_string($description) && $description !== '') {
            $ChaptersData = self::parseDescriptionChapters($description);
            // The Bookmark footer normally loads this stylesheet only for saved rows.
            if (!empty($ChaptersData)) {
                $html = '<link rel="stylesheet" href="' . htmlspecialchars(getURL('plugin/Bookmark/style.css'), ENT_QUOTES, 'UTF-8') . '">';
            }
        }
        if (empty($ChaptersData)) {
            return '';
        }
        $html .= '<div class="Chapters">';
        foreach ($ChaptersData as $index => $item) {
            $start = json_encode($item['start']);
            $time = htmlspecialchars(secondsToTime($item['start'], '%02d'), ENT_QUOTES, 'UTF-8');
            $html .= '<span class="bookmark-chapter-item" data-chapter-start="' . $start . '">'
                . '<a href="#" id="Chapter-' . $index . '" class="Chapter" data-timestamp="' . $time . '" onclick="playChapter(' . $start . ');return false;">'
                . $time . '</a> '
                . htmlspecialchars($item['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</span><br>';
        }
        $html .= '</div>';

        return $html;
    }

    static function generateChaptersJSONLD($videos_id)
    {
        $ChaptersData = BookmarkTable::getAllFromVideo($videos_id);
        $Chapters = [];

        if (!empty($ChaptersData)) {
            $video = new VIdeo('', '', $videos_id);
            $durationInSeconds = $video->getDuration_in_seconds();
            foreach ($ChaptersData as $index => $item) {
                $startTime = secondsToTime($item["timeInSeconds"], '%02d');

                // Calculate end time based on the next chapter's start time
                $endTimeInSeconds = ($index < count($ChaptersData) - 1)
                    ? $ChaptersData[$index + 1]["timeInSeconds"]
                    : $durationInSeconds;

                $endTime = secondsToTime($endTimeInSeconds, '%02d');

                $Chapter = [
                    "@type" => "VideoGameClip",
                    "name" => $item["name"],
                    "startTime" => "PT" . $startTime . "S",
                    "endTime" => "PT" . $endTime . "S"
                ];

                $Chapters[] = $Chapter;
            }
        }

        return $Chapters;
    }


    static function videoToVtt($videos_id)
    {
        $data = BookmarkTable::getAllFromVideo($videos_id);

        $output = "WEBVTT\n\n";

        foreach ($data as $index => $item) {
            $start_time = $item["timeInSeconds"];

            // Assume each Chapter is 5 seconds long if it's the last one,
            // or calculate the time until the next Chapter starts
            $end_time = ($index == count($data) - 1) ? $start_time + 5 : $data[$index + 1]["timeInSeconds"] - 1;

            $output .= secondsToTime($start_time) . " --> " . secondsToTime($end_time) . "\n";
            $output .= $item["name"] . "\n\n";
        }

        // Save to a WebVTT file
        $bytes = file_put_contents(self::getChaptersFilename($videos_id), $output);
        return $bytes;
        //var_dump($bytes, self::getChaptersFilename($videos_id), $output);exit;
    }

    static function getChaptersFilenameFromFilename($fileName, $lang = 'en')
    {
        $video = Video::getVideoFromFileNameLight($fileName);
        //var_dump($video);
        return self::getChaptersFilename($video['id'], $lang);
    }

    static function getChaptersFilename($videos_id, $lang = 'en')
    {
        $video = new Video("", "", $videos_id);
        $filename = $video->getFilename();
        $path = Video::getPathToFile($filename);
        if (empty($lang) || strtoupper($lang) == 'CC') {
            $vttFilename = "{$path}.Chapters.vtt";
        } else {
            $vttFilename = "{$path}.Chapters.{$lang}.vtt";
        }

        return $vttFilename;
    }
}

function getVTTChapterTracks($fileName, $returnArray = false)
{
    global $global;
    $cache = getVTTChapterCache($fileName);
    if (!empty($cache)) {
        $objCache = _json_decode($cache);
    } else {
        $sourcesArray = array();
        $tracks = "";
        if (!empty($fileName)) {
            $defaultFile = Bookmark::getChaptersFilenameFromFilename($fileName);
            //var_dump( $defaultFile, Video::getCleanFilenameFromFile($defaultFile));exit;
            if (file_exists($defaultFile)) {
                $path_parts = pathinfo($defaultFile);
                $src = Video::getURLToFile($path_parts['basename']);
                //var_dump($src, $path_parts['basename'], $defaultFile);exit;
                $obj = new stdClass();
                $obj->srclang = 'en';
                $obj->src = $src;
                $obj->filename = $defaultFile;
                $obj->label = 'Chapters';
                $obj->desc = 'Chapters';

                $tracks .= "<track kind=\"chapters\" src=\"{$obj->src}\" default>";

                $sourcesArray[] = $obj;
            }
        }
        $objCache = new stdClass();
        $objCache->sourcesArray = $sourcesArray;
        $objCache->tracks = $tracks;
        createVTTChapterCache($fileName, json_encode($objCache));
    }
    return $returnArray ? $objCache->sourcesArray : $objCache->tracks;
}

function getVTTChapterCache($fileName)
{
    global $global;
    $cacheDir = $global['systemRootPath'] . 'videos/cache/vttChapter/';
    $file = "{$cacheDir}{$fileName}.cache";
    if (!file_exists($file)) {
        return false;
    }
    return file_get_contents($file);
}

function createVTTChapterCache($fileName, $data)
{
    global $global;
    $cacheDir = $global['systemRootPath'] . 'videos/cache/vttChapter/';
    if (!file_exists($cacheDir)) {
        mkdir($cacheDir, 0777, true);
    }
    file_put_contents("{$cacheDir}{$fileName}.cache", $data);
}

function deleteVTTChapterCache($fileName)
{
    global $global;
    $cacheDir = $global['systemRootPath'] . 'videos/cache/vttChapter/';
    @unlink("{$cacheDir}{$fileName}.cache");
}
