<?php
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/objects/functionsUpdate.php';

class DatabaseUpdateStatementTest extends TestCase
{
    /** @dataProvider conditionalColumns */
    public function testOnlySingleConditionalColumnAdditionsAreRewritten($definition)
    {
        $sql = 'ALTER TABLE `categories` ADD COLUMN IF NOT EXISTS `example` ' . $definition . ';';
        $column = getAVideoUpdateConditionalColumn($sql);
        $this->assertSame('categories', $column['table']);
        $this->assertSame('example', $column['column']);
        $this->assertSame(str_replace('IF NOT EXISTS ', '', $sql), $column['sql']);
    }

    public function conditionalColumns(): array
    {
        return [['TINYINT(1) NULL DEFAULT 0'], ['DECIMAL(10,2) DEFAULT 0'],
            ["ENUM('a,b', 'c') DEFAULT 'a,b'"], ["VARCHAR(100) DEFAULT 'a;--#/*b'"],
            ["VARCHAR(100) DEFAULT 'it''s, fine'"], ["VARCHAR(100) DEFAULT 'it\\'s, fine'"]];
    }

    /** @dataProvider otherStatements */
    public function testOtherStatementsCannotBeSkippedAsAnExistingColumn($sql)
    {
        $this->assertNull(getAVideoUpdateConditionalColumn($sql));
    }

    public function otherStatements(): array
    {
        return [
            ['ALTER TABLE categories ADD COLUMN age_restricted INT;'],
            ['ALTER TABLE categories ADD COLUMN IF NOT EXISTS age_restricted INT, ADD COLUMN another INT;'],
            ['ALTER TABLE categories ADD COLUMN IF NOT EXISTS age_restricted INT; UPDATE configurations SET version=99;'],
            ["ALTER TABLE categories ADD COLUMN IF NOT EXISTS example VARCHAR(100) DEFAULT 'unclosed;"],
            ['ALTER TABLE categories ADD COLUMN IF NOT EXISTS example DECIMAL(10,2;'],
            ['ALTER TABLE categories ADD COLUMN IF NOT EXISTS example INT /* comment */;'],
            ['CREATE TABLE IF NOT EXISTS categories (id INT);'],
            ['SET @value = 1;'],
        ];
    }
}
