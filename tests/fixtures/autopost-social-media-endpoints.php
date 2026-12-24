<?php

/**
 * Runs the real plugin/AutoPostOnSocialMedia/post.json.php or autopost.json.php for one scenario (base64 JSON in
 * argv[1]) with stubbed AVideo services and the production token functions (getToken/isTokenValid/verifyToken).
 * Used by tests/Security/AutoPostOnSocialMediaTokenTest.php. The only files it writes are a stub
 * videos/configuration.php inside a new folder under sys_get_temp_dir(), never under the repository.
 */

ini_set('display_errors', 'stderr');
error_reporting(E_ALL);

$autopostScenario = json_decode(base64_decode($argv[1] ?? ''), true);
if (!is_array($autopostScenario)) {
    fwrite(STDERR, "invalid scenario\n");
    exit(2);
}
$autopostRepository = str_replace('\\', '/', dirname(__DIR__, 2));

function autopostProductionFunction($relativePath, $name)
{
    global $autopostRepository;
    $tokens = token_get_all(file_get_contents($autopostRepository . '/' . $relativePath));
    foreach ($tokens as $index => $token) {
        if (!is_array($token) || $token[0] !== T_FUNCTION) {
            continue;
        }
        $nameIndex = $index + 1;
        while (is_array($tokens[$nameIndex]) && $tokens[$nameIndex][0] === T_WHITESPACE) {
            $nameIndex++;
        }
        if (!is_array($tokens[$nameIndex]) || $tokens[$nameIndex][1] !== $name) {
            continue;
        }
        $code = '';
        $depth = 0;
        for ($position = $index; $position < count($tokens); $position++) {
            $part = $tokens[$position];
            $code .= is_array($part) ? $part[1] : $part;
            if ($part === '{' || (is_array($part) && in_array($part[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                $depth++;
            } elseif ($part === '}' && --$depth === 0) {
                return $code;
            }
        }
    }
    throw new RuntimeException("Missing production function {$name} in {$relativePath}");
}

$global = [
    'salt' => 'fixture-salt-v1',
    'saltV2' => 'fixture-salt-v2-0123456789abcdef',
    // autopost.json.php includes post.json.php through this path
    'systemRootPath' => $autopostRepository . '/',
];

function _error_log($message, $level = 0) {}

function cacheExpirationTime()
{
    return 0;
}

function getVideos_id()
{
    return 0;
}

function getRealIpAddr()
{
    return '127.0.0.1';
}

function isCommandLineInterface()
{
    global $autopostScenario;
    return !empty($autopostScenario['cli']);
}

class User
{
    public static function isAdmin()
    {
        global $autopostScenario;
        return !empty($autopostScenario['admin']);
    }
}

class AVideoPlugin
{
    public static function getDataObjectIfEnabled($name)
    {
        return $name === 'AutoPostOnSocialMedia' ? new stdClass() : false;
    }
}

class AutoPostOnSocialMedia
{
    public static function getRandomVideo()
    {
        return ['id' => 42];
    }

    public static function postVideo($videos_id)
    {
        $response = new stdClass();
        $response->posted = $videos_id;
        return $response;
    }
}

eval(autopostProductionFunction('objects/functions.php', 'encrypt_decrypt')
    . autopostProductionFunction('objects/functions.php', 'encryptString')
    . autopostProductionFunction('objects/functions.php', 'decryptString')
    . autopostProductionFunction('objects/functions.php', 'getTokenSaltVerifier')
    . autopostProductionFunction('objects/functions.php', 'isTokenSaltValid')
    . autopostProductionFunction('objects/functions.php', 'getToken')
    . autopostProductionFunction('objects/functions.php', 'isTokenValid')
    . autopostProductionFunction('objects/functions.php', 'verifyToken')
    . autopostProductionFunction('objects/functionsPHP.php', '_json_decode'));

$autopostTokens = [
    // what view/include/head.php renders to every visitor as globalToken
    'page' => getToken(300),
    'pageDaily' => getToken(),
    // what Scheduler::run() appends to the callback URL
    'scheduler' => getToken(60, 'SchedulerCallback'),
    'otherPurpose' => getToken(60, 'AnotherCallback'),
];
if (!empty($autopostScenario['token'])) {
    $_GET['token'] = $_REQUEST['token'] = $autopostTokens[$autopostScenario['token']];
}
if (isset($autopostScenario['videos_id'])) {
    $_GET['videos_id'] = $_REQUEST['videos_id'] = $autopostScenario['videos_id'];
}
// post.json.php reads $argv[1] when run from the command line
$argv = ['post.json.php'];
if (isset($autopostScenario['argv1'])) {
    $argv[] = $autopostScenario['argv1'];
}

// The endpoints require '../../videos/configuration.php' relative to the working directory: point it at an empty stub.
$autopostTemp = str_replace('\\', '/', sys_get_temp_dir()) . '/avideo-autopost-' . bin2hex(random_bytes(8));
if (strpos($autopostTemp, $autopostRepository . '/') === 0) {
    fwrite(STDERR, "temporary folder must be outside the repository\n");
    exit(2);
}
mkdir($autopostTemp . '/videos', 0777, true);
mkdir($autopostTemp . '/plugin/AutoPostOnSocialMedia', 0777, true);
file_put_contents($autopostTemp . '/videos/configuration.php', "<?php\n");
register_shutdown_function(function () use ($autopostTemp) {
    chdir(sys_get_temp_dir());
    @unlink($autopostTemp . '/videos/configuration.php');
    @rmdir($autopostTemp . '/videos');
    @rmdir($autopostTemp . '/plugin/AutoPostOnSocialMedia');
    @rmdir($autopostTemp . '/plugin');
    @rmdir($autopostTemp);
});
chdir($autopostTemp . '/plugin/AutoPostOnSocialMedia');

require $autopostRepository . '/plugin/AutoPostOnSocialMedia/' . ($autopostScenario['endpoint'] === 'autopost' ? 'autopost.json.php' : 'post.json.php');
