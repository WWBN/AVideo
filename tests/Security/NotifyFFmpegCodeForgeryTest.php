<?php

namespace Tests\Security;

use PHPUnit\Framework\TestCase;

/**
 * GHSA-4jfq-4x9v-jhxq: plugin/API/notify.ffmpeg.json.php needs no login, only a notifyCode. The code was
 * encryptString(time()), and any streamer gets encryptString(<own stream key>) back from the API (key_v3), so a
 * stream key set to the current time minted a valid code. The code is now "<time>-<HMAC>" (getFFMPEGNotifyCode()).
 */
class NotifyFFmpegCodeForgeryTest extends TestCase
{
    private $previousGlobal;

    protected function setUp(): void
    {
        global $global;
        if (!function_exists('getFFMPEGNotifyCode')) {
            require_once \APP_ROOT . '/objects/functionsFFMPEG.php';
        }
        $this->previousGlobal = $global ?? null;
        $global = is_array($global) ? $global : [];
        $global['saltV2'] = 'notify-ffmpeg-test-secret';
    }

    protected function tearDown(): void
    {
        global $global;
        $global = $this->previousGlobal;
    }

    public function testCodeMintedByTheStreamerIsAccepted()
    {
        $code = getFFMPEGNotifyCode();
        $this->assertMatchesRegularExpression('/^[0-9]+-[0-9a-f]{64}$/', $code);
        $this->assertTrue(isFFMPEGNotifyCodeValid($code, 86400));
    }

    public function testLongRunningJobWithinMaxAgeIsAccepted()
    {
        $this->assertTrue(isFFMPEGNotifyCodeValid(getFFMPEGNotifyCode(time() - 86000), 86400));
    }

    public function testExpiredCodeIsRejected()
    {
        $this->assertFalse(isFFMPEGNotifyCodeValid(getFFMPEGNotifyCode(time() - 86401), 86400));
    }

    public function testTimestampAloneOrWithAForgedSignatureIsRejected()
    {
        $time = (string) time();
        $this->assertFalse(isFFMPEGNotifyCodeValid($time, 86400));
        $this->assertFalse(isFFMPEGNotifyCodeValid($time . '-' . str_repeat('0', 64), 86400));
        $this->assertFalse(isFFMPEGNotifyCodeValid($time . '-' . hash('sha256', 'notifyFFMPEG|' . $time), 86400));
    }

    public function testSignatureCannotBeMovedToAnotherTime()
    {
        $code = getFFMPEGNotifyCode(time() - 100000);
        $signature = substr($code, strpos($code, '-') + 1);
        $this->assertFalse(isFFMPEGNotifyCodeValid(time() . '-' . $signature, 86400));
    }

    public function testCodeSignedWithAnotherSecretIsRejected()
    {
        global $global;
        $code = getFFMPEGNotifyCode();
        $global['saltV2'] = 'another-streamer-secret';
        $this->assertFalse(isFFMPEGNotifyCodeValid($code, 86400));
    }

    public function testOldEncryptStringStyleValuesAndNonStringsAreRejected()
    {
        // encryptString() output is double base64; it is never accepted any more
        $this->assertFalse(isFFMPEGNotifyCodeValid(base64_encode(base64_encode('ciphertext')), 86400));
        $this->assertFalse(isFFMPEGNotifyCodeValid(['1', '2'], 86400));
        $this->assertFalse(isFFMPEGNotifyCodeValid('', 86400));
        $this->assertFalse(isFFMPEGNotifyCodeValid(null, 86400));
    }

    public function testNoSecretMeansNoValidCode()
    {
        global $global;
        $global['saltV2'] = '';
        $global['salt'] = '';
        $this->assertSame('', getFFMPEGNotifyCode());
        $this->assertFalse(isFFMPEGNotifyCodeValid(time() . '-' . str_repeat('a', 64), 86400));
    }

    public function testEndpointAndMinterUseTheHmacCode()
    {
        $endpoint = file_get_contents(\APP_ROOT . '/plugin/API/notify.ffmpeg.json.php');
        $this->assertStringContainsString("isFFMPEGNotifyCodeValid(\$_REQUEST['notifyCode']", $endpoint);
        $this->assertStringNotContainsString("decryptString(\$_REQUEST['notifyCode'])", $endpoint);

        $functions = file_get_contents(\APP_ROOT . '/objects/functionsFFMPEG.php');
        $this->assertStringContainsString("\$actionParams['notifyCode'] = getFFMPEGNotifyCode();", $functions);
        $this->assertStringNotContainsString("\$actionParams['notifyCode'] = encryptString(", $functions);
    }
}
