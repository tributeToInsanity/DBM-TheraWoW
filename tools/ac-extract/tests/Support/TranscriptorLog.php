<?php

declare(strict_types=1);

namespace AcExtract\Tests\Support;

/** Writes a Transcriptor SavedVariables file the way the 3.3.5a client does. */
final class TranscriptorLog
{
    public const BOSS = '0xF130008F12000001';
    public const PLAYER = '0x0000000000000A01';

    /** Name of a log as Transcriptor builds it; the tail names the character and realm. */
    public static function name(string $date, string $clock, string $difficulty = '25 Normal'): string
    {
        return "[$date]@[$clock] - Zone:605 = Icecrown Citadel/The Plagueworks, Difficulty:2 ($difficulty), Type:raid, "
            . 'Transcriptor: v1.0, DBM: 10.1.13, Version: 3.3.5 - Player: Secretname (Druid) | Server: Secretrealm';
    }

    /** "<12.50 20:00:12> [CLEU] SPELL_CAST_START#<source>#<name>#<dest>#<name>#<spell>#<spell name>#nil#nil" */
    public static function cast(float $time, string $event, int $spellId, string $spellName, string $source = self::BOSS, string $sourceName = 'Festergut'): string
    {
        return self::line($time, 'CLEU', "$event#$source#$sourceName#" . self::PLAYER . "#Secretname#$spellId#$spellName#nil#nil");
    }

    public static function line(float $time, string $type, string $text): string
    {
        return sprintf('<%.2f %s> [%s] %s', $time, gmdate('H:i:s', 72000 + (int) $time), $type, $text);
    }

    /** @param array<string,list<string>> $logs log name => lines of its "total" table */
    public static function render(array $logs): string
    {
        $out = "\nTranscriptDB = {\n";
        foreach ($logs as $name => $lines) {
            $out .= "\t[" . self::quote($name) . "] = {\n";
            foreach (['COMBAT' => array_slice($lines, 0, 1), 'total' => $lines, 'TIMERS' => ['SPELL_CAST_START = {']] as $table => $rows) {
                $out .= "\t\t[\"$table\"] = {\n";
                foreach (array_values($rows) as $i => $row) {
                    $out .= "\t\t\t" . self::quote($row) . ', -- [' . ($i + 1) . "]\n";
                }
                $out .= "\t\t},\n";
            }
            $out .= "\t},\n";
        }
        $out .= "}\nTranscriptIgnore = {\n\t[\"PLAYER_TARGET_CHANGED\"] = true,\n}\nTranscriptOptions = {\n\t[\"logFlags\"] = false,\n}\n";

        return $out;
    }

    private static function quote(string $text): string
    {
        return '"' . strtr($text, ['\\' => '\\\\', '"' => '\\"', "\n" => '\\n']) . '"';
    }
}
