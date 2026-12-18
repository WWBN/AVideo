<?php

namespace Tests\Unit\DiditAge;

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/objects/AgeVerification.php';
require_once dirname(__DIR__, 2) . '/plugin/CustomizeAdvanced/AgeVerificationDidit.php';

class IncompleteDeletionDidit extends \AgeVerificationDidit
{
    protected static function api($method, $path, array $config, $data = null)
    {
        if ($method === 'DELETE') {
            return [];
        }
        throw new \RuntimeException('Unexpected synthetic API call');
    }
}

class DiditAgeVerificationTest extends TestCase
{
    private function config()
    {
        return ['key' => 'test-key', 'workflow' => '11111111-2222-4333-8444-555555555555',
            'sandbox' => true, 'minimumAge' => 18, 'rememberDays' => 30];
    }

    private function row()
    {
        return ['session_id' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee', 'vendor_data' => str_repeat('a', 64)];
    }

    private function decision()
    {
        return $this->row() + ['workflow_id' => $this->config()['workflow'], 'environment' => 'sandbox', 'status' => 'Approved',
            'id_verifications' => [['status' => 'Approved', 'verification_method' => 'document', 'date_of_birth' => '1990-01-01']]];
    }

    public function testDocumentaryAgeIsRequiredEvenWhenSessionIsApproved(): void
    {
        $decision = $this->decision();
        $this->assertSame('verified', \AgeVerificationDidit::evaluateDecision($decision, $this->row(), $this->config()));
        $decision['id_verifications'] = [];
        $decision['liveness_checks'] = [['status' => 'Approved', 'age_estimation' => 45]];
        $this->assertSame('review', \AgeVerificationDidit::evaluateDecision($decision, $this->row(), $this->config()));
    }

    /** @dataProvider invalidIdentityEvidence */
    public function testMissingOrUnapprovedEvidenceCannotUnlock(array $evidence): void
    {
        $decision = $this->decision();
        $decision['id_verifications'] = [$evidence];
        $this->assertSame('review', \AgeVerificationDidit::evaluateDecision($decision, $this->row(), $this->config()));
    }

    public static function invalidIdentityEvidence(): array
    {
        return [
            'no method' => [['status' => 'Approved', 'date_of_birth' => '1990-01-01']],
            'lookup' => [['status' => 'Approved', 'verification_method' => 'id_lookup', 'date_of_birth' => '1990-01-01']],
            'missing date' => [['status' => 'Approved', 'verification_method' => 'document']],
            'invalid date' => [['status' => 'Approved', 'verification_method' => 'document', 'date_of_birth' => '2000-02-31']],
            'reviewed document' => [['status' => 'In Review', 'verification_method' => 'document', 'date_of_birth' => '1990-01-01']],
            'future date' => [['status' => 'Approved', 'verification_method' => 'document', 'date_of_birth' => '2099-01-01']],
        ];
    }

    public function testUnderageAndReviewRemainLocked(): void
    {
        $decision = $this->decision();
        $decision['id_verifications'][0]['date_of_birth'] = date('Y-m-d', strtotime('-10 years'));
        $this->assertSame('denied', \AgeVerificationDidit::evaluateDecision($decision, $this->row(), $this->config()));
        $decision['status'] = 'In Review';
        $this->assertSame('review', \AgeVerificationDidit::evaluateDecision($decision, $this->row(), $this->config()));
        $decision['status'] = 'Declined';
        $this->assertSame('denied', \AgeVerificationDidit::evaluateDecision($decision, $this->row(), $this->config()));
    }

    /** @dataProvider declines */
    public function testOnlyAnAgeDeclineRefusesTheViewer(array $check, $expected): void
    {
        $decision = $this->decision();
        $decision['status'] = 'Declined';
        $decision['id_verifications'] = [$check];
        $this->assertSame($expected, \AgeVerificationDidit::evaluateDecision($decision, $this->row(), $this->config()));
    }

    public static function declines(): array
    {
        return [
            'minimum age warning' => [['status' => 'Declined', 'warnings' => [['risk' => 'MINIMUM_AGE_NOT_MET']]], 'denied'],
            'other age warning spelling' => [['status' => 'Declined', 'warnings' => [['risk' => 'min_age_not_reached']]], 'denied'],
            'birth date below minimum' => [['status' => 'Declined', 'date_of_birth' => date('Y-m-d', strtotime('-17 years'))], 'denied'],
            'expired document' => [['status' => 'Declined', 'date_of_birth' => '1990-01-01', 'warnings' => [['risk' => 'DOCUMENT_EXPIRED']]], 'failed'],
            'unreadable document' => [['status' => 'Declined', 'warnings' => [['risk' => 'COULD_NOT_RECOGNIZE_DOCUMENT']]], 'failed'],
            'malformed warnings' => [['status' => 'Declined', 'warnings' => 'MINIMUM_AGE_NOT_MET'], 'failed'],
        ];
    }

    private function result(array $row)
    {
        if (!function_exists('__')) {
            eval('function __($text) { return $text; }');
        }
        $method = new \ReflectionMethod(\AgeVerificationDidit::class, 'publicResult');
        $method->setAccessible(true);
        return $method->invoke(null, $row, $this->config());
    }

    private function canStart(array $row)
    {
        $method = new \ReflectionMethod(\AgeVerificationDidit::class, 'canStart');
        $method->setAccessible(true);
        return $method->invoke(null, $row);
    }

    private function finished($status, $attempts, $secondsAgo = 120, $since = 3600)
    {
        return ['status' => $status, 'session_url' => null, 'expires' => null,
            'modified' => gmdate('Y-m-d H:i:s', time() - $secondsAgo),
            'receipt' => json_encode(['outcome' => $status, 'attempts' => $attempts, 'attempts_since' => time() - $since])];
    }

    public function testADocumentProblemCanBeRetriedAfterTheCooldown(): void
    {
        $row = $this->finished('failed', 1, 10);
        $this->assertFalse($this->canStart($row), 'wait between paid checks');
        $result = $this->result($row);
        $this->assertSame('required', $result['status']);
        $this->assertGreaterThan(0, $result['retryAfter']);
        $row = $this->finished('failed', 1);
        $this->assertTrue($this->canStart($row));
        $this->assertArrayNotHasKey('retryAfter', $this->result($row));
        $this->assertStringContainsString('Checks left today: 2', $this->result($row)['msg']);
    }

    public function testChecksAreLimitedPerAccountAndWindow(): void
    {
        $row = $this->finished('failed', \AgeVerificationDidit::MAX_ATTEMPTS);
        $this->assertFalse($this->canStart($row));
        $result = $this->result($row);
        $this->assertGreaterThan(80000, $result['retryAfter']);
        $this->assertStringContainsString('limit of 3 checks', $result['msg']);
        $this->assertFalse($this->canStart($this->finished('required', \AgeVerificationDidit::MAX_ATTEMPTS)), 'abandoned checks count too');
        // A window that started more than 24 hours ago no longer counts.
        $this->assertTrue($this->canStart($this->finished('failed', \AgeVerificationDidit::MAX_ATTEMPTS, 120, 90000)));
        // An administrator decision replaces the counter.
        $this->assertTrue($this->canStart(['status' => 'admin_required', 'receipt' => json_encode(['provider' => 'administrator'])]));
    }

    public function testAnUnderageResultCanBeCheckedAgainOnlyAfterItsLock(): void
    {
        $row = $this->finished('denied', 1);
        $row['expires'] = gmdate('Y-m-d H:i:s', time() + 5 * 86400);
        $this->assertFalse($this->canStart($row));
        $result = $this->result($row);
        $this->assertSame('denied', $result['status']);
        $this->assertStringContainsString('5 days', $result['msg']);
        $this->assertStringContainsString('administrator', $result['msg']);
        $row['expires'] = gmdate('Y-m-d H:i:s', time() - 60);
        $this->assertTrue($this->canStart($row), 'a viewer who has had a birthday can check again');
        $this->assertSame('required', $this->result($row)['status']);
        $this->assertFalse($this->canStart(['status' => 'verified'] + $this->finished('verified', 1)), 'an approved account never starts a paid check');
    }

    public function testViewerMessagesDoNotNameTheVendor(): void
    {
        foreach (['failed', 'required', 'denied', 'verified'] as $status) {
            $row = $this->finished($status, 1);
            $row['expires'] = gmdate('Y-m-d H:i:s', time() + 86400);
            $this->assertStringNotContainsStringIgnoringCase('didit', $this->result($row)['msg']);
        }
        $this->assertStringNotContainsStringIgnoringCase('didit', $this->result(['status' => 'pending', 'session_url' => ''])['msg']);
    }

    /** @dataProvider bindings */
    public function testSessionWorkflowAndAccountBindingCannotBeChanged($field): void
    {
        $decision = $this->decision();
        $decision[$field] = 'different';
        $this->expectException(\RuntimeException::class);
        \AgeVerificationDidit::evaluateDecision($decision, $this->row(), $this->config());
    }

    public static function bindings(): array
    {
        return [['session_id'], ['workflow_id'], ['vendor_data'], ['environment']];
    }

    public function testPolicySeparatesKeyEnvironmentThresholdAndDuration(): void
    {
        $config = $this->config();
        $base = \AgeVerificationDidit::policyHash($config);
        foreach (['key' => 'another-key', 'workflow' => 'different-workflow', 'sandbox' => false, 'minimumAge' => 21, 'rememberDays' => 0] as $field => $value) {
            $changed = $config;
            $changed[$field] = $value;
            $this->assertNotSame($base, \AgeVerificationDidit::policyHash($changed), $field);
        }
    }

    public function testOnlyHostedDiditHTTPSURLsAreAccepted(): void
    {
        $this->assertTrue(\AgeVerificationDidit::isSessionURL('https://verify.didit.me/session/test'));
        foreach (['http://verify.didit.me/a', 'https://verify.didit.me.example/a', 'https://verify.didit.me@other.example/a', 'https://verify.didit.me:444/a', 'https://user@verify.didit.me/a', '//verify.didit.me/a'] as $url) {
            $this->assertFalse(\AgeVerificationDidit::isSessionURL($url), $url);
        }
    }

    public function testAnEncryptedSettingCannotActAsAWebhookSecret(): void
    {
        $ciphertext = base64_encode(base64_encode(random_bytes(96)));
        $this->assertTrue(\AgeVerificationDidit::looksEncrypted($ciphertext));
        $this->assertFalse(\AgeVerificationDidit::looksEncrypted('sk_live_' . str_repeat('a', 43)));
        $this->assertFalse(\AgeVerificationDidit::looksEncrypted(base64_encode(random_bytes(96))));
        $raw = '{"timestamp":1000}';
        $headers = ['HTTP_X_TIMESTAMP' => '1000', 'HTTP_X_SIGNATURE' => hash_hmac('sha256', $raw, $ciphertext)];
        $this->assertFalse(\AgeVerificationDidit::validWebhook($raw, $headers, $ciphertext, 1000));
    }

    public function testWebhookValidatesEntireBodyAndFreshTimestamp(): void
    {
        $raw = '{"status":"Approved","timestamp":"1000","decision":{"name":"Jos\u00e9","empty":{}}}';
        $canonical = '{"decision":{"empty":{},"name":"José"},"status":"Approved","timestamp":"1000"}';
        $headers = ['HTTP_X_TIMESTAMP' => '1000', 'HTTP_X_SIGNATURE_V2' => hash_hmac('sha256', $canonical, 'test-secret')];
        $this->assertTrue(\AgeVerificationDidit::validWebhook($raw, $headers, 'test-secret', 1000));
        $changedTimestamp = $headers;
        $changedTimestamp['HTTP_X_TIMESTAMP'] = '1400';
        $this->assertFalse(\AgeVerificationDidit::validWebhook($raw, $changedTimestamp, 'test-secret', 1400));
        $this->assertFalse(\AgeVerificationDidit::validWebhook(str_replace('Approved', 'Declined', $raw), $headers, 'test-secret', 1000));
        $this->assertFalse(\AgeVerificationDidit::validWebhook($raw, $headers, 'test-secret', 1301));
        $this->assertFalse(\AgeVerificationDidit::validWebhook($raw, $headers, '', 1000));
        $headers = ['HTTP_X_TIMESTAMP' => '1000', 'HTTP_X_SIGNATURE' => hash_hmac('sha256', $raw, 'test-secret')];
        $this->assertTrue(\AgeVerificationDidit::validWebhook($raw, $headers, 'test-secret', 1000));
        $headers['HTTP_X_TIMESTAMP'] = '1000abc';
        $this->assertFalse(\AgeVerificationDidit::validWebhook($raw, $headers, 'test-secret', 1000));
    }

    public function testDeprecatedEnvelopeOnlySignatureIsNotAccepted(): void
    {
        $raw = '{"status":"Approved","timestamp":1000}';
        $headers = ['HTTP_X_TIMESTAMP' => '1000', 'HTTP_X_SIGNATURE_SIMPLE' => hash_hmac('sha256', '1000::Approved:', 'test-secret')];
        $this->assertFalse(\AgeVerificationDidit::validWebhook($raw, $headers, 'test-secret', 1000));
    }

    public function testIncompleteRemoteDeletionDoesNotGrantFinalization(): void
    {
        $method = new \ReflectionMethod(IncompleteDeletionDidit::class, 'purgeSession');
        $method->setAccessible(true);
        $this->expectException(\RuntimeException::class);
        $method->invoke(null, 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee', $this->config());
    }

    /** The card's colors are CSS variables defined only on its gate containers; a bare card renders unstyled. */
    public function testReturnPageRendersTheCardInsideAStyledGateContainer(): void
    {
        $root = dirname(__DIR__, 2);
        $css = file_get_contents($root . '/view/css/ageVerification.css');
        $this->assertSame(1, preg_match('/([^{}]+)\{[^{}]*--avideo-age-gate-card-bg\s*:/', $css, $match));
        $scopes = array_map(function ($selector) { return ltrim(trim($selector), '.'); }, explode(',', preg_replace('#/\*.*?\*/#s', '', $match[1])));
        $source = file_get_contents($root . '/plugin/CustomizeAdvanced/diditReturn.php');
        $card = strpos($source, 'getCardHTML(');
        $this->assertNotFalse($card);
        $wrapped = false;
        foreach ($scopes as $scope) {
            $open = strpos($source, 'class="' . $scope . '"');
            $wrapped = $wrapped || ($open !== false && $open < $card);
        }
        $this->assertTrue($wrapped, 'diditReturn.php must wrap the card in one of: ' . implode(', ', $scopes));
    }
}
