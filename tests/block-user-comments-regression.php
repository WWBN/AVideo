<?php
// Runs the production comment endpoints and methods for the ReportVideo "block user" rule with fixtures
// (no site configuration, no database). Scenario: base64 JSON in argv[1]; prints one JSON line.
class PluginAbstract {}
class User {
    public static $id = 7;
    public static $admin = false;
    public static function getId() { return self::$id; }
    public static function isLogged() { return !empty(self::$id); }
    public static function isAdmin() { return self::$admin; }
    public static function canComment() { return true; }
}
class Permissions {
    public static $canAdminComment = false;
    public static function canAdminComment() { return self::$canAdminComment; }
}
class AVideoPlugin {
    public static $enabled = true;
    public static function loadPluginIfEnabled($name) { return self::$enabled && $name === 'ReportVideo' ? new ReportVideo() : null; }
}
class Video {
    public static $owners = [];
    public static function getOwner($videos_id) { return isset(self::$owners[$videos_id]) ? (string) self::$owners[$videos_id] : false; }
    public static function canEdit($videos_id) { return false; }
}
class ApiObject {
    public $error;
    public $msg;
    public $response;
    public function __construct($message = '', $error = true, $response = []) {
        $this->msg = $message;
        $this->error = $error;
        $this->response = $response;
    }
}
function __($text) { return $text; }
function _error_log($message, $level = 0) {}
function setRowCount($rows) {}
function getRowCount() { return 10; }
function getCurrentPage() { return 1; }
function allowOrigin() {}
function url_get_contents($url) { return ''; }
function _json_decode($json) { return null; }
function forbidIfIsUntrustedRequest($name = '') {}
function _session_start() {}
function canWatchVideoIncludingPassword($videos_id) { return true; }
function forbiddenPage($message, $log = false) { die(json_encode(['error' => true, 'msg' => $message, 'forbiddenPage' => true])); }
function forbiddenPageIfCannotWatchVideo($videos_id) {}

function blockCommentsExtractMethod($source, $signature) {
    $start = strpos($source, $signature);
    if ($start === false) {
        throw new RuntimeException('Method not found: ' . $signature);
    }
    $depth = 0;
    for ($i = strpos($source, '{', $start); $i < strlen($source); $i++) {
        if ($source[$i] === '{') $depth++;
        if ($source[$i] === '}' && --$depth === 0) return substr($source, $start, $i - $start + 1);
    }
    throw new RuntimeException('Unbalanced method: ' . $signature);
}

$blockCommentsRepo = dirname(__DIR__);
$blockCommentsScenario = json_decode(base64_decode($argv[1]), true);

$blockCommentsSource = file_get_contents($blockCommentsRepo . '/objects/comment.php');
eval('class Comment {
    public static $rows = [];
    public static $total;
    public static $saved = [];
    private $videos_id;
    private $id;
    public function __construct($comment, $videos_id, $id = 0) { $this->videos_id = $id ? 91 : $videos_id; $this->id = $id; }
    public function getVideos_id() { return 91; }
    public function setComments_id_pai($id) {}
    public function setComment($comment) {}
    public function save() { self::$saved[] = ["id" => $this->id, "videos_id" => $this->videos_id]; return 55; }
    public static function getAllComments($videoId = 0, $comments_id_pai = "NULL", $video_owner_users_id = 0, $includeResponses = false) { return self::$rows; }
    public static function getTotalComments($videoId = 0, $comments_id_pai = "NULL", $video_owner_users_id = 0) { return self::$total ?? count(self::$rows); }
    public static function getMyPostedComments($includeResponses = false) { return self::$rows; }
    public static function getTotalMyPostedComments() { return count(self::$rows); }
    public static function getCommentsOnMyVideos($includeResponses = false) { return self::$rows; }
    public static function getTotalCommentsOnMyVideos() { return count(self::$rows); }
    public static function getAllPostedComments($includeResponses = false) { return self::$rows; }
    public static function getTotalAllPostedComments() { return count(self::$rows); }
    public static function getComment($id, $refreshCache = false) { return ["id" => intval($id), "videos_id" => 91, "users_id" => 8]; }
    public static function userCanEditComment($id) { return true; }
    public static function addExtraInfo2InRows($rows) { return $rows; }
    public static function addExtraInfo2($row) { return $row; }
    ' . blockCommentsExtractMethod($blockCommentsSource, '    public static function removeBlockedUsersComments(') . '
    ' . blockCommentsExtractMethod($blockCommentsSource, '    private static function filterBlockedCommentTree(') . '
    ' . blockCommentsExtractMethod($blockCommentsSource, '    public static function isBlockedByVideoOwner(') . '
}');
User::$id = $blockCommentsScenario['viewer'] ?? 7;
User::$admin = !empty($blockCommentsScenario['admin']);
Permissions::$canAdminComment = !empty($blockCommentsScenario['canAdminComment']);
AVideoPlugin::$enabled = !isset($blockCommentsScenario['pluginEnabled']) || !empty($blockCommentsScenario['pluginEnabled']);
// A disabled plugin must work without either plugin class being loaded.
if (AVideoPlugin::$enabled) {
    // Exercise the plugin's actual lookups, including the legacy list limit and the exact pair query.
    class ObjectYPT {
        public static function isTableInstalled() { return true; }
    }
    class sqlDAL {
        public static $blocks = [];
        public static $reads = 0;
        public static function readSql($sql, $format, $values) {
            self::$reads++;
            $ids = self::$blocks[$values[0]] ?? [];
            if (isset($values[1])) {
                $ids = array_intersect($ids, [$values[1]]);
            }
            if (preg_match('/LIMIT (\d+)/i', $sql, $limit)) {
                $ids = array_slice($ids, 0, (int) $limit[1]);
            }
            return (object) ['rows' => array_map(fn($id) => ['reported_users_id' => (string) $id], array_values($ids))];
        }
        public static function fetchAllAssoc($result) { return $result->rows; }
        public static function fetchAssoc($result) { return $result->rows[0] ?? false; }
        public static function close($result) {}
    }
    sqlDAL::$blocks = $blockCommentsScenario['blocks'] ?? [];
    if (!empty($blockCommentsScenario['largeList'])) {
        sqlDAL::$blocks[7] = array_merge(range(100, 1099), sqlDAL::$blocks[7]);
    }
    $blockCommentsSource = file_get_contents($blockCommentsRepo . '/plugin/ReportVideo/Objects/videos_reported.php');
    eval(substr($blockCommentsSource, strpos($blockCommentsSource, 'class VideosReported extends')));
    $blockCommentsSource = file_get_contents($blockCommentsRepo . '/plugin/ReportVideo/ReportVideo.php');
    eval(substr($blockCommentsSource, strpos($blockCommentsSource, 'class ReportVideo extends')));
}
Video::$owners = $blockCommentsScenario['owners'] ?? [91 => 7];
Comment::$rows = $blockCommentsScenario['rows'] ?? [];
Comment::$total = $blockCommentsScenario['total'] ?? null;

if ($blockCommentsScenario['endpoint'] === 'ownerBlockCheck') {
    echo json_encode(['output' => ['blocked' => Comment::isBlockedByVideoOwner($blockCommentsScenario['request']['videos_id'] ?? null)]]);
    exit;
}

if ($blockCommentsScenario['endpoint'] === 'apiFilter') {
    $blockCommentsSource = file_get_contents($blockCommentsRepo . '/plugin/API/API.php');
    eval('class APIListFixture {
        public static function filter($rows) { return self::removeBlockedUsersComments($rows); }
        ' . blockCommentsExtractMethod($blockCommentsSource, '    private static function removeBlockedUsersComments(') . '
    }');
    echo json_encode(['output' => APIListFixture::filter(Comment::$rows)]);
    exit;
}

if ($blockCommentsScenario['endpoint'] === 'apiSetComment') {
    $blockCommentsSource = file_get_contents($blockCommentsRepo . '/plugin/API/API.php');
    eval('class APICommentFixture {
        private function startResponseObject($parameters) { return new stdClass(); }
        private static function isAPISecretValid() { return true; }
        ' . preg_replace('/^\s*require_once .*;\s*$/m', '', blockCommentsExtractMethod($blockCommentsSource, '    public function set_api_comment(')) . '
    }');
    $_REQUEST = [];
    $blockCommentsApi = new APICommentFixture();
    $blockCommentsResponse = $blockCommentsApi->set_api_comment($blockCommentsScenario['request']);
    echo json_encode(['output' => ['error' => $blockCommentsResponse->error, 'msg' => $blockCommentsResponse->msg], 'saved' => Comment::$saved]);
    exit;
}

$blockCommentsFiles = ['comments' => 'comments.json.php', 'myComments' => 'myComments.json.php', 'commentAddNew' => 'commentAddNew.json.php'];
$blockCommentsSource = file_get_contents($blockCommentsRepo . '/objects/' . $blockCommentsFiles[$blockCommentsScenario['endpoint']]);
// Remove only configuration/class imports; every production branch of the endpoint runs.
$blockCommentsSource = preg_replace('/^\s*require_once .*;\s*$/m', '', $blockCommentsSource);
$global = ['systemRootPath' => $blockCommentsRepo . '/'];
$_REQUEST = $blockCommentsScenario['request'] ?? [];
$_POST = [];
$_SESSION = ['comments' => ['_avideo_last_comment' => 0, '_avideo_count_comments_91' => 0]];
if (isset($_REQUEST['video'])) {
    $_SESSION['comments']['_avideo_count_comments_' . $_REQUEST['video']] = 0;
}

ob_start();
register_shutdown_function(function () {
    $output = ob_get_clean();
    echo json_encode(['output' => json_decode($output, true), 'raw' => $output, 'saved' => Comment::$saved, 'commentsSession' => $_SESSION['comments'], 'blockReads' => AVideoPlugin::$enabled ? sqlDAL::$reads : 0]);
});
eval(substr($blockCommentsSource, 5));
