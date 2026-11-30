<?php

namespace Tests\Security\LiveRestreamLogsCallbackBinding;

use PHPUnit\Framework\TestCase;

/**
 * GHSA-g8rx-7xx3-rjf4: plugin/Live/view/Live_restreams_logs/add.json.php (the restreamer's log callback) accepts a
 * responseToken that is only encryptString() and that every streamer gets for their own live. It used to take the
 * row id, the destination (live_restreams_id) and the log file name from the request, so a streamer could overwrite
 * any log row, attach another user's destination to their own live (the restream watchdog then restarts that
 * destination with their video) and point their own row at another user's FFmpeg log (log/logContent/stop actions).
 * Now each callback inserts a new row, the destination must be one the site put in the token and the log name must
 * belong to the token's user.
 */
function productionMethod($relativePath, $name)
{
    $tokens = token_get_all(file_get_contents(dirname(__DIR__, 2) . '/' . $relativePath));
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
        $code = 'static ';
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
    throw new \RuntimeException("Missing production method {$name} in {$relativePath}");
}

eval('namespace ' . __NAMESPACE__ . '; class Live_restreams_logs {'
    . productionMethod('plugin/Live/Objects/Live_restreams_logs.php', 'isLiveRestreamsIdAllowedByResponseToken')
    . productionMethod('plugin/Live/Objects/Live_restreams_logs.php', 'getLogFileAllowedByResponseToken')
    . '}');

class LiveRestreamLogsCallbackBindingTest extends TestCase
{
    /** What add.json.php gets back from decryptString() + json_decode() for a token minted from this array. */
    private function token(array $data)
    {
        return json_decode(json_encode($data));
    }

    public function testDestinationMustBeOneTheSitePutInTheToken()
    {
        // Live::sendRestream(): every destination of this restream request (possibly another account's, chosen by the site)
        $token = $this->token(['users_id' => 5, 'time' => time(), 'liveTransmitionHistory_id' => 30, 'live_restreams_ids' => [3, 7]]);
        $this->assertTrue(Live_restreams_logs::isLiveRestreamsIdAllowedByResponseToken($token, 3));
        $this->assertTrue(Live_restreams_logs::isLiveRestreamsIdAllowedByResponseToken($token, '7'), 'the restreamer posts it as a string');
        $this->assertFalse(Live_restreams_logs::isLiveRestreamsIdAllowedByResponseToken($token, 9), 'a destination outside the token');
        $this->assertTrue(Live_restreams_logs::isLiveRestreamsIdAllowedByResponseToken($token, 0), 'all destinations in one FFmpeg');
        $this->assertTrue(Live_restreams_logs::isLiveRestreamsIdAllowedByResponseToken($token, ''));

        // verifyTokenForAction.json.php: one destination
        $single = $this->token(['users_id' => 5, 'time' => time(), 'liveTransmitionHistory_id' => 30, 'live_restreams_id' => 4]);
        $this->assertTrue(Live_restreams_logs::isLiveRestreamsIdAllowedByResponseToken($single, 4));
        $this->assertFalse(Live_restreams_logs::isLiveRestreamsIdAllowedByResponseToken($single, 5));
    }

    public function testTokenWithoutDestinationsOnlyAcceptsNone()
    {
        $unbound = $this->token(['users_id' => 5, 'time' => time()]);
        $this->assertFalse(Live_restreams_logs::isLiveRestreamsIdAllowedByResponseToken($unbound, 4));
        $this->assertTrue(Live_restreams_logs::isLiveRestreamsIdAllowedByResponseToken($unbound, 0));
        $this->assertFalse(Live_restreams_logs::isLiveRestreamsIdAllowedByResponseToken(null, 4));
        $this->assertFalse(Live_restreams_logs::isLiveRestreamsIdAllowedByResponseToken('text', 4));
        $this->assertFalse(Live_restreams_logs::isLiveRestreamsIdAllowedByResponseToken($this->token(['users_id' => 5, 'live_restreams_id' => [4]]), 4));
    }

    public function testLogFileMustBelongToTheTokenUser()
    {
        $token = $this->token(['users_id' => 5, 'time' => time(), 'live_restreams_ids' => [3]]);
        // what restreamer.json.php notifyStreamer() sends (full path, users_id in the name)
        $this->assertSame('ffmpeg_restreamer_5_2026-11-30-10-00-00.log', Live_restreams_logs::getLogFileAllowedByResponseToken($token, '/var/www/tmp/ffmpeg_restreamer_5_2026-11-30-10-00-00.log'));
        $this->assertSame('ffmpeg_restreamer_5_2026-11-30-10-00-00_3_30_host.log', Live_restreams_logs::getLogFileAllowedByResponseToken($token, 'ffmpeg_restreamer_5_2026-11-30-10-00-00_3_30_host.log'));
        $this->assertSame('', Live_restreams_logs::getLogFileAllowedByResponseToken($token, '/var/www/tmp/ffmpeg_restreamer_6_2026-11-30-10-00-00.log'), 'another user');
        $this->assertSame('', Live_restreams_logs::getLogFileAllowedByResponseToken($token, 'ffmpeg_restreamer_55_2026-11-30-10-00-00.log'), 'a user id that only starts the same');
        $this->assertSame('', Live_restreams_logs::getLogFileAllowedByResponseToken($token, 'other.log'));
        $this->assertSame('', Live_restreams_logs::getLogFileAllowedByResponseToken($token, ''));
        $this->assertSame('', Live_restreams_logs::getLogFileAllowedByResponseToken($token, ['ffmpeg_restreamer_5_x.log']));
        $this->assertSame('', Live_restreams_logs::getLogFileAllowedByResponseToken($this->token(['time' => time()]), 'ffmpeg_restreamer_5_x.log'));
        $this->assertSame('', Live_restreams_logs::getLogFileAllowedByResponseToken($this->token(['users_id' => [5]]), 'ffmpeg_restreamer_5_x.log'));
        $this->assertSame('', Live_restreams_logs::getLogFileAllowedByResponseToken(null, 'ffmpeg_restreamer_5_x.log'));
    }

    public function testCallbackInsertsBoundRowsAndTokensCarryTheDestinations()
    {
        $root = dirname(__DIR__, 2) . '/';
        $add = file_get_contents($root . 'plugin/Live/view/Live_restreams_logs/add.json.php');
        $this->assertStringContainsString('new Live_restreams_logs(0)', $add, 'never an update of an existing row');
        $this->assertStringNotContainsString("\$_POST['id']", $add);
        $this->assertStringContainsString('getLogFileAllowedByResponseToken($token,', $add);

        // the destination check runs for every caller (also an admin browser session) and before anything is saved
        $check = strpos($add, 'isLiveRestreamsIdAllowedByResponseToken($token,');
        $this->assertNotFalse($check);
        $this->assertLessThan(strpos($add, '->save()'), $check);
        $adminBlock = strpos($add, 'if(!User::isAdmin()){');
        $this->assertNotFalse($adminBlock);
        $this->assertGreaterThan(strpos($add, '}', $adminBlock), $check);

        $live = file_get_contents($root . 'plugin/Live/Live.php');
        $this->assertMatchesRegularExpression("/responseToken = encryptString\(array\([^;]*'live_restreams_ids' => array_values\(array_map\('intval', array_keys\(\\\$obj->restreamsDestinations\)\)\)/", $live);
        $verify = file_get_contents($root . 'plugin/Live/view/Live_restreams/verifyTokenForAction.json.php');
        $this->assertMatchesRegularExpression("/responseToken = encryptString\(array\([^;]*'live_restreams_id' => \\\$obj->live_restreams_id/", $verify);
    }
}
