<?php
namespace Tests\Integration\DatabaseUpdateMySQL;

use PHPUnit\Framework\TestCase;
use function AVideoTests\DatabaseUpdateMySQL\executeAVideoDatabaseUpdate;
use function AVideoTests\DatabaseUpdateMySQL\executeAVideoUpdateStatement;

/** @group installer-integration */
class DatabaseUpdateMySQLIntegrationTest extends TestCase
{
    private $db;
    private $database;
    private $file;
    private $savedGlobals = [];
    private $reportMode;

    protected function setUp(): void
    {
        if (getenv('AVIDEO_INSTALLER_MYSQL_TESTS') !== '1') {
            $this->markTestSkipped('Set AVIDEO_INSTALLER_MYSQL_TESTS=1 to use a disposable MySQL/MariaDB server.');
        }
        foreach (['global', 'disableMysqlNdMethods', 'readSqlCached', 'crc', 'wasSTMTError', 'isStandAlone'] as $name) {
            $this->savedGlobals[$name] = $GLOBALS[$name] ?? null;
        }
        require_once dirname(__DIR__) . '/fixtures/database-update-mysql.php';
        $this->reportMode = (new \mysqli_driver())->report_mode;
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $this->database = 'avideo_update_test_' . bin2hex(random_bytes(8));
        $this->db = new \mysqli(getenv('AVIDEO_TEST_DB_HOST') ?: '127.0.0.1', getenv('AVIDEO_TEST_DB_USER') ?: 'root',
            getenv('AVIDEO_TEST_DB_PASSWORD') ?: '', '', (int) (getenv('AVIDEO_TEST_DB_PORT') ?: 3306));
        $this->db->query('CREATE DATABASE `' . $this->database . '`');
        $this->db->select_db($this->database);
        $this->db->query('CREATE TABLE categories (id INT PRIMARY KEY, name VARCHAR(20), parentId INT NULL)');
        $this->db->query("INSERT INTO categories VALUES (1, 'Keep me', NULL)");
        $this->db->query('CREATE TABLE configurations (id INT PRIMARY KEY, version VARCHAR(20), modified DATETIME)');
        $this->db->query("INSERT INTO configurations VALUES (1, '30.3', NOW())");
        $GLOBALS['global'] = ['mysqli' => $this->db];
        $GLOBALS['readSqlCached'] = [];
        $GLOBALS['disableMysqlNdMethods'] = false;
        $GLOBALS['isStandAlone'] = false;
    }

    protected function tearDown(): void
    {
        if ($this->db) {
            if (!preg_match('/^avideo_update_test_[a-f0-9]{16}$/D', $this->database)) {
                throw new \RuntimeException('Refusing to drop an unrelated database.');
            }
            $this->db->query('DROP DATABASE IF EXISTS `' . $this->database . '`');
            $this->db->close();
        }
        if ($this->file) { unlink($this->file); }
        foreach ($this->savedGlobals as $name => $value) { $GLOBALS[$name] = $value; }
        if ($this->reportMode !== null) { mysqli_report($this->reportMode); }
        parent::tearDown();
    }

    private function version()
    {
        return $this->db->query('SELECT version FROM configurations WHERE id = 1')->fetch_row()[0];
    }

    public function testAgeMigrationPreservesDataAndCanBeRepeatedWithTheFreshInstallDefinition()
    {
        $migration = dirname(__DIR__, 2) . '/updatedb/updateDb.v30.4.sql';
        executeAVideoDatabaseUpdate($migration);
        $this->assertSame('30.4', $this->version());
        $this->assertSame(['Keep me', '0'], $this->db->query('SELECT name, age_restricted FROM categories')->fetch_row());
        $upgraded = $this->db->query("SHOW COLUMNS FROM categories WHERE Field = 'age_restricted'")->fetch_assoc();
        $this->db->query('UPDATE categories SET age_restricted = 1');
        executeAVideoDatabaseUpdate($migration);
        $this->assertSame(['Keep me', '1'], $this->db->query('SELECT name, age_restricted FROM categories')->fetch_row());
        $this->db->query('RENAME TABLE categories TO upgraded_categories');
        $this->db->query('CREATE TABLE users (id INT NOT NULL PRIMARY KEY)');
        $this->assertSame(1, preg_match('/CREATE TABLE IF NOT EXISTS `categories`\s*\(.*?;/s', file_get_contents(dirname(__DIR__, 2) . '/install/database.sql'), $matches));
        $this->db->query($matches[0]);
        $this->assertSame($upgraded, $this->db->query("SHOW COLUMNS FROM categories WHERE Field = 'age_restricted'")->fetch_assoc());
    }

    public function testHistoricalPreparedMigrationStillRunsAndCanBeRepeated()
    {
        $migration = dirname(__DIR__, 2) . '/updatedb/updateDb.v30.2.sql';
        executeAVideoDatabaseUpdate($migration);
        executeAVideoDatabaseUpdate($migration);
        $this->assertSame('30.2', $this->version());
        $this->assertSame(1, $this->db->query("SHOW INDEX FROM categories WHERE Key_name = 'category_parent_idx'")->num_rows);
    }

    /** @dataProvider reportingModes */
    public function testFailureStopsBeforeTheVersionUpdateAndAllowsRetry($strict)
    {
        mysqli_report($strict ? MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT : MYSQLI_REPORT_OFF);
        $this->file = tempnam(sys_get_temp_dir(), 'avideo-update-');
        file_put_contents($this->file, "ALTER TABLE missing_table ADD COLUMN IF NOT EXISTS example INT;\nUPDATE configurations SET version = '99';\n");
        try {
            executeAVideoDatabaseUpdate($this->file);
            $this->fail('A failed migration must abort.');
        } catch (\mysqli_sql_exception | \RuntimeException $error) {
            $this->assertSame(1146, $error->getCode());
        }
        $this->assertSame('30.3', $this->version());
        executeAVideoDatabaseUpdate(dirname(__DIR__, 2) . '/updatedb/updateDb.v30.4.sql');
        $this->assertSame('30.4', $this->version());
    }

    public function reportingModes(): array { return [[true], [false]]; }

    public function testUnguardedDuplicateColumnIsStillAnError()
    {
        $this->expectException(\mysqli_sql_exception::class);
        $this->expectExceptionCode(1060);
        executeAVideoUpdateStatement('ALTER TABLE categories ADD COLUMN name VARCHAR(20);');
    }
}
