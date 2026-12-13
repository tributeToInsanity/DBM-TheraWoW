<?php

declare(strict_types=1);

namespace AcExtract\Tests\Report;

use AcExtract\Report\ModuleChanges;
use PHPUnit\Framework\TestCase;

final class ModuleChangesTest extends TestCase
{
    private const OLD = <<<'LUA'
        local mod = DBM:NewMod("Boss", "DBM-Raid")

        local timerBreath = mod:NewCDTimer(21.2, 100, nil, "Tank|Healer") -- measured
        local timerAdds = mod:NewNextTimer(60, 200)
        local berserkTimer = mod:NewBerserkTimer(600)

        function mod:OnCombatStart(delay)
        	berserkTimer:Start(-delay)
        	timerBreath:Start(10-delay)
        	timerAdds:Start(17)
        end

        function mod:SPELL_CAST_START(args)
        	if args.spellId == 100 then
        		timerBreath:Start()
        	elseif args.spellId == 200 then
        		timerAdds:Start()
        	end
        end
        LUA;

    private const NEW = <<<'LUA'
        local mod = DBM:NewMod("Boss", "DBM-Raid")

        local timerBreath = mod:NewCDTimer(22.5, 100, nil, "Tank|Healer") -- AC: boss.cpp:10 (fixed). Was 21.2. Upstream note: measured
        local timerAdds = mod:NewNextTimer(60, 200)
        local timerBomb = mod:NewVarTimer("v20-25", 300) -- AC: boss.cpp:30
        local berserkTimer = mod:NewBerserkTimer(600)

        local function adds(self)
        	timerAdds:Start()
        end

        function mod:OnCombatStart(delay)
        	berserkTimer:Start(-delay)
        	timerBreath:Start(("v%s-%s"):format(8-delay, 12-delay)) -- AC: boss.cpp:5
        	-- AC: boss.cpp:20. Adds come later here
        	-- than upstream assumed.
        	timerAdds:Start(20)
        	timerBomb:Start(15-delay)
        end

        function mod:SPELL_CAST_START(args)
        	if args.spellId == 100 then
        		timerBreath:Start()
        	elseif args.spellId == 200 then
        		adds(self)
        	elseif args.spellId == 300 then
        		timerBomb:Start()
        	end
        end
        LUA;

    /** @return array<string,array<string,mixed>> rows keyed by "timer@where" */
    private function rows(): array
    {
        $rows = [];
        foreach (ModuleChanges::changes(self::OLD, self::NEW) as $row) {
            $rows[$row['timer'] . '@' . $row['where']] = $row;
        }

        return $rows;
    }

    public function testChangedDefinitionKeepsOldValueAndSource(): void
    {
        $row = $this->rows()['timerBreath@definition (NewCDTimer)'];
        self::assertSame('21.2', $row['old']);
        self::assertSame('22.5', $row['new']);
        self::assertSame('boss.cpp:10 (fixed)', $row['source'], 'note is cut before "Was" and "Upstream note"');
        self::assertSame(3, $row['line']);
    }

    public function testChangedCallIsPairedByTimerInsideTheBlock(): void
    {
        $rows = $this->rows();
        $breath = $rows['timerBreath@`OnCombatStart`'];
        self::assertSame('10-delay', $breath['old']);
        self::assertSame('("v%s-%s"):format(8-delay, 12-delay)', $breath['new']);
        self::assertSame('boss.cpp:5', $breath['source']);

        $adds = $rows['timerAdds@`OnCombatStart`'];
        self::assertSame('17', $adds['old']);
        self::assertSame('20', $adds['new']);
        self::assertSame('boss.cpp:20. Adds come later here than upstream assumed', $adds['source'], 'note above the line, continued on the next comment line');
    }

    public function testNewTimerRowsFallBackToTheDefinitionNote(): void
    {
        $rows = $this->rows();
        self::assertNull($rows['timerBomb@definition (NewVarTimer)']['old']);
        self::assertSame('"v20-25"', $rows['timerBomb@definition (NewVarTimer)']['new']);
        self::assertSame('15-delay', $rows['timerBomb@`OnCombatStart`']['new']);
        $repeat = $rows['timerBomb@`SPELL_CAST_START`'];
        self::assertSame('default', $repeat['new']);
        self::assertSame('boss.cpp:30', $repeat['source']);
    }

    public function testUnchangedAndMovedCallsAreNotListed(): void
    {
        $rows = $this->rows();
        self::assertArrayNotHasKey('berserkTimer@`OnCombatStart`', $rows);
        self::assertArrayNotHasKey('timerAdds@`adds`', $rows, 'the call moved into a helper with the same value');
        self::assertArrayNotHasKey('timerAdds@`SPELL_CAST_START`', $rows);
        self::assertCount(6, $rows);
    }

    public function testRemovedCall(): void
    {
        $new = str_replace("\ttimerBreath:Start(10-delay)\n", '', self::OLD);
        $rows = ModuleChanges::changes(self::OLD, $new);
        self::assertCount(1, $rows);
        self::assertSame(['timerBreath', '`OnCombatStart`', '10-delay', null], [$rows[0]['timer'], $rows[0]['where'], $rows[0]['old'], $rows[0]['new']]);
    }

    public function testIdenticalAndNewFiles(): void
    {
        self::assertSame([], ModuleChanges::changes(self::OLD, self::OLD));
        self::assertCount(8, ModuleChanges::changes('', self::OLD), 'a new file lists all its timer definitions and calls');
    }

    public function testRender(): void
    {
        $out = ModuleChanges::render(
            [
                ['label' => 'Boss', 'file' => 'DBM-Raid/Boss.lua', 'changes' => ModuleChanges::changes(self::OLD, self::NEW)],
                ['label' => 'Other', 'file' => 'DBM-Raid/Other.lua', 'changes' => []],
            ],
            '`upstream/main` at commit `abc`'
        );
        self::assertStringContainsString("## Changes against upstream\n", $out);
        self::assertStringContainsString('### Boss (`DBM-Raid/Boss.lua`)', $out);
        self::assertStringContainsString('| `timerBreath` | definition (NewCDTimer) | `21.2` | `22.5` | boss.cpp:10 (fixed) | L3 |', $out);
        self::assertStringContainsString('| `timerBomb` | definition (NewVarTimer) | new | `"v20-25"` | boss.cpp:30 | L5 |', $out);
        self::assertStringNotContainsString('Other', $out);
        self::assertStringContainsString('No timer value differs', ModuleChanges::render([], 'x'));
    }
}
