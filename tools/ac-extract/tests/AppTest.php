<?php

declare(strict_types=1);

namespace AcExtract\Tests;

use AcExtract\App;
use AcExtract\Tests\Support\DbcBuilder;
use AcExtract\Tests\Support\TranscriptorLog as T;
use AcExtract\Tests\Support\Workspace;
use PHPUnit\Framework\TestCase;

/** Runs the command line end to end against a miniature AzerothCore tree. */
final class AppTest extends TestCase
{
    private Workspace $workspace;

    /** @var resource */
    private $stdout;

    /** @var resource */
    private $stderr;

    protected function setUp(): void
    {
        $this->workspace = new Workspace();
        $w = $this->workspace;
        DbcBuilder::writeSpellFixtures($w->mkdir('dbc'));
        $scripts = $w->mkdir('ac/src/scripts');
        copy(__DIR__ . '/fixtures/ac/boss_festergut.cpp', "$scripts/boss_festergut.cpp");
        $w->write('ac/src/scripts/instance.h', "enum SharedSpells\n{\n    SPELL_BERSERK2 = 47008,\n};\n");
        $w->write(
            'ac/data/sql/base/db_world/creature_template.sql',
            "CREATE TABLE `creature_template` (\n  `entry` int unsigned NOT NULL DEFAULT '0',\n  `name` char(100) NOT NULL DEFAULT '0',\n  `ScriptName` char(64) NOT NULL DEFAULT '',\n  PRIMARY KEY (`entry`)\n) ENGINE=InnoDB;\n"
            . "INSERT INTO `creature_template` VALUES\n(36626,'Festergut','boss_festergut');\n"
        );
        $w->write(
            'ac/data/sql/updates/db_world/2026_01_01_00.sql',
            "INSERT INTO `creature_text` (`CreatureID`, `GroupID`, `ID`, `Text`, `Type`, `comment`) VALUES (36626, 1, 0, 'Fun time!', 14, 'Festergut - SAY_AGGRO');\n"
        );
        $w->mkdir('dbm/DBM-Icecrown/ThePlagueworks');
        copy(__DIR__ . '/fixtures/dbm/Festergut.lua', $w->path('dbm/DBM-Icecrown/ThePlagueworks/Festergut.lua'));
        $w->write('tool/config/raids/mini.php', <<<'PHP'
            <?php
            return [
                'key' => 'mini', 'name' => 'Mini Raid', 'luaKey' => 'MiniRaid', 'mapId' => 631,
                'scriptDir' => 'src/scripts', 'sharedHeaders' => ['instance.h'], 'dbmDir' => 'DBM-Icecrown',
                'bosses' => [[
                    'key' => 'festergut', 'journal' => 'Festergut', 'name' => 'Festergut', 'npcId' => 36626, 'order' => 1,
                    'files' => ['boss_festergut.cpp'], 'dbm' => 'ThePlagueworks/Festergut.lua',
                ]],
            ];
            PHP);
        $this->stdout = fopen('php://memory', 'w+');
        $this->stderr = fopen('php://memory', 'w+');
    }

    protected function tearDown(): void
    {
        $this->workspace->remove();
    }

    /** @param list<string> $args */
    private function runApp(array $args): int
    {
        $w = $this->workspace;
        $app = new App($w->path('tool'), $this->stdout, $this->stderr);

        return $app->run([...$args, '--ac=' . $w->path('ac'), '--dbc=' . $w->path('dbc'), '--dbm=' . $w->path('dbm'), '--out=' . $w->path('out')]);
    }

    private function read(mixed $stream): string
    {
        rewind($stream);

        return (string) stream_get_contents($stream);
    }

    public function testAllWritesExtractReportAndLua(): void
    {
        self::assertSame(0, $this->runApp(['all', 'mini']), $this->read($this->stderr));

        $json = json_decode((string) file_get_contents($this->workspace->path('out/data/ac/mini/festergut.json')), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('festergut', $json['boss']);
        self::assertSame(36626, $json['npcId']);
        self::assertCount(13, $json['schedules']);
        self::assertSame([], $json['unparsed']);
        foreach ($json['schedules'] as $schedule) {
            self::assertSame('boss_festergut.cpp', $schedule['file']);
            self::assertGreaterThan(0, $schedule['line']);
        }
        $aggro = array_values(array_filter($json['talks'], static fn (array $t): bool => $t['text'] === 'SAY_AGGRO'))[0];
        self::assertSame('Fun time!', $aggro['texts'][0]['text'], 'creature_text from an update file');

        $report = (string) file_get_contents($this->workspace->path('out/reports/timer-diff-mini.md'));
        self::assertStringContainsString('| 1 | Festergut | 1 | 3 | 2 | 0 | 0 | 1 | 0 | 0 |', $report);

        $lua = (string) file_get_contents($this->workspace->path('out/data/generated/MiniRaid.lua'));
        self::assertStringContainsString('DBMJ_Data["MiniRaid"] = {', $lua);
        self::assertStringContainsString('key = "Festergut"', $lua);
        self::assertStringContainsString('source = "boss_festergut.cpp:240"', $lua);
        self::assertStringContainsString('difficulties = { "10H", "25H" }', $lua);
    }

    public function testDiffListsChangesAgainstAGitBaseline(): void
    {
        $dbm = $this->workspace->path('dbm');
        $git = static function (string ...$args) use ($dbm): void {
            exec('git -C ' . escapeshellarg($dbm) . ' -c user.name=test -c user.email=test@example.invalid ' . implode(' ', array_map('escapeshellarg', $args)) . ' 2>&1', $out, $code);
            self::assertSame(0, $code, implode("\n", $out));
        };
        $git('init', '-q');
        $git('add', '-A');
        $git('commit', '-q', '-m', 'baseline');
        self::assertSame(0, $this->runApp(['extract', 'mini']), $this->read($this->stderr));

        self::assertSame(0, $this->runApp(['diff', 'mini', '--baseline=HEAD']), $this->read($this->stderr));
        self::assertStringContainsString('No timer value differs from the baseline.', (string) file_get_contents($this->workspace->path('out/reports/timer-diff-mini.md')));

        $module = $this->workspace->path('dbm/DBM-Icecrown/ThePlagueworks/Festergut.lua');
        $lua = (string) file_get_contents($module);
        self::assertSame(1, preg_match('/^local (timer\w+)\s*=\s*mod:New\w*Timer\(([^,)]+)/m', $lua, $m));
        file_put_contents($module, str_replace($m[0], "local {$m[1]} = mod:NewCDTimer(99", $lua) . "\n-- trailing change\n");
        $this->workspace->write('dbm/DBM-Icecrown/Trash.lua', "local timerNew = mod:NewNextTimer(7, 1) -- AC: boss_festergut.cpp:1\n");

        self::assertSame(0, $this->runApp(['diff', 'mini', '--baseline=HEAD']), $this->read($this->stderr));
        $report = (string) file_get_contents($this->workspace->path('out/reports/timer-diff-mini.md'));
        self::assertStringContainsString('### Festergut (`DBM-Icecrown/ThePlagueworks/Festergut.lua`)', $report);
        self::assertStringContainsString("| `{$m[1]}` | definition (NewCDTimer) | `{$m[2]}` | `99` | - |", $report);
        self::assertStringContainsString('### Trash (`DBM-Icecrown/Trash.lua`)', $report, 'untracked module files are listed too');
        self::assertStringContainsString('| `timerNew` | definition (NewNextTimer) | new | `7` | boss_festergut.cpp:1 | L1 |', $report);
        self::assertLessThan(strpos($report, '## 1. Festergut'), strpos($report, '## Changes against upstream'), 'section sits between summary and boss sections');

        self::assertSame(1, $this->runApp(['diff', 'mini', '--baseline=no-such-ref']));
        self::assertStringContainsString('Cannot resolve baseline no-such-ref', $this->read($this->stderr));
    }

    public function testDiffWithoutGitRepositorySkipsTheChangesSection(): void
    {
        self::assertSame(0, $this->runApp(['extract', 'mini']), $this->read($this->stderr));
        self::assertSame(0, $this->runApp(['diff', 'mini']), $this->read($this->stderr));
        self::assertStringNotContainsString('Changes against upstream', (string) file_get_contents($this->workspace->path('out/reports/timer-diff-mini.md')));
    }

    /** @param array<string,mixed> $text */
    private function writeJournalText(array $text): void
    {
        $this->workspace->write('out/data/journal/mini/festergut.php', '<?php return ' . var_export($text, true) . ';');
    }

    /** @return array<string,mixed> */
    private static function festergutText(): array
    {
        return [
            'summary' => 'A tank and spank fight with a hard enrage.',
            'phases' => [[
                'name' => 'Single phase',
                'trigger' => 'Start of the encounter',
                'abilities' => [
                    [
                        'spell' => 69278, 'roles' => ['ranged', 'healer'], 'important' => true,
                        'text' => ['Spores on players.', 'Stack on them.'], 'timer' => 'EVENT_GAS_SPORE',
                        'arrow' => ['mode' => 'to', 'aura' => 69279, 'time' => 12],
                    ],
                    ['spell' => 69165, 'text' => 'Three inhales, then Pungent Blight.', 'timer' => ['event' => 'EVENT_INHALE_BLIGHT', 'cd' => 215]],
                    ['spell' => 72296, 'text' => 'Goo on the floor.', 'heroicOnly' => true, 'heroic' => 'Move.', 'timer' => 'EVENT_FESTERGUT_GOO'],
                    ['spell' => 47008, 'text' => 'Enrage.', 'timer' => ['first' => 123, 'firstNote' => 'hard enrage']],
                    ['name' => 'Positioning', 'icon' => 'Interface\\Icons\\Ability_Rogue_Sprint', 'size' => 25, 'text' => 'Ranged stand in two groups.'],
                ],
            ]],
            'strategy' => [
                'general' => 'Kill it.', 'tank' => ['Swap at nine stacks.', 'Face it away.'], 'healer' => 'Heal.',
                'melee' => 'Hit it.', 'ranged' => 'Spread.',
            ],
            'heroic' => 'Malleable Goo is added.',
            'verify' => ['Spore count on 25-player.'],
        ];
    }

    public function testJournalMergesTextsWithTimersFromTheExtract(): void
    {
        $this->writeJournalText(self::festergutText());

        self::assertSame(0, $this->runApp(['all', 'mini']), $this->read($this->stderr));
        self::assertStringContainsString('(1 bosses, 5 abilities)', $this->read($this->stdout));

        $lua = (string) file_get_contents($this->workspace->path('out/DBM-Journal/Data/MiniRaid.lua'));
        self::assertStringContainsString('DBMJ_Data["MiniRaid"] = {', $lua);
        self::assertStringContainsString('zone = "Mini Raid"', $lua, 'zone defaults to the raid name');
        self::assertStringContainsString('key = "Festergut"', $lua, 'bosses are keyed by the DBM mod name');

        // Gas Spore: values and both source lines come from the extract.
        $spore = self::between($lua, 'spellId = 69278', 'spellId = 69165');
        self::assertStringContainsString('name = "Gas Spore"', $spore);
        self::assertStringContainsString('roles = { "healer", "ranged" }', $spore, 'roles in a fixed order');
        self::assertStringContainsString('important = true', $spore);
        self::assertStringContainsString('text = "Spores on players.\\nStack on them."', $spore);
        self::assertStringContainsString('first = { min = 20, max = 25 }', $spore);
        self::assertStringContainsString('cd = { min = 40, max = 45 }', $spore);
        self::assertStringContainsString('source = "boss_festergut.cpp:221"', $spore);
        self::assertStringContainsString('firstSource = "boss_festergut.cpp:125"', $spore);
        self::assertStringContainsString('arrow = { mode = "to", aura = 69279, time = 12 }', $spore, 'the default "show" is left out');

        // Inhale Blight: the repeat is named by source line.
        $inhale = self::between($lua, 'spellId = 69165', 'spellId = 72296');
        self::assertStringContainsString('first = { min = 25, max = 30 }', $inhale);
        self::assertStringContainsString('cd = { min = 34, max = 34 }', $inhale);
        self::assertStringContainsString('source = "boss_festergut.cpp:215"', $inhale);

        $goo = self::between($lua, 'spellId = 72296', 'spellId = 47008');
        self::assertStringContainsString('heroicOnly = true', $goo);
        self::assertStringContainsString('heroicText = "Move."', $goo);

        $berserk = self::between($lua, 'spellId = 47008', 'name = "Positioning"');
        self::assertStringContainsString('first = { min = 300, max = 300 }', $berserk);
        self::assertStringContainsString('firstNote = "hard enrage"', $berserk);
        self::assertStringContainsString('source = "boss_festergut.cpp:123"', $berserk);
        self::assertStringNotContainsString('cd =', $berserk);

        $positioning = self::between($lua, 'name = "Positioning"', 'strategy = {');
        self::assertStringContainsString('size = 25', $positioning);
        self::assertStringNotContainsString('spellId', $positioning);
        self::assertStringNotContainsString('timer', $positioning);

        self::assertStringContainsString('tank = "Swap at nine stacks.\\nFace it away."', $lua);
        self::assertStringContainsString('heroic = "Malleable Goo is added."', $lua);
        self::assertStringContainsString('verify = { "Spore count on 25-player." }', $lua);
    }

    public function testJournalRefusesTextsThatDoNotMatchTheSources(): void
    {
        $text = self::festergutText();
        $abilities = &$text['phases'][0]['abilities'];
        $abilities[0]['roles'][] = 'dps';
        $abilities[1]['timer']['cd'] = 999; // stale line reference
        $abilities[2]['timer'] = 'EVENT_DOES_NOT_EXIST';
        $abilities[3]['spell'] = 12345; // not in the client
        $abilities[4]['text'] = '';
        $abilities[4]['colour'] = 'red';
        $abilities[0]['arrow'] = ['mode' => 'sideways', 'aura' => 12345, 'show' => 'nobody', 'target' => 'player', 'time' => 0];
        unset($text['strategy']['melee']);
        $this->writeJournalText($text);

        self::assertSame(0, $this->runApp(['extract', 'mini']));
        self::assertSame(1, $this->runApp(['journal', 'mini']));

        $errors = $this->read($this->stderr);
        self::assertStringContainsString("(spell 69278): unknown role 'dps'", $errors);
        self::assertStringContainsString('no schedule call for EVENT_INHALE_BLIGHT at boss_festergut.cpp:999', $errors);
        self::assertStringContainsString('event EVENT_DOES_NOT_EXIST not found in the extract', $errors);
        self::assertStringContainsString('(spell 12345): spell is not in the client Spell.dbc', $errors);
        self::assertStringContainsString('(Positioning): empty text', $errors);
        self::assertStringContainsString("unknown key 'colour'", $errors);
        self::assertStringContainsString('arrow.mode must be "to" or "away"', $errors);
        self::assertStringContainsString('arrow.show must be "others" or "marked"', $errors);
        self::assertStringContainsString('arrow.aura 12345 is not in the client Spell.dbc', $errors);
        self::assertStringContainsString("unknown arrow key 'target'", $errors);
        self::assertStringContainsString('arrow.time must be a positive number', $errors);
        self::assertStringContainsString('strategy.melee is empty', $errors);
        self::assertStringContainsString('nothing written', $errors);
        self::assertFileDoesNotExist($this->workspace->path('out/DBM-Journal/Data/MiniRaid.lua'));
    }

    /** @return array<string,mixed> */
    private static function raidGroup(): array
    {
        return [
            'intro' => 'For small groups.',
            'base' => 5,
            'slots' => [
                ['id' => 'mt', 'role' => 'tank', 'name' => 'Main tank', 'you' => 'you.', 'bot' => 'a bear.'],
                ['id' => 'ot', 'role' => 'tank', 'name' => 'Second tank', 'bot' => ['default' => 'a knight.', 'melee' => 'a paladin.']],
                ['id' => 'healer', 'role' => 'healer', 'name' => 'Healer', 'you' => 'you.', 'bot' => 'a shaman.'],
                ['id' => 'melee', 'role' => 'melee', 'name' => 'Melee', 'you' => 'you.', 'bot' => 'a paladin.'],
                ['id' => 'ranged', 'role' => 'ranged', 'name' => 'Ranged', 'you' => 'you.', 'bot' => 'a mage.'],
            ],
            'swaps' => ['damage' => ['role' => 'ranged', 'name' => 'Extra damage', 'bot' => 'a hunter.']],
            'sizes' => [7 => ['Ranged.'], 6 => ['Second healer.']],
            'notes' => ['Mark the main tank.'],
        ];
    }

    public function testJournalCarriesTheGroupSetup(): void
    {
        $text = self::festergutText();
        $text['group'] = [
            'setup' => ['ot' => 'damage'], 'setupSize' => 10, 'sizes' => [6 => 'A tank.'],
            'all' => ['Two tanks swap.', 'Bring a healer.'], 'melee' => 'Hit it.',
        ];
        $this->writeJournalText($text);
        $this->workspace->write('out/data/journal/mini/_raid.php', '<?php return ' . var_export(['group' => self::raidGroup()], true) . ';');

        self::assertSame(0, $this->runApp(['all', 'mini']), $this->read($this->stderr));
        $lua = (string) file_get_contents($this->workspace->path('out/DBM-Journal/Data/MiniRaid.lua'));
        $boss = self::between($lua, 'key = "Festergut"', 'verify =');
        self::assertMatchesRegularExpression('/setup = \{ ot = "damage" \},\s*setupSize = 10,\s*sizes = \{\s*\{ size = 6, lines = "A tank\." \},?\s*\},\s*all = "Two tanks swap\.\\\\nBring a healer\.",\s*melee = "Hit it\.",?\s*\}/', $boss);

        $group = self::between($lua, 'intro =', 'bosses = {');
        self::assertStringContainsString('base = 5', $group);
        self::assertMatchesRegularExpression('/role = "tank",\s*name = "Main tank",\s*you = "you\.",\s*bot = \{\s*default = "a bear\."/', $group);
        self::assertMatchesRegularExpression('/name = "Second tank",\s*bot = \{\s*default = "a knight\.",\s*melee = "a paladin\."/', $group, 'no "you" text, bot text per role');
        self::assertMatchesRegularExpression('/swaps = \{\s*damage = \{\s*role = "ranged",\s*name = "Extra damage",\s*bot = \{ default = "a hunter\." \}/', $group);
        self::assertLessThan(strpos($group, 'size = 7'), strpos($group, 'size = 6'), 'sizes are sorted');
        self::assertStringContainsString('notes = "Mark the main tank."', $group);
    }

    public function testJournalRefusesABrokenGroupSetup(): void
    {
        $text = self::festergutText();
        $text['group'] = ['all' => 'Fine.', 'dps' => 'Wrong role.', 'healer' => [], 'setup' => ['xt' => 'damage', 'mt' => 'nothing'], 'setupSize' => 15];
        $this->writeJournalText($text);
        $group = self::raidGroup();
        $group['colour'] = 'red';
        $group['sizes'] = ['five' => ['Tank.'], 6 => []];
        $group['slots'][1]['bot'] = ['healer' => 'only a variant'];
        $group['slots'][2] = ['role' => 'dps', 'name' => '', 'bot' => 'x', 'extra' => 1];
        $group['slots'][3]['id'] = 'mt';
        $group['swaps']['broken'] = ['role' => 'tank', 'name' => 'X', 'bot' => 'y', 'you' => 'not here'];
        unset($group['slots'][4]['you']);
        $this->workspace->write('out/data/journal/mini/_raid.php', '<?php return ' . var_export(['group' => $group, 'loot' => []], true) . ';');

        self::assertSame(0, $this->runApp(['extract', 'mini']));
        self::assertSame(1, $this->runApp(['journal', 'mini']));
        $errors = $this->read($this->stderr);
        self::assertStringContainsString("festergut: unknown group key 'dps'", $errors);
        self::assertStringContainsString('festergut: group.healer is empty', $errors);
        self::assertStringContainsString("_raid: unknown key 'loot'", $errors);
        self::assertStringContainsString("_raid: unknown group key 'colour'", $errors);
        self::assertStringContainsString('group slot 2: bot.default is empty', $errors);
        self::assertStringContainsString('group slot 3: role must be one of tank, healer, melee, ranged', $errors);
        self::assertStringContainsString('group slot 3: empty name', $errors);
        self::assertStringContainsString("group slot 3: unknown key 'extra'", $errors);
        self::assertStringContainsString("no slot with a 'you' text for role healer", $errors);
        self::assertStringContainsString("no slot with a 'you' text for role ranged", $errors);
        self::assertStringContainsString('group slot 3: empty id', $errors);
        self::assertStringContainsString("group slot 4: duplicate id 'mt'", $errors);
        self::assertStringContainsString("group swap 'broken': unknown key 'you'", $errors);
        self::assertStringContainsString("festergut: group.setup: no core slot 'xt'", $errors);
        self::assertStringContainsString("festergut: group.setup: no swap 'nothing'", $errors);
        self::assertStringContainsString('festergut: group.setupSize must be 10 or 25', $errors);
        self::assertStringContainsString("group size 'five' must be a number of players", $errors);
        self::assertStringContainsString('group size 6 is empty', $errors);
    }

    public function testJournalNeedsATextFilePerBoss(): void
    {
        self::assertSame(0, $this->runApp(['all', 'mini']), 'without texts "all" skips the journal');
        self::assertFileDoesNotExist($this->workspace->path('out/DBM-Journal/Data/MiniRaid.lua'));
        self::assertSame(1, $this->runApp(['journal', 'mini']));
        self::assertStringContainsString('festergut: no journal text file', $this->read($this->stderr));
    }

    private static function between(string $text, string $from, string $to): string
    {
        $start = strpos($text, $from);
        self::assertNotFalse($start, "'$from' not found");
        $end = strpos($text, $to, $start + strlen($from));
        self::assertNotFalse($end, "'$to' not found after '$from'");

        return substr($text, $start, $end - $start);
    }

    /** Two 25-player pulls of Festergut and one pull of a boss of another raid. */
    private static function recordedFights(): string
    {
        return T::render([
            T::name('2026-12-12', '20:00:00') => [
                T::line(10, 'DBM_Pull', 'Festergut#0#false#100'),
                T::cast(31, 'SPELL_CAST_START', 69278, 'Gas Spore'),
                T::cast(37, 'SPELL_CAST_START', 69165, 'Inhale Blight'),
                T::cast(71, 'SPELL_CAST_START', 69165, 'Inhale Blight'),
                T::cast(73, 'SPELL_CAST_START', 69278, 'Gas Spore'),
                T::cast(80, 'SPELL_CAST_SUCCESS', 69195, 'Pungent Blight'),
                T::line(90, 'DBM_Wipe', 'Festergut'),
            ],
            T::name('2026-12-13', '21:30:00') => [
                T::line(5, 'DBM_Pull', 'Festergut#0#false#100'),
                T::cast(28, 'SPELL_CAST_START', 69278, 'Gas Spore'),
                T::cast(20, 'SPELL_CAST_START', 69165, 'Inhale Blight'),
                T::line(200, 'DBM_Kill', 'Festergut'),
                T::line(400, 'DBM_Pull', 'Onyxia#0#false#100'),
                T::line(500, 'DBM_Kill', 'Onyxia'),
            ],
        ]);
    }

    public function testCalibrateComparesRecordedFightsWithTheJournal(): void
    {
        $this->writeJournalText(self::festergutText());
        self::assertSame(0, $this->runApp(['extract', 'mini']));
        $log = $this->workspace->write('logs/Transcriptor.lua', self::recordedFights());

        self::assertSame(0, $this->runApp(['calibrate', 'mini', "--log=$log"]), $this->read($this->stderr));
        $out = $this->read($this->stdout);
        self::assertStringContainsString('2 log(s), 3 pull(s)', $out);
        self::assertMatchesRegularExpression('/festergut\s+2 pull\(s\) 25N\s+1 differ/', $out);
        self::assertStringContainsString('1 pull(s) of encounters outside Mini Raid were skipped', $out);

        $report = (string) file_get_contents($this->workspace->path('out/reports/calibration-festergut-2026-12-13.md'));
        self::assertStringContainsString('| 1 | 2026-12-12 20:00:00 | 25N | wipe | 1:20 |  |', $report);
        self::assertStringContainsString('| 2 | 2026-12-13 21:30:00 | 25N | kill | 3:15 |  |', $report);
        self::assertStringContainsString('| Gas Spore | 69278 | cast start | 21 / 22 / 23 (2) | 20-25 | 42 (1) | 40-45 | ok | `boss_festergut.cpp:221` |', $report);
        self::assertStringContainsString('| Inhale Blight | 69165 | cast start | 15 / 21 / 27 (2) | 25-30 | 34 (1) | 34 | DIFFERS (first) |', $report);
        self::assertStringContainsString('| Berserk | 47008 |  |  | 300 |  |  | not seen |', $report);
        self::assertStringNotContainsString('Malleable Goo', $report, 'heroic only');
        self::assertStringContainsString('| 69195 | Pungent Blight | Festergut (36626) | cast success | 1 | 70 (1) |  |', $report);
        self::assertStringNotContainsString('Secret', $report . $out, 'no character or realm name');

        self::assertDirectoryDoesNotExist($this->workspace->path('out/data/calibration'), 'nothing is written without --write');
        self::assertFileDoesNotExist($this->workspace->path('out/DBM-Journal/Data/MiniRaid.lua'));
    }

    public function testCalibrateWriteStoresTheValuesInTheJournalData(): void
    {
        $this->writeJournalText(self::festergutText());
        self::assertSame(0, $this->runApp(['extract', 'mini']));
        $log = $this->workspace->write('logs/Transcriptor.lua', self::recordedFights());

        self::assertSame(0, $this->runApp(['calibrate', 'mini', "--log=$log", '--write']), $this->read($this->stderr));
        $data = json_decode((string) file_get_contents($this->workspace->path('out/data/calibration/mini/festergut.json')), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(2, $data['difficulties']['25N']['pulls']);
        self::assertSame(['2026-12-12', '2026-12-13'], $data['difficulties']['25N']['dates']);
        self::assertSame(['min' => 21, 'median' => 22, 'max' => 23, 'n' => 2], $data['difficulties']['25N']['abilities']['69278']['first']);

        $lua = (string) file_get_contents($this->workspace->path('out/DBM-Journal/Data/MiniRaid.lua'));
        $spore = self::between($lua, 'spellId = 69278', 'spellId = 69165');
        self::assertStringContainsString('observed = {', $spore);
        self::assertStringContainsString('["25N"] = {', $spore);
        self::assertStringContainsString('pulls = 2', $spore);
        self::assertStringContainsString('first = { min = 21, median = 22, max = 23, n = 2 }', $spore);
        self::assertStringContainsString('cd = { min = 42, median = 42, max = 42, n = 1 }', $spore);
        self::assertStringContainsString('first = { min = 20, max = 25 }', $spore, 'the script values stay');
        self::assertStringNotContainsString('observed', self::between($lua, 'spellId = 47008', 'name = "Positioning"'), 'never seen: nothing added');

        // A later "journal" run keeps the values; a boss filter that matches nothing reports it.
        self::assertSame(0, $this->runApp(['journal', 'mini']));
        self::assertStringContainsString('observed = {', (string) file_get_contents($this->workspace->path('out/DBM-Journal/Data/MiniRaid.lua')));
        self::assertSame(0, $this->runApp(['calibrate', 'mini', "--log=$log", '--boss=nobody']));
        self::assertStringContainsString('No recorded pull of a Mini Raid boss (nobody)', $this->read($this->stdout));
    }

    public function testCalibrateFindsTheNewestLogOfTheClientWithoutNamingTheAccount(): void
    {
        $w = $this->workspace;
        $old = $w->write('wow/WTF/Account/SECRETACCOUNT/SavedVariables/Transcriptor.lua', "\nTranscriptDB = {\n}\n");
        $new = $w->write('wow/WTF/Account/OTHERSECRET/SavedVariables/Transcriptor.lua', self::recordedFights());
        touch($old, time() - 3600);
        touch($new, time());

        self::assertSame(0, $this->runApp(['calibrate', 'mini', '--wow=' . $w->path('wow')]), $this->read($this->stderr));
        $out = $this->read($this->stdout);
        self::assertStringContainsString('Read WTF/Account/<account>/SavedVariables/Transcriptor.lua (newest of 2 accounts)', $out);
        self::assertStringContainsString('3 pull(s)', $out);
        self::assertStringNotContainsString('SECRET', $out . $this->read($this->stderr));
        self::assertStringContainsString('nothing to compare with', $this->read($this->stderr), 'no journal data: spells are only listed');
        self::assertStringContainsString('No journal data for this boss', (string) file_get_contents($w->path('out/reports/calibration-festergut-2026-12-13.md')));

        self::assertSame(1, $this->runApp(['calibrate', 'mini', '--wow=' . $w->path('nowhere')]));
        self::assertStringContainsString('did you log out or /reload', $this->read($this->stderr));
        self::assertSame(1, $this->runApp(['calibrate', 'mini', '--log=' . $w->path('nope.lua')]));
        self::assertStringContainsString('No such file', $this->read($this->stderr));
    }

    public function testDiffWithoutExtractExplainsWhatToRun(): void
    {
        self::assertSame(1, $this->runApp(['diff', 'mini']));
        self::assertStringContainsString('Run: ac-extract extract mini', $this->read($this->stderr));
    }

    public function testListAndErrors(): void
    {
        self::assertSame(0, $this->runApp(['list']));
        self::assertStringContainsString('mini', $this->read($this->stdout));
        self::assertSame(1, $this->runApp(['extract', 'nope']));
        self::assertStringContainsString('Unknown raid nope', $this->read($this->stderr));
        self::assertSame(1, $this->runApp(['frobnicate', 'mini']));
        self::assertSame(1, $this->runApp(['extract', 'mini', '--bogus']));
    }

    public function testMissingClientDataIsAWarningNotAnError(): void
    {
        $w = $this->workspace;
        $app = new App($w->path('tool'), $this->stdout, $this->stderr);
        $code = $app->run(['extract', 'mini', '--ac=' . $w->path('ac'), '--dbc=' . $w->path('nowhere'), '--out=' . $w->path('out')]);

        self::assertSame(0, $code);
        self::assertStringContainsString('no Spell.dbc', $this->read($this->stderr));
        self::assertFileExists($w->path('out/data/ac/mini/festergut.json'));
    }
}
