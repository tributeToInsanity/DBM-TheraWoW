<?php

declare(strict_types=1);

namespace AcExtract\Tests\Extract;

use AcExtract\Data\CreatureDb;
use AcExtract\Data\SpellDb;
use AcExtract\Extract\BossExtractor;
use AcExtract\Lua\JournalBuilder;
use AcExtract\Tests\Support\DbcBuilder;
use AcExtract\Tests\Support\Workspace;
use PHPUnit\Framework\TestCase;

final class BossExtractorTest extends TestCase
{
    private static Workspace $workspace;

    private static SpellDb $spells;

    /** @var array<string,array<string,mixed>> */
    private static array $extracts = [];

    /** @var array<string,mixed> */
    private static array $raid;

    public static function setUpBeforeClass(): void
    {
        self::$workspace = new Workspace();
        DbcBuilder::writeSpellFixtures(self::$workspace->mkdir('dbc'));
        $scripts = self::$workspace->mkdir('ac/src/scripts');
        foreach (['boss_lord_marrowgar.cpp', 'boss_sindragosa.cpp'] as $file) {
            copy(__DIR__ . '/../fixtures/ac/' . $file, "$scripts/$file");
        }
        file_put_contents("$scripts/instance.h", "enum SharedSpells\n{\n    SPELL_BERSERK = 26662,\n};\n");

        $creatures = new CreatureDb();
        $creatures->addTemplates(
            "INSERT INTO `creature_template` VALUES\n(36612,'Lord Marrowgar','boss_lord_marrowgar'),\n(36672,'Coldflame','npc_coldflame'),\n(36853,'Sindragosa','boss_sindragosa');",
            ['entry', 'name', 'ScriptName']
        );
        $creatures->addTexts(
            "INSERT INTO `creature_text` (`CreatureID`, `GroupID`, `ID`, `Text`, `Type`, `comment`) VALUES\n"
            . "(36612, 2, 0, 'BONE STORM!', 14, 'Lord Marrowgar - SAY_BONE_STORM'),\n"
            . "(36612, 7, 0, '%s creates a whirling storm of bone!', 41, 'Lord Marrowgar - EMOTE_BONE_STORM'),\n"
            . "(36853, 9, 0, 'Now feel my master''s limitless power and despair!', 14, 'Sindragosa - SAY_PHASE_2');",
            []
        );

        self::$raid = [
            'key' => 'mini', 'name' => 'Mini Raid', 'luaKey' => 'MiniRaid', 'mapId' => 631,
            'scriptDir' => 'src/scripts', 'sharedHeaders' => ['instance.h'], 'dbmDir' => 'DBM-Icecrown',
            'bosses' => [
                ['key' => 'lord_marrowgar', 'journal' => 'LordMarrowgar', 'name' => 'Lord Marrowgar', 'npcId' => 36612, 'order' => 1, 'files' => ['boss_lord_marrowgar.cpp'], 'dbm' => 'x.lua'],
                ['key' => 'sindragosa', 'journal' => 'Sindragosa', 'name' => 'Sindragosa', 'npcId' => 36853, 'order' => 2, 'files' => ['boss_sindragosa.cpp'], 'dbm' => 'y.lua'],
            ],
        ];
        self::$spells = SpellDb::load(self::$workspace->path('dbc'));
        $extractor = new BossExtractor(self::$workspace->path('ac'), self::$spells, $creatures);
        foreach (self::$raid['bosses'] as $boss) {
            self::$extracts[$boss['key']] = $extractor->extract(self::$raid, $boss);
        }
    }

    public static function tearDownAfterClass(): void
    {
        self::$workspace->remove();
    }

    /** @return array<string,mixed> */
    private static function event(string $boss, string $name, ?string $class = null): array
    {
        foreach (self::$extracts[$boss]['events'] as $event) {
            if ($event['event'] === $name && ($class === null || $event['class'] === $class)) {
                return $event;
            }
        }
        self::fail("No event $name");
    }

    public function testClassesAreMappedToCreaturesAndMainClassIsDetected(): void
    {
        $classes = array_column(self::$extracts['lord_marrowgar']['classes'], null, 'name');

        self::assertSame([36612], $classes['boss_lord_marrowgar']['npcIds']);
        self::assertTrue($classes['boss_lord_marrowgar']['main']);
        self::assertSame([36672], $classes['npc_coldflameAI']['npcIds']);
        self::assertFalse($classes['npc_coldflameAI']['main']);
        self::assertSame('other', $classes['BoneStormMoveTargetSelector']['kind']);
    }

    public function testEnumsAreGroupedAndSpellsDescribed(): void
    {
        $enums = self::$extracts['lord_marrowgar']['enums'];

        self::assertSame(69076, $enums['spells']['SPELL_BONE_STORM']['value']);
        self::assertSame('boss_lord_marrowgar.cpp', $enums['spells']['SPELL_BONE_STORM']['file']);
        self::assertSame(46, $enums['spells']['SPELL_BONE_STORM']['line']);
        self::assertSame('Bone Storm', $enums['spells']['SPELL_BONE_STORM']['spell']['name']);
        self::assertSame([69075], $enums['spells']['SPELL_BONE_STORM']['spell']['triggers']);
        self::assertSame(72089, $enums['spells']['SPELL_BONE_SPIKE_GRAVEYARD']['spell']['variants']['25H']);
        self::assertArrayHasKey('EVENT_WARN_BONE_STORM', $enums['events']);
        self::assertArrayHasKey('SAY_BONE_STORM', $enums['texts']);
        self::assertSame('(shared header)', $enums['spells']['SPELL_BERSERK']['file']);
    }

    public function testEventSummary(): void
    {
        $storm = self::event('lord_marrowgar', 'EVENT_WARN_BONE_STORM');

        self::assertTrue($storm['main']);
        self::assertSame([69076], array_column($storm['spells'], 'spellId'));
        self::assertSame([45000, 50000], [$storm['initial'][0]['min'], $storm['initial'][0]['max']]);
        self::assertSame(['type' => 'engage', 'method' => 'Reset'], $storm['initial'][0]['from']);
        self::assertSame(130, $storm['initial'][0]['line']);
        self::assertSame([90000, 95000], [$storm['repeat'][0]['min'], $storm['repeat'][0]['max']]);
        self::assertSame(['EVENT_BEGIN_BONE_STORM'], $storm['triggers']);
        self::assertSame(['BONE STORM!', '%s creates a whirling storm of bone!'], array_column($storm['talks'], 'say', 'text') === []
            ? []
            : [array_column($storm['talks'], 'say', 'text')['SAY_BONE_STORM'], array_column($storm['talks'], 'say', 'text')['EMOTE_BONE_STORM']]);

        $spike = self::event('lord_marrowgar', 'EVENT_SPELL_BONE_SPIKE_GRAVEYARD');
        self::assertCount(2, $spike['initial']);
        self::assertSame('event', $spike['initial'][1]['from']['type']);
        self::assertSame('EVENT_END_BONE_STORM', $spike['initial'][1]['from']['label']);
        self::assertSame(['10N', '25N'], $spike['initial'][1]['difficulty']);
    }

    public function testTalksCarryCreatureText(): void
    {
        $talks = array_column(self::$extracts['lord_marrowgar']['talks'], null, 'text');

        self::assertSame(2, $talks['SAY_BONE_STORM']['group']);
        self::assertSame('BONE STORM!', $talks['SAY_BONE_STORM']['texts'][0]['text']);
        self::assertSame('yell', $talks['SAY_BONE_STORM']['texts'][0]['type']);
        self::assertSame('class', $talks['SAY_BONE_STORM']['matchedBy']);
        self::assertSame([], $talks['SAY_AGGRO']['texts']);
        self::assertStringContainsString('TODO verify', $talks['SAY_AGGRO']['note']);
    }

    public function testPollingBranchIsMarkedAsRetry(): void
    {
        $check = self::event('sindragosa', 'EVENT_THIRD_PHASE_CHECK');

        self::assertCount(1, $check['repeat']);
        self::assertSame(5000, $check['repeat'][0]['min']);
        self::assertTrue($check['repeat'][0]['retry'], 'the 5 s re-check runs only while nothing is cast');
    }

    public function testHealthPhaseTransition(): void
    {
        $transitions = self::$extracts['sindragosa']['phaseTransitions'];
        $health = array_values(array_filter($transitions, static fn (array $t): bool => $t['trigger']['type'] === 'health'));

        // 35%: last phase. 20%: only an emote for the weekly quest.
        self::assertSame([35, 20], array_map(static fn (array $t): int => $t['trigger']['below'], $health));
        self::assertSame(['talk'], array_column($health[1]['actions'], 'type'));
        self::assertSame('DamageTaken', $health[0]['method']);
        self::assertSame('boss_sindragosaAI', $health[0]['class']);
        $scheduled = array_values(array_filter($health[0]['actions'], static fn (array $a): bool => $a['type'] === 'schedule'));
        self::assertSame('EVENT_THIRD_PHASE_CHECK', $scheduled[0]['event']);
        self::assertSame(1000, $scheduled[0]['min']);
        self::assertSame(461, $scheduled[0]['line']);
    }

    public function testHealthTriggerParsing(): void
    {
        self::assertSame(35, BossExtractor::healthTrigger(['!_isThirdPhase && !HealthAbovePct(35)'])['below']);
        self::assertSame(30, BossExtractor::healthTrigger(['me->HealthBelowPctDamaged(30, damage)'])['below']);
        self::assertSame(50.5, BossExtractor::healthTrigger(['me->GetHealthPct() < 50.5f'])['below']);
        self::assertNull(BossExtractor::healthTrigger(['HealthAbovePct(35)']));
        self::assertNull(BossExtractor::healthTrigger(['!HealthBelowPct(35)']));
        self::assertNull(BossExtractor::healthTrigger(['IsHeroic()']));
    }

    public function testDifficultyBranchesAndUnparsed(): void
    {
        $branches = self::$extracts['lord_marrowgar']['difficultyBranches'];
        $kinds = array_count_values(array_column($branches, 'kind'));

        self::assertSame(1, $kinds['raid_mode']);
        $raidMode = array_values(array_filter($branches, static fn (array $b): bool => $b['kind'] === 'raid_mode'))[0];
        self::assertSame(['10N' => '20000', '25N' => '30000', '10H' => '20000', '25H' => '30000'], $raidMode['values']);
        $normalOnly = array_values(array_filter($branches, static fn (array $b): bool => ($b['line'] ?? 0) === 269))[0];
        self::assertSame(['10N', '25N'], $normalOnly['difficulty']);

        self::assertSame([], self::$extracts['lord_marrowgar']['unparsed']);
        self::assertSame([385], array_column(self::$extracts['sindragosa']['unparsed'], 'line'));
    }

    public function testSourceBlock(): void
    {
        $source = self::$extracts['lord_marrowgar']['source'];

        self::assertSame(['boss_lord_marrowgar.cpp'], $source['files']);
        self::assertSame('src/scripts', $source['scriptDir']);
        self::assertNull($source['commit'], 'the test tree is not a git checkout');
    }

    public function testJournalData(): void
    {
        $data = (new JournalBuilder(self::$spells))->build(self::$raid, self::$extracts);

        self::assertSame('Mini Raid', $data['name']);
        self::assertSame(['LordMarrowgar', 'Sindragosa'], array_column($data['bosses'], 'key'));
        $boss = $data['bosses'][0];
        self::assertSame(36612, $boss['npcId']);
        self::assertSame(['general', 'tank', 'healer', 'melee', 'ranged'], array_keys($boss['strategy']));

        $abilities = array_column($boss['phases'][0]['abilities'], null, 'spellId');
        self::assertSame([69057, 69140, 69076, 26662], array_keys($abilities));
        $spike = $abilities[69057];
        self::assertSame('Bone Spike Graveyard', $spike['name']);
        self::assertSame([69057, 70826, 72088, 72089], $spike['spellIds']);
        self::assertEquals(['min' => 10, 'max' => 15], $spike['timer']['first']);
        self::assertEquals(['min' => 15, 'max' => 20], $spike['timer']['cd']);
        self::assertSame('boss_lord_marrowgar.cpp:201', $spike['timer']['source']);
        self::assertSame('boss_lord_marrowgar.cpp:128', $spike['timer']['firstSource']);
        self::assertSame('', $spike['text']);
        self::assertFalse($spike['important']);

        // SPELL_BONE_SLICE etc. are not in the test DBC: they must be listed, not dropped.
        self::assertNotEmpty(array_filter($boss['verify'], static fn (string $v): bool => str_contains($v, 'SPELL_BONE_SLICE = 69055 is not in the client Spell.dbc')));
        $sindragosa = $data['bosses'][1];
        self::assertNotEmpty(array_filter($sindragosa['verify'], static fn (string $v): bool => str_contains($v, 'unparsed offset at boss_sindragosa.cpp:385')));
    }
}
