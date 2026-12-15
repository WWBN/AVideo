<?php
// Isolate the real DAL and update helpers from a configured site and other suites.
namespace AVideoTests\DatabaseUpdateMySQL;

function _mysql_is_open() { return true; }
function TimeLogStart($name) {}
function TimeLogEnd($name, $type, $seconds) {}

$databaseUpdateFixtureRoot = dirname(__DIR__, 2);
$databaseUpdateFixtureNamespace = 'namespace ' . __NAMESPACE__ . '; use RuntimeException; use Exception; use mysqli_sql_exception;';
foreach (['objects/mysql_dal.php', 'objects/functionsUpdate.php'] as $databaseUpdateFixtureFile) {
    eval($databaseUpdateFixtureNamespace . preg_replace('/^<\?php/', '', file_get_contents($databaseUpdateFixtureRoot . '/' . $databaseUpdateFixtureFile)));
}
unset($databaseUpdateFixtureRoot, $databaseUpdateFixtureNamespace, $databaseUpdateFixtureFile);
