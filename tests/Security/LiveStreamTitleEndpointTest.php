<?php

namespace Tests\Security;

use PHPUnit\Framework\TestCase;

/**
 * Individual Stream Titles endpoints: only a user who can stream changes the titles of their own
 * streams (an admin those of any user), the save needs POST + globalToken, and nothing returns a key.
 */
class LiveStreamTitleEndpointTest extends TestCase
{
    private function source($file)
    {
        return str_replace("\r\n", "\n", file_get_contents(dirname(__DIR__, 2) . '/plugin/Live/' . $file));
    }

    private function assertBefore($source, $first, $second)
    {
        $a = strpos($source, $first);
        $b = strpos($source, $second);
        $this->assertNotFalse($a, $first);
        $this->assertNotFalse($b, $second);
        $this->assertLessThan($b, $a, "{$first} must come before {$second}");
    }

    public function testSaveChecksPermissionMethodAndTokenBeforeDoingAnything(): void
    {
        $source = $this->source('saveStreamTitle.json.php');
        $this->assertBefore($source, "if (!User::canStream()) {\n    forbiddenPage(", 'forbidIfNotPost();');
        $this->assertBefore($source, 'forbidIfNotPost();', 'forbidIfInvalidToken();');
        $this->assertBefore($source, 'forbidIfInvalidToken();', 'try {');
        $this->assertBefore($source, 'forbidIfInvalidToken();', 'LiveStreamTitle::setTitle(');
    }

    public function testTitleChangeNeverRunsTheLiveFinishCheck(): void
    {
        // deleteStatsNotifications(true) -> clearCache() -> Live::checkAllFromStats() finished streams
        // that were live but not ready in the stats yet (seen on vlu.me with 4 simultaneous streams)
        $source = '';
        foreach (token_get_all($this->source('saveStreamTitle.json.php')) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $source .= is_array($token) ? $token[1] : $token;
        }
        $this->assertStringContainsString('deleteStatsNotifications();', $source);
        $this->assertStringNotContainsString('deleteStatsNotifications(true)', $source);
        $this->assertStringNotContainsString('clearCache(', $source);
        $this->assertStringNotContainsString('checkAllFromStats', $source);
    }

    public function testTitleEndpointsReadSettingsWithoutCheckingStreamReadiness(): void
    {
        foreach (['saveStreamTitle.json.php', 'streamTitles.json.php'] as $file) {
            $source = $this->source($file);
            $this->assertBefore($source, '!User::isLogged()', 'try {');
            $this->assertBefore($source, 'allowMultipleLivesPerUser', 'try {');
            $this->assertStringContainsString('LiveTransmition::getSettingsByUser(', $source);
            $this->assertStringNotContainsString('getFromDbByUser(', $source);
        }
        $this->assertStringContainsString('!LiveStreamTitle::isTableInstalled()', $this->source('tabs/tabStreamTitles.php'));
    }

    public function testSaveRejectsLossyIndexesAndCommitsBothChangesTogether(): void
    {
        $source = $this->source('saveStreamTitle.json.php');
        $this->assertBefore($source, '$live_index !== ($_POST[\'live_index\']', 'mysqlBeginTransaction()');
        $this->assertBefore($source, '!is_string($_POST[\'title\']', 'mysqlBeginTransaction()');
        $this->assertBefore($source, 'mysqlBeginTransaction()', 'LiveStreamTitle::setTitle(');
        $this->assertBefore($source, 'LiveStreamTitle::updateActiveHistoryTitle(', 'mysqlCommit()');
        $this->assertBefore($source, 'mysqlRollback()', 'deleteStatsNotifications();');
    }

    public function testOnlyAnAdminChoosesAnotherUser(): void
    {
        foreach (['saveStreamTitle.json.php' => '_POST', 'streamTitles.json.php' => '_GET'] as $file => $input) {
            $source = $this->source($file);
            $this->assertBefore($source, '$users_id = User::getId();', "if (User::isAdmin() && !empty(\${$input}['users_id'])) {\n    \$users_id = intval(\${$input}['users_id']);");
            // read only in the admin branch
            $this->assertSame(2, substr_count($source, "\${$input}['users_id']"), $file);
            $this->assertBefore($source, 'if (!User::canStream()) {', '$users_id = User::getId();');
        }
    }

    public function testListIsReadOnlyAndNeverReturnsAStreamKey(): void
    {
        $source = $this->source('streamTitles.json.php');
        $this->assertStringNotContainsString('setTitle(', $source);
        $this->assertStringNotContainsString('writeSql', $source);
        $this->assertStringNotContainsString("'key'", str_replace("\$transmition['key']", '', $source));

        $class = $this->source('Objects/LiveStreamTitle.php');
        $start = strpos($class, 'public static function getPanelStreams');
        $end = strpos($class, 'public static function clearRequestCache');
        $panel = substr($class, $start, $end - $start);
        $this->assertStringNotContainsString("'key' =>", $panel);
    }

    public function testErrorsNeverReachTheClientRaw(): void
    {
        $source = $this->source('saveStreamTitle.json.php');
        $this->assertStringContainsString("catch (\\Throwable \$th) {\n    _error_log('saveStreamTitle: ' . \$th->getMessage(), AVideoLog::\$ERROR);\n    \$response['msg'] = __('Could not save the stream title. Please try again.');", $source);
    }

    public function testThePanelEscapesWhatItRenders(): void
    {
        $js = $this->source('view/streamTitles.js');
        $this->assertStringNotContainsString('.html(', $js);
        $this->assertStringNotContainsString('innerHTML', $js);
        $tab = $this->source('tabs/tabStreamTitles.php');
        $this->assertStringContainsString("data-config=\"<?php echo htmlspecialchars(json_encode(", $tab);
    }
}
