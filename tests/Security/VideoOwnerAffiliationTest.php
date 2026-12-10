<?php

namespace Tests\Security\VideoOwnerAffiliationFixtures;

// Stubs for the users_id (owner) block of objects/videoAddNew.json.php and the persistence boundary of
// Users_affiliations. Never loads videos/configuration.php, never touches a database or the filesystem.
class OwnerState
{
    public static $currentUserId = 2;
    public static $canAdminVideos = false;
    // row id => [users_id_company, users_id_affiliate, active]
    public static $rows = [];
}

class ObjectYPT
{
    public static function isTableInstalled()
    {
        return true;
    }
}

class sqlDAL
{
    public static function readSql($sql, $types = '', $values = [], $refreshCache = false)
    {
        $rows = [];
        foreach (OwnerState::$rows as $id => $row) {
            if (preg_match('/AND users_id_company = (\d+)/', $sql, $match) && $row[0] != $match[1]) { continue; }
            if (preg_match('/AND users_id_affiliate = (\d+)/', $sql, $match) && $row[1] != $match[1]) { continue; }
            if (strpos($sql, "AND status = 'a'") !== false && empty($row[2])) { continue; }
            $rows[] = ['id' => $id, 'users_id_company' => $row[0], 'users_id_affiliate' => $row[1],
                'company_agree_date' => null, 'affiliate_agree_date' => null, 'status' => empty($row[2]) ? 'i' : 'a'];
        }
        return $rows;
    }

    public static function fetchAllAssoc($rows) { return $rows; }
    public static function close($rows) {}
}

class User
{
    public static function getId()
    {
        return OwnerState::$currentUserId;
    }

    public static function getNameIdentificationById($id) { return 'User ' . $id; }
}

class Permissions
{
    public static function canAdminVideos()
    {
        return OwnerState::$canAdminVideos;
    }
}

function getElapsedTime()
{
    return 0;
}

class FakeVideo
{
    public $users_id;

    public function __construct($users_id)
    {
        $this->users_id = $users_id;
    }

    public function getUsers_id()
    {
        return $this->users_id;
    }

    public function setUsers_id($users_id)
    {
        $this->users_id = $users_id;
    }
}

$videoOwnerModelSource = file_get_contents(dirname(__DIR__, 2) . '/plugin/CustomizeUser/Objects/Users_affiliations.php');
$videoOwnerModelSource = preg_replace('/^\s*require_once[^\n]*\n/m', '', $videoOwnerModelSource);
eval('namespace ' . __NAMESPACE__ . '; ' . preg_replace('/^<\?php/', '', $videoOwnerModelSource));
unset($videoOwnerModelSource);

namespace Tests\Security;

use PHPUnit\Framework\TestCase;
use Tests\Security\VideoOwnerAffiliationFixtures\FakeVideo;
use Tests\Security\VideoOwnerAffiliationFixtures\OwnerState;
use Tests\Security\VideoOwnerAffiliationFixtures\Users_affiliations;

/**
 * GHSA-q89m-9j2r-pq2g: for a new video, videoAddNew.json.php compared the requested owner with the empty
 * stored owner, and Users_affiliations::getAll() ignores an empty id, so any uploader could create a video
 * owned by any user who had an active affiliation with anyone.
 */
class VideoOwnerAffiliationTest extends TestCase
{
    private static $block;

    public static function setUpBeforeClass(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/objects/videoAddNew.json.php');
        $setter = strpos($source, '$obj->setUsers_id($_POST[\'users_id\'])');
        self::assertNotFalse($setter, 'users_id setter not found');
        $ifStart = strrpos(substr($source, 0, $setter), "\nif (");
        self::assertNotFalse($ifStart, 'users_id block not found');
        $ifStart++;
        // Include the statements between the users_id_company block and the owner check.
        $start = strrpos(substr($source, 0, $ifStart), '}') + 1;
        $depth = 1;
        $end = strpos($source, '{', $ifStart) + 1;
        while ($end < strlen($source) && $depth > 0) {
            if ($source[$end] === '{') {
                $depth++;
            } elseif ($source[$end] === '}') {
                $depth--;
            }
            $end++;
        }
        self::assertSame(0, $depth, 'users_id block is incomplete');
        self::$block = substr($source, $start, $end - $start);
    }

    protected function setUp(): void
    {
        OwnerState::$currentUserId = 2;
        OwnerState::$canAdminVideos = false;
        OwnerState::$rows = [
            3 => [5, 6, true],  // company 5 <-> affiliate 6, active
            4 => [8, 7, true],  // company 8 <-> affiliate 7, active (unrelated to caller 2)
            5 => [5, 9, false], // company 5 <-> affiliate 9, pending
        ];
    }

    private function save(array $post, $storedOwner, $userCanChangeVideoOwner = false)
    {
        $obj = new FakeVideo($storedOwner);
        $advancedCustomUser = (object) ['userCanChangeVideoOwner' => $userCanChangeVideoOwner];
        $run = eval('namespace Tests\Security\VideoOwnerAffiliationFixtures; return function ($obj, $advancedCustomUser) { $rowsPath = []; ' . self::$block . ' };');
        $originalPost = $_POST;
        try {
            $_POST = $post;
            $run($obj, $advancedCustomUser);
        } finally {
            $_POST = $originalPost;
        }
        return $obj->getUsers_id();
    }

    public function testUnrelatedUploaderCannotCreateVideoOwnedByAnAffiliatedUser(): void
    {
        // Users 7 and 8 have active affiliations, but none with caller 2: the value is ignored and
        // Video::save() keeps the caller as owner.
        $this->assertSame(0, $this->save(['id' => 0, 'users_id' => 7], 0));
        $this->assertSame(0, $this->save(['id' => 0, 'users_id' => 8], 0));
        $this->assertSame(0, $this->save(['id' => '', 'users_id' => 6], 0));
    }

    public function testCompanyCanCreateVideoForItsActiveAffiliate(): void
    {
        OwnerState::$currentUserId = 5;
        $this->assertSame(6, $this->save(['id' => 0, 'users_id' => 6], 0));
        $this->assertSame(6, $this->save(['users_id' => 6], 0));
    }

    public function testAffiliateCanCreateVideoForItsActiveCompany(): void
    {
        OwnerState::$currentUserId = 6;
        $this->assertSame(5, $this->save(['id' => 0, 'users_id' => 5], 0));
        $this->assertSame(5, $this->save(['users_id' => 5], 0));
    }

    public function testPendingAffiliationIsNotEnoughForNewVideo(): void
    {
        OwnerState::$currentUserId = 5;
        $this->assertSame(0, $this->save(['id' => 0, 'users_id' => 9], 0));
    }

    public function testExistingVideoKeepsStoredOwnerComparison(): void
    {
        // Company 5 edits affiliate 6's video and takes ownership: compared with the stored owner 6.
        OwnerState::$currentUserId = 5;
        $this->assertSame(5, $this->save(['id' => 10, 'users_id' => 5], 6));
        // A user not affiliated with the stored owner is still refused.
        $this->assertSame(6, $this->save(['id' => 10, 'users_id' => 7], 6));
    }

    public function testExistingVideoWithEmptyUsersIdKeepsItsOwner(): void
    {
        OwnerState::$currentUserId = 5;
        // objects/security.php turns an explicit empty users_id into 0; also cover raw empty inputs.
        foreach ([['users_id' => 0], ['users_id' => ''], ['users_id' => null]] as $post) {
            $this->assertSame(6, $this->save(['id' => 10] + $post, 6));
        }
    }

    public function testOmittedOwnerKeepsTheStoredOwnerForEveryPermissionPath(): void
    {
        // API/mobile callers may omit users_id rather than send an empty value.
        $this->assertSame(6, $this->save(['id' => 10], 6));
        $this->assertSame(6, $this->save(['id' => 10], 6, true));
        OwnerState::$canAdminVideos = true;
        $this->assertSame(6, $this->save(['id' => 10], 6));
        $this->assertSame(0, $this->save([], 0));
    }

    public function testGetOnlyIdDoesNotSelectAnExistingVideo(): void
    {
        // The endpoint constructs Video with POST id only; a query id still creates a new object.
        $originalGet = $_GET;
        $originalRequest = $_REQUEST;
        try {
            $_GET = $_REQUEST = ['id' => 10];
            OwnerState::$currentUserId = 5;
            $this->assertSame(6, $this->save(['users_id' => 6], 0));
            OwnerState::$currentUserId = 2;
            $this->assertSame(0, $this->save(['users_id' => 6], 0));
        } finally {
            $_GET = $originalGet;
            $_REQUEST = $originalRequest;
        }
    }

    public function testVideosAdminAndUserCanChangeVideoOwnerKeepCurrentBehavior(): void
    {
        $this->assertSame(7, $this->save(['id' => 0, 'users_id' => 7], 0, true));
        OwnerState::$canAdminVideos = true;
        $this->assertSame(7, $this->save(['id' => 0, 'users_id' => 7], 0));
        $this->assertSame(7, $this->save(['id' => 10, 'users_id' => 7], 6));
    }

    public function testEmptyIdIsNeverAWildcard(): void
    {
        $this->assertFalse(Users_affiliations::isUserAffiliateOrCompanyToEachOther(0, 6));
        $this->assertFalse(Users_affiliations::isUserAffiliateOrCompanyToEachOther(6, 0));
        $this->assertFalse(Users_affiliations::isUserAffiliateOrCompanyToEachOther('', null));
        $this->assertSame(3, Users_affiliations::isUserAffiliateOrCompanyToEachOther(5, 6)['id']);
        $this->assertSame(3, Users_affiliations::isUserAffiliateOrCompanyToEachOther(6, 5)['id']);
        $this->assertFalse(Users_affiliations::isUserAffiliateOrCompanyToEachOther(5, 9));
    }
}
