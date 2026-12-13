<?php

declare(strict_types=1);

namespace AcExtract\Tests\Dbm;

use AcExtract\Dbm\ModuleParser;
use PHPUnit\Framework\TestCase;

final class ModuleParserTest extends TestCase
{
    private ModuleParser $module;

    protected function setUp(): void
    {
        $this->module = ModuleParser::fromFile(__DIR__ . '/../fixtures/dbm/Festergut.lua', 'DBM-Icecrown/ThePlagueworks/Festergut.lua');
    }

    public function testHeader(): void
    {
        self::assertSame('Festergut', $this->module->modName);
        self::assertSame([36626], $this->module->creatureIds);
        self::assertSame(849, $this->module->encounterId);
        self::assertSame([69195, 71219, 73031, 73032], $this->module->events['SPELL_CAST_START']);
        self::assertSame([69166, 69240], $this->module->events['SPELL_AURA_APPLIED']);
    }

    public function testTimerDefinitions(): void
    {
        $timers = $this->module->timers;

        self::assertSame(['timerGasSporeCD', 'timerInhaledBlight', 'timerGastricBloatCD', 'timerVileGas', 'timerPungentCast', 'timerUnrelatedCD', 'berserkTimer'], array_keys($timers));
        self::assertSame('Var', $timers['timerGasSporeCD']['type']);
        self::assertTrue($timers['timerGasSporeCD']['interval']);
        self::assertSame([40.0, 45.0], [$timers['timerGasSporeCD']['time']['min'], $timers['timerGasSporeCD']['time']['max']]);
        self::assertSame(69279, $timers['timerGasSporeCD']['spellId']);
        self::assertSame(23, $timers['timerGasSporeCD']['line']);

        self::assertSame(20.0, $timers['timerGastricBloatCD']['time']['min']);
        self::assertSame('wrong on purpose', $timers['timerGastricBloatCD']['comment']);
        self::assertSame('"Tank|Healer"', $timers['timerGastricBloatCD']['optionDefault']);

        self::assertFalse($timers['timerVileGas']['interval']);
        self::assertSame('BuffFades', $timers['timerVileGas']['type']);
    }

    public function testCastTimerWithOnlyASpellId(): void
    {
        $timer = $this->module->timers['timerPungentCast'];

        self::assertSame(69195, $timer['spellId']);
        self::assertNull($timer['time']['min']);
    }

    public function testRealmDependentBerserkTakesTheDefaultBranch(): void
    {
        $timer = $this->module->timers['berserkTimer'];

        self::assertSame('Berserk', $timer['type']);
        self::assertSame(300.0, $timer['time']['min']);
        self::assertArrayHasKey('note', $timer['time']);
    }

    public function testStartSites(): void
    {
        $starts = $this->module->timers['timerGasSporeCD']['starts'];

        self::assertCount(2, $starts);
        self::assertTrue($starts[0]['pull']);
        self::assertSame('OnCombatStart', $starts[0]['event']);
        self::assertSame(20.0, $starts[0]['time']['min']);
        self::assertFalse($starts[1]['pull']);
        self::assertNull($starts[1]['time'], 'Start() without argument uses the timer default');
        self::assertSame('SPELL_CAST_SUCCESS', $starts[1]['event']);
        self::assertSame([69278, 71221], $starts[1]['spellIds']);

        $inhale = $this->module->timers['timerInhaledBlight']['starts'];
        self::assertSame([28.5, 33.5], [$inhale[0]['time']['min'], $inhale[0]['time']['max']]);
        self::assertSame([69166], $inhale[1]['spellIds']);

        $bloat = $this->module->timers['timerGastricBloatCD']['starts'];
        self::assertSame([72219], $bloat[1]['spellIds'], 'elseif branch with "spellId == N"');
    }

    public function testUnitSpellcastHandlerComparesSpellNames(): void
    {
        $module = new ModuleParser(<<<'LUA'
            local mod = DBM:NewMod("BPCouncil", "DBM-Icecrown", 3)
            local timerKineticBombCD = mod:NewCDCountTimer(20.5, 72053)

            function mod:UNIT_SPELLCAST_SUCCEEDED(_, spellName)
            	if spellName == GetSpellInfo(72080) then -- Kinetic Bomb
            		timerKineticBombCD:Start(self:IsDifficulty("normal25", "heroic25") and 20.5 or 30.5, 2)
            	end
            end
            LUA, 'BPCouncil.lua');

        $start = $module->timers['timerKineticBombCD']['starts'][0];

        self::assertSame('UNIT_SPELLCAST_SUCCEEDED', $start['event']);
        self::assertSame([72080], $start['spellIds']);
        self::assertCount(2, $start['time']['alternatives']);
    }

    public function testWarnings(): void
    {
        $warnings = $this->module->warnings;

        self::assertSame('announce', $warnings['warnVileGas']['kind']);
        self::assertSame(69240, $warnings['warnVileGas']['spellId']);
        self::assertSame('specwarn', $warnings['specWarnPungentBlight']['kind']);
        self::assertSame('SPELL_CAST_START', $warnings['specWarnPungentBlight']['uses'][0]['event']);
        self::assertSame([], $warnings['warnGasSpore']['uses']);
    }

    public function testTimeFormats(): void
    {
        self::assertSame([13.0, 16.0], array_slice(array_values(ModuleParser::parseTime('"v13-16"')), 0, 2));
        self::assertSame([7.0, 7.0], array_slice(array_values(ModuleParser::parseTime('"d7"')), 0, 2));
        self::assertNull(ModuleParser::parseTime('someVariable')['min']);

        self::assertNull(ModuleParser::parseStartTime(''));
        self::assertNull(ModuleParser::parseStartTime('-delay'));
        self::assertNull(ModuleParser::parseStartTime('args.destName'));
        self::assertSame(50.0, ModuleParser::parseStartTime('50-delay')['min']);
        self::assertSame([12.0, 17.0], array_slice(array_values(ModuleParser::parseStartTime('("v%s-%s"):format(12-timeOffset, 17-timeOffset)')), 0, 2));
        self::assertSame([20.5, 30.5], ModuleParser::parseStartTime('self:IsDifficulty("normal25", "heroic25") and 20.5 or 30.5')['alternatives']);
    }
}
