<?php

declare(strict_types=1);

namespace AcExtract\Tests\Data;

use AcExtract\Data\Dbc;
use AcExtract\Data\SpellDb;
use AcExtract\Tests\Support\DbcBuilder;
use AcExtract\Tests\Support\Workspace;
use PHPUnit\Framework\TestCase;

final class SpellDbTest extends TestCase
{
    private Workspace $workspace;

    protected function setUp(): void
    {
        $this->workspace = new Workspace();
        DbcBuilder::writeSpellFixtures($this->workspace->mkdir('dbc'));
    }

    protected function tearDown(): void
    {
        $this->workspace->remove();
    }

    public function testDbcReader(): void
    {
        $dbc = new Dbc((new DbcBuilder(3))->row([0 => 7, 1 => 42, 2 => 'seven'])->row([0 => 9, 2 => 'nine'])->build());

        self::assertSame(2, $dbc->records);
        self::assertSame(3, $dbc->fields);
        self::assertTrue($dbc->has(9));
        self::assertFalse($dbc->has(8));
        self::assertSame(42, $dbc->field(7, 1));
        self::assertSame('nine', $dbc->string(9, 2));
        self::assertNull($dbc->field(8, 1));
        self::assertSame([7, 9], $dbc->ids());
    }

    public function testRejectsFilesThatAreNotWdbc(): void
    {
        $this->expectException(\RuntimeException::class);
        new Dbc('MPQ' . str_repeat("\0", 40));
    }

    public function testSpellFacts(): void
    {
        $spells = SpellDb::load($this->workspace->path('dbc'));

        self::assertTrue($spells->existsInClient(69057));
        self::assertFalse($spells->existsInClient(99999));
        self::assertSame('Bone Spike Graveyard', $spells->name(69057));
        self::assertSame(3000, $spells->castTime(69057));
        self::assertSame(0, $spells->castTime(69140));
        self::assertNull($spells->duration(69057));
        self::assertSame(60000, $spells->duration(69076));
        self::assertSame([69075], $spells->triggers(69076));
        self::assertSame([69166], $spells->triggers(69165));
        self::assertSame(30000, $spells->cooldown(69165));
        self::assertNull($spells->castTime(99999));
    }

    public function testDifficultyVariants(): void
    {
        $spells = SpellDb::load($this->workspace->path('dbc'));

        $expected = ['10N' => 69057, '25N' => 70826, '10H' => 72088, '25H' => 72089];
        self::assertSame($expected, $spells->variants(69057));
        self::assertSame($expected, $spells->variants(72089), 'every member of a row maps to that row');
        self::assertSame([72088, 69057, 70826, 72089], $spells->family(72088));
        self::assertSame(['10N' => 69076, '25N' => 69076, '10H' => 69076, '25H' => 69076], $spells->variants(69076));
        self::assertFalse($spells->hasDifficultyRow(69076));
    }

    public function testServerSideDataFromAzerothCore(): void
    {
        $ac = $this->workspace->mkdir('ac/data/sql/base/db_world');
        file_put_contents("$ac/spelldifficulty_dbc.sql", "INSERT INTO `spelldifficulty_dbc` VALUES\n(9001,69140,69195,0,0);\n");
        file_put_contents(
            "$ac/spell_dbc.sql",
            "CREATE TABLE `spell_dbc` (\n  `ID` int NOT NULL DEFAULT '0',\n  `Name_Lang_enUS` varchar(100) DEFAULT NULL,\n  PRIMARY KEY (`ID`)\n) ENGINE=InnoDB;\n"
            . "INSERT INTO `spell_dbc` VALUES\n(88888,'Server Side Spell');\n"
        );
        $spells = SpellDb::load($this->workspace->path('dbc'), $this->workspace->path('ac'));

        // Heroic falls back to the normal id of the same raid size when the row has no heroic entry.
        self::assertSame(['10N' => 69140, '25N' => 69195, '10H' => 69140, '25H' => 69195], $spells->variants(69140));
        self::assertTrue($spells->isServerOnly(88888));
        self::assertSame('Server Side Spell', $spells->name(88888));
        self::assertFalse($spells->existsInClient(88888));
        self::assertSame(['id' => 88888, 'name' => 'Server Side Spell', 'client' => false, 'serverOnly' => true], $spells->describe(88888));
    }

    public function testWorksWithoutClientData(): void
    {
        $spells = SpellDb::load($this->workspace->path('missing'));

        self::assertFalse($spells->hasClientData());
        self::assertNull($spells->name(69057));
        self::assertSame([69057], $spells->family(69057));
    }
}
