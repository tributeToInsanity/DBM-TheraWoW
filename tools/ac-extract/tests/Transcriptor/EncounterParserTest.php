<?php

declare(strict_types=1);

namespace AcExtract\Tests\Transcriptor;

use AcExtract\Tests\Support\TranscriptorLog as T;
use AcExtract\Transcriptor\EncounterParser;
use PHPUnit\Framework\TestCase;

final class EncounterParserTest extends TestCase
{
    public function testCutsALogIntoPulls(): void
    {
        $log = T::name('2026-12-13', '20:00:00', '10 Heroic');
        $parser = new EncounterParser();
        foreach ([
            T::cast(5, 'SPELL_CAST_START', 1, 'Trash Bolt'), // before the pull
            T::line(10.5, 'DBM_Pull', 'Festergut#0.5#false#100'),
            T::cast(22, 'SPELL_CAST_START', 69195, 'Pungent Blight'),
            T::cast(25, 'SPELL_CAST_SUCCESS', 69195, 'Pungent Blight'),
            T::cast(26, 'SPELL_AURA_APPLIED', 69279, 'Gas Spore'),
            T::cast(27, 'SPELL_DAMAGE', 69195, 'Pungent Blight'), // not a cast
            T::cast(28, 'SPELL_CAST_SUCCESS', 48463, 'Moonfire', T::PLAYER, 'Secretname'), // player
            T::cast(29, 'SPELL_CAST_SUCCESS', 3606, 'Attack', '0xF14000ABCD000002', 'Cat'), // player pet
            T::line(30, 'CLEU', 'SPELL_SUMMON#2632#0xF150008F12000001#Festergut#0xF130009999000003#Spore#70000#Summon#nil#nil'), // with flags
            T::line(40, 'DBM_SetStage', 'Festergut#2#2'),
            T::line(41, 'DBM_SetStage', 'Other#3#3'),
            T::line(50, 'DBM_Wipe', 'Other'), // another mod
            T::line(60, 'DBM_Wipe', 'Festergut'),
            T::cast(70, 'SPELL_CAST_START', 69195, 'Pungent Blight'), // between pulls
            T::line(100, 'DBM_Pull', 'Festergut#0#false#100'),
            T::cast(112.25, 'SPELL_CAST_START', 69195, 'Pungent Blight'),
            T::line(200, 'DBM_Kill', 'Festergut'),
            T::line(300, 'DBM_Pull', 'Rotface#0#false#100'),
            T::line(310, 'PLAYER_REGEN_DISABLED', '+Entering combat!'),
            'garbage',
        ] as $line) {
            $parser->line($log, $line);
        }
        // a new log closes what the old one left open
        $parser->line(T::name('2026-12-14', '19:00:00', '25 Normal'), T::line(1, 'DBM_Pull', 'Sindragosa#0#false#100'));

        $pulls = $parser->encounters();
        self::assertSame(['Festergut', 'Festergut', 'Rotface', 'Sindragosa'], array_column($pulls, 'mod'));
        self::assertSame(['wipe', 'kill', 'open', 'open'], array_column($pulls, 'result'));
        self::assertSame(['10H', '10H', '10H', '25N'], array_column($pulls, 'difficulty'));
        self::assertSame(['2026-12-13', '2026-12-13', '2026-12-13', '2026-12-14'], array_column($pulls, 'date'));
        self::assertSame('20:00:00', $pulls[0]['clock']);

        $first = $pulls[0];
        self::assertSame(10.0, $first['start'], 'the pull is DBM\'s delay before the line');
        self::assertSame(50.0, $first['duration']);
        self::assertSame([['stage' => '2', 'time' => 30.0]], $first['stages']);
        self::assertSame([69195, 69279, 70000], array_keys($first['spells']));
        self::assertSame([
            'SPELL_CAST_START' => [T::BOSS => [12.0]],
            'SPELL_CAST_SUCCESS' => [T::BOSS => [15.0]],
        ], $first['spells'][69195]['events']);
        self::assertSame('Pungent Blight', $first['spells'][69195]['name']);
        self::assertSame([0x8F12 => 'Festergut'], $first['spells'][69195]['npcs']);
        self::assertSame(['SPELL_SUMMON' => ['0xF150008F12000001' => [20.0]]], $first['spells'][70000]['events'], 'flags before the source are skipped');

        self::assertSame([12.25], $pulls[1]['spells'][69195]['events']['SPELL_CAST_START'][T::BOSS]);
        self::assertSame(100.0, $pulls[1]['duration']);
        self::assertSame([], $pulls[2]['spells']);

        foreach ($pulls as $pull) {
            self::assertStringNotContainsString('Secret', json_encode($pull, JSON_THROW_ON_ERROR), 'no character or realm name is passed on');
        }
    }

    public function testCombatLogJustBeforeThePullLineBelongsToThePull(): void
    {
        $log = T::name('2026-12-13', '20:00:00');
        $parser = new EncounterParser();
        foreach ([
            T::cast(9.0, 'SPELL_CAST_SUCCESS', 1, 'Trash Bolt'), // a second before the pull: not part of it
            T::cast(9.6, 'SPELL_AURA_APPLIED', 70842, 'Mana Barrier'), // put up on engage
            T::cast(10.2, 'SPELL_CAST_START', 69195, 'Pungent Blight'), // after the pull, before DBM noticed it
            T::line(10.5, 'DBM_Pull', 'Festergut#0.5#false#100'),
            T::cast(12, 'SPELL_CAST_START', 69195, 'Pungent Blight'),
            T::line(60, 'DBM_Kill', 'Festergut'),
            T::cast(99.8, 'SPELL_AURA_APPLIED', 70842, 'Mana Barrier'),
            T::line(100, 'DBM_Pull', 'Festergut#0#false#100'),
        ] as $line) {
            $parser->line($log, $line);
        }
        [$first, $second] = $parser->encounters();

        self::assertSame([70842, 69195], array_keys($first['spells']));
        self::assertSame([T::BOSS => [0.0]], $first['spells'][70842]['events']['SPELL_AURA_APPLIED'], 'never before the pull');
        self::assertSame([T::BOSS => [0.2, 2.0]], $first['spells'][69195]['events']['SPELL_CAST_START']);
        self::assertSame([70842], array_keys($second['spells']), 'lines of the first pull are not replayed');
    }

    public function testDescribeLog(): void
    {
        self::assertSame(
            ['date' => '2026-12-13', 'clock' => '20:11:12', 'difficulty' => '25H'],
            EncounterParser::describeLog(T::name('2026-12-13', '20:11:12', '25 Heroic'))
        );
        self::assertSame(['date' => '?', 'clock' => '?', 'difficulty' => '?'], EncounterParser::describeLog('something else'));
    }
}
