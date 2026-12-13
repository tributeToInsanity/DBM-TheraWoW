<?php

declare(strict_types=1);

namespace AcExtract\Tests\Data;

use AcExtract\Data\CreatureDb;
use AcExtract\Data\SqlDump;
use PHPUnit\Framework\TestCase;

final class SqlDumpTest extends TestCase
{
    private const BASE = <<<'SQL'
        CREATE TABLE `creature_text` (
          `CreatureID` int unsigned NOT NULL DEFAULT '0',
          `GroupID` tinyint unsigned NOT NULL DEFAULT '0',
          `ID` tinyint unsigned NOT NULL DEFAULT '0',
          `Text` longtext,
          `Type` tinyint unsigned NOT NULL DEFAULT '0',
          `Language` tinyint NOT NULL DEFAULT '0',
          `Probability` float NOT NULL DEFAULT '0',
          `Emote` int unsigned NOT NULL DEFAULT '0',
          `Duration` int unsigned NOT NULL DEFAULT '0',
          `Sound` int unsigned NOT NULL DEFAULT '0',
          `BroadcastTextId` int NOT NULL DEFAULT '0',
          `TextRange` tinyint unsigned NOT NULL DEFAULT '0',
          `comment` varchar(255) DEFAULT '',
          PRIMARY KEY (`CreatureID`,`GroupID`,`ID`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        INSERT INTO `creature_text` VALUES
        (36612,1,0,'The Scourge will wash over this world!',14,0,100,0,0,16941,37172,0,'Lord Marrowgar - SAY_AGGRO'),
        (36612,2,0,'BONE STORM!',14,0,100,0,0,16946,37174,0,'Lord Marrowgar - SAY_BONE_STORM'),
        (36612,7,0,'%s creates a whirling storm of bone!',41,0,100,0,0,0,37175,0,'Lord Marrowgar - EMOTE'),
        (1,0,0,'It''s a (test), with \'quotes\' and a comma',12,0,100,0,0,0,NULL,0,NULL);
        SQL;

    public function testColumnsAndRows(): void
    {
        $columns = SqlDump::columns(self::BASE, 'creature_text');
        self::assertSame('CreatureID', $columns[0]);
        self::assertSame('comment', $columns[12]);
        self::assertCount(13, $columns);

        $rows = iterator_to_array(SqlDump::rows(self::BASE, 'creature_text', $columns), false);
        self::assertCount(4, $rows);
        self::assertSame('BONE STORM!', $rows[1]['Text']);
        self::assertSame("It's a (test), with 'quotes' and a comma", $rows[3]['Text']);
        self::assertNull($rows[3]['comment']);
        self::assertNull($rows[3]['BroadcastTextId']);
    }

    public function testInsertWithColumnListAndSeveralTuplesPerLine(): void
    {
        $sql = "DELETE FROM `creature_text` WHERE `CreatureID`=5;\n"
            . "INSERT INTO `creature_text` (`CreatureID`, `GroupID`, `ID`, `Text`, `Type`) VALUES (5, 0, 0, 'one', 14),(5, 1, 0, 'two', 16);\n";
        $rows = iterator_to_array(SqlDump::rows($sql, 'creature_text'), false);

        self::assertCount(2, $rows);
        self::assertSame(['CreatureID' => '5', 'GroupID' => '1', 'ID' => '0', 'Text' => 'two', 'Type' => '16'], $rows[1]);
    }

    public function testCreatureDbTextsAndUpdatesOverride(): void
    {
        $db = new CreatureDb();
        $db->addTexts(self::BASE, SqlDump::columns(self::BASE, 'creature_text'));

        $aggro = $db->texts(36612, 1);
        self::assertSame('yell', $aggro[0]['type']);
        self::assertSame(16941, $aggro[0]['sound']);
        self::assertSame('boss_emote', $db->texts(36612, 7)[0]['type']);
        self::assertSame([], $db->texts(36612, 99));

        $update = "INSERT INTO `creature_text` (`CreatureID`, `GroupID`, `ID`, `Text`, `Type`) VALUES (36612, 1, 0, 'Changed text', 14);";
        self::assertSame(1, $db->addTexts($update, []));
        self::assertSame('Changed text', $db->texts(36612, 1)[0]['text']);
    }

    public function testCreatureTemplateScriptNames(): void
    {
        $sql = <<<'SQL'
            CREATE TABLE `creature_template` (
              `entry` int unsigned NOT NULL DEFAULT '0',
              `name` char(100) NOT NULL DEFAULT '0',
              `ScriptName` char(64) NOT NULL DEFAULT '',
              `VerifiedBuild` int DEFAULT NULL,
              PRIMARY KEY (`entry`)
            ) ENGINE=InnoDB;
            INSERT INTO `creature_template` VALUES
            (36612,'Lord Marrowgar','boss_lord_marrowgar',12340),
            (37957,'Lord Marrowgar (1)','',12340),
            (36619,'Bone Spike','npc_bone_spike',12340),
            (38711,'Bone Spike','npc_bone_spike',12340);
            SQL;
        $db = new CreatureDb();
        $db->addTemplates($sql, SqlDump::columns($sql, 'creature_template'));

        self::assertSame([36612], $db->entriesForScript('boss_lord_marrowgar'));
        self::assertSame([36619, 38711], $db->entriesForScript('npc_bone_spike'));
        self::assertSame([], $db->entriesForScript('npc_unknown'));
        self::assertSame('Lord Marrowgar', $db->name(36612));
    }
}
