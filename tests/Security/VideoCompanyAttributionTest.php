<?php

namespace Tests\Security\VideoCompanyAttributionFixtures;

// Stubs for the users_id_company block of objects/videoAddNew.json.php (never loads videos/configuration.php).
class CompanyState
{
    public static $currentUserId = 2;
    public static $canAdminVideos = false;
    public static $affiliations = [];
    public static $securityLogs = [];
}

class AVideoLog
{
    public static $SECURITY = 'SECURITY';
}

function _error_log($message, $level = '')
{
    if ($level === AVideoLog::$SECURITY) {
        CompanyState::$securityLogs[] = $message;
    }
}

function getElapsedTime()
{
    return 0;
}

class Permissions
{
    public static function canAdminVideos()
    {
        return CompanyState::$canAdminVideos;
    }
}

class User
{
    public static function getId()
    {
        return CompanyState::$currentUserId;
    }
}

class CustomizeUser
{
    // Same contract as the real method: active affiliations where the user is the affiliate,
    // an empty array when disabled, or false when the affiliation table is not installed.
    public static function getAffiliateCompanies($users_id_affiliate, $activeOnly = true)
    {
        return CompanyState::$affiliations[$users_id_affiliate] ?? [];
    }
}

class FakeVideo
{
    public $users_id_company;

    public function __construct($users_id_company)
    {
        $this->users_id_company = $users_id_company;
    }

    public function getUsers_id_company()
    {
        return intval($this->users_id_company);
    }

    public function setUsers_id_company($users_id_company)
    {
        $this->users_id_company = intval($users_id_company);
    }
}

namespace Tests\Security;

use PHPUnit\Framework\TestCase;
use Tests\Security\VideoCompanyAttributionFixtures\CompanyState;
use Tests\Security\VideoCompanyAttributionFixtures\FakeVideo;

/**
 * GHSA-rfxc-w8qf-4w7f: videoAddNew.json.php stored any users_id_company, so an uploader could list
 * a video on another creator's channel under that creator's name without an affiliation.
 */
class VideoCompanyAttributionTest extends TestCase
{
    private static $block;

    public static function setUpBeforeClass(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/objects/videoAddNew.json.php');
        $start = strpos($source, "if (!empty(\$_REQUEST['users_id_company'])) {");
        self::assertNotFalse($start, 'users_id_company block not found');
        $depth = 1;
        $end = strpos($source, '{', $start) + 1;
        while ($end < strlen($source) && $depth > 0) {
            if ($source[$end] === '{') {
                $depth++;
            } elseif ($source[$end] === '}') {
                $depth--;
            }
            $end++;
        }
        self::assertSame(0, $depth, 'users_id_company block is incomplete');
        self::$block = substr($source, $start, $end - $start);
    }

    protected function setUp(): void
    {
        CompanyState::$currentUserId = 2;
        CompanyState::$canAdminVideos = false;
        CompanyState::$affiliations = [];
        CompanyState::$securityLogs = [];
    }

    private function save($storedCompany, $requestedCompany)
    {
        $obj = new FakeVideo($storedCompany);
        $run = eval('namespace Tests\Security\VideoCompanyAttributionFixtures; return function ($obj) { $rowsPath = []; ' . self::$block . ' };');
        $originalRequest = $_REQUEST;
        try {
            $_REQUEST = ['users_id_company' => $requestedCompany];
            $run($obj);
        } finally {
            $_REQUEST = $originalRequest;
        }
        return $obj->users_id_company;
    }

    public function testUploaderWithoutAffiliationCannotPickAnotherUser(): void
    {
        $this->assertSame(0, $this->save(0, 4));
        $this->assertSame(0, $this->save(0, 1));
        $this->assertCount(2, CompanyState::$securityLogs);
    }

    public function testInactiveOrForeignAffiliationIsNotEnough(): void
    {
        // An affiliation of another user, and an affiliation of the caller to a different company.
        CompanyState::$affiliations = [5 => [['users_id_company' => 4]], 2 => [['users_id_company' => 7]]];
        $this->assertSame(0, $this->save(0, 4));
    }

    public function testActiveAffiliationCompanyIsAccepted(): void
    {
        CompanyState::$affiliations = [2 => [['users_id_company' => '7'], ['users_id_company' => '4']]];
        $this->assertSame(4, $this->save(0, 4));
        $this->assertSame(7, $this->save(4, 7));
        $this->assertSame([], CompanyState::$securityLogs);
    }

    public function testStoredCompanyIsKeptWhenSentBack(): void
    {
        // Former affiliate, or the company itself (co-owner) saving the video with the value it already has.
        $this->assertSame(4, $this->save(4, 4));
        $this->assertSame([], CompanyState::$securityLogs);
    }

    public function testStoredCompanyCannotBeReplacedWithoutAffiliation(): void
    {
        $this->assertSame(4, $this->save(4, 1));
    }

    public function testUnavailableAffiliationTableRefusesCompanyWithoutWarnings(): void
    {
        CompanyState::$affiliations = [2 => false];
        $this->assertSame(4, $this->save(4, 1));
        $this->assertCount(1, CompanyState::$securityLogs);
    }

    public function testStringCompanyIdsMatchTheStoredValueAndActiveAffiliations(): void
    {
        $this->assertSame(4, $this->save('4', '4'));
        CompanyState::$affiliations = [2 => [['users_id_company' => '7']]];
        $this->assertSame(7, $this->save('4', '7'));
        $this->assertSame([], CompanyState::$securityLogs);
    }

    public function testEmptyCompanyValuesKeepTheStoredCompany(): void
    {
        foreach ([null, '', 0, '0'] as $company) {
            $this->assertSame(4, $this->save(4, $company));
        }
        $this->assertSame([], CompanyState::$securityLogs);
    }

    public function testVideosAdminKeepsCurrentBehavior(): void
    {
        CompanyState::$canAdminVideos = true;
        $this->assertSame(4, $this->save(0, 4));
        $this->assertSame([], CompanyState::$securityLogs);
    }
}
