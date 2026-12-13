<?php

declare(strict_types=1);

namespace AcExtract\Data;

/**
 * Spell facts needed by the extractor: does the 3.3.5a client know the id,
 * its name, cast time, duration, cooldown, triggered spells and the
 * 10N/25N/10H/25H variants.
 *
 * Client data comes from the stock DBC files. AzerothCore adds server-side
 * spells (spell_dbc) and difficulty rows (spelldifficulty_dbc) on top; spells
 * that exist only there cannot be shown by the client.
 */
final class SpellDb
{
    // Spell.dbc field indices for build 12340, verified against known spells.
    private const F_CAST_TIME_INDEX = 28;
    private const F_RECOVERY = 29;
    private const F_CATEGORY_RECOVERY = 30;
    private const F_DURATION_INDEX = 40;
    private const F_EFFECT = 71;
    private const F_AURA = 95;
    private const F_AMPLITUDE = 98;
    private const F_TRIGGER = 116;
    private const F_NAME = 136;

    /** @var array<int,array{0:int,1:int,2:int,3:int}> difficulty row id => spell ids (10N, 25N, 10H, 25H) */
    private array $difficultyRows = [];

    /** @var array<int,int> spell id => difficulty row id */
    private array $difficultyOf = [];

    /** @var array<int,string> server-side spells: id => name */
    private array $serverSpells = [];

    private function __construct(
        private readonly ?Dbc $spell,
        private readonly ?Dbc $castTimes,
        private readonly ?Dbc $durations,
    ) {
    }

    public static function load(string $dbcDir, ?string $acDir = null): self
    {
        $open = static fn (string $name): ?Dbc => is_file("$dbcDir/$name") ? Dbc::open("$dbcDir/$name") : null;
        $db = new self($open('Spell.dbc'), $open('SpellCastTimes.dbc'), $open('SpellDuration.dbc'));

        $difficulty = $open('SpellDifficulty.dbc');
        if ($difficulty !== null) {
            foreach ($difficulty->ids() as $id) {
                $row = $difficulty->row($id);
                if ($row !== null) {
                    $db->difficultyRows[$id] = [$row[1], $row[2], $row[3], $row[4]];
                }
            }
        }
        if ($acDir !== null) {
            $base = "$acDir/data/sql/base/db_world";
            if (is_file("$base/spelldifficulty_dbc.sql")) {
                foreach (SqlDump::rows((string) file_get_contents("$base/spelldifficulty_dbc.sql"), 'spelldifficulty_dbc') as $row) {
                    $row = array_values($row);
                    $db->difficultyRows[(int) $row[0]] = [(int) $row[1], (int) $row[2], (int) $row[3], (int) $row[4]];
                }
            }
            if (is_file("$base/spell_dbc.sql")) {
                $sql = (string) file_get_contents("$base/spell_dbc.sql");
                $columns = SqlDump::columns($sql, 'spell_dbc');
                foreach (SqlDump::rows($sql, 'spell_dbc', $columns) as $row) {
                    $db->serverSpells[(int) ($row['ID'] ?? 0)] = (string) ($row['Name_Lang_enUS'] ?? '');
                }
            }
        }
        // The server maps every spell of a row to that row (DBCStores: SetSpellDifficultyId).
        foreach ($db->difficultyRows as $id => $spells) {
            foreach ($spells as $spellId) {
                if ($spellId > 0) {
                    $db->difficultyOf[$spellId] = $id;
                }
            }
        }

        return $db;
    }

    public function hasClientData(): bool
    {
        return $this->spell !== null;
    }

    /** True if the stock client knows this spell (GetSpellInfo returns a name). */
    public function existsInClient(int $id): bool
    {
        return $this->spell !== null && $this->spell->has($id);
    }

    public function isServerOnly(int $id): bool
    {
        return !$this->existsInClient($id) && isset($this->serverSpells[$id]);
    }

    public function name(int $id): ?string
    {
        if ($this->existsInClient($id)) {
            return $this->spell?->string($id, self::F_NAME);
        }

        return $this->serverSpells[$id] ?? null;
    }

    /** Base cast time in milliseconds (0 = instant), null if unknown. */
    public function castTime(int $id): ?int
    {
        $index = $this->spell?->field($id, self::F_CAST_TIME_INDEX);
        if ($index === null || $this->castTimes === null) {
            return null;
        }
        $ms = $this->castTimes->field($index, 1);

        return $ms === null ? null : self::signed($ms);
    }

    /** Base duration in milliseconds, -1 for "until cancelled", null if the spell has none. */
    public function duration(int $id): ?int
    {
        $index = $this->spell?->field($id, self::F_DURATION_INDEX);
        if ($index === null || $index === 0 || $this->durations === null) {
            return null;
        }
        $ms = $this->durations->field($index, 1);

        return $ms === null ? null : self::signed($ms);
    }

    /** Larger of the spell's own and its category cooldown, in milliseconds. */
    public function cooldown(int $id): ?int
    {
        if (!$this->existsInClient($id)) {
            return null;
        }

        return max((int) $this->spell?->field($id, self::F_RECOVERY), (int) $this->spell?->field($id, self::F_CATEGORY_RECOVERY));
    }

    /** @return list<int> spells triggered by the three effects */
    public function triggers(int $id): array
    {
        if (!$this->existsInClient($id)) {
            return [];
        }
        $out = [];
        for ($i = 0; $i < 3; $i++) {
            $t = (int) $this->spell?->field($id, self::F_TRIGGER + $i);
            if ($t > 0) {
                $out[] = $t;
            }
        }

        return $out;
    }

    /**
     * The spell actually cast in each difficulty, following the server's
     * fallback (heroic falls back to the normal id of the same raid size, then
     * to the id itself).
     *
     * @return array{10N:int,25N:int,10H:int,25H:int}
     */
    public function variants(int $id): array
    {
        $row = $this->difficultyRows[$this->difficultyOf[$id] ?? -1] ?? null;
        $out = [];
        foreach (['10N', '25N', '10H', '25H'] as $mode => $key) {
            $spellId = $id;
            if ($row !== null) {
                $m = $mode;
                if ($row[$m] <= 0 && $m > 1) {
                    $m -= 2;
                }
                if ($row[$m] > 0) {
                    $spellId = $row[$m];
                }
            }
            $out[$key] = $spellId;
        }

        return $out;
    }

    public function hasDifficultyRow(int $id): bool
    {
        return isset($this->difficultyOf[$id]);
    }

    /** @return list<int> the id plus all its difficulty variants, without duplicates */
    public function family(int $id): array
    {
        return array_values(array_unique([$id, ...array_values($this->variants($id))]));
    }

    /**
     * @return array<string,mixed> summary used in the JSON extract
     */
    public function describe(int $id): array
    {
        $client = $this->existsInClient($id);
        $info = [
            'id' => $id,
            'name' => $this->name($id),
            'client' => $client,
        ];
        if (!$client) {
            $info['serverOnly'] = $this->isServerOnly($id);

            return $info;
        }
        $info['castTime'] = $this->castTime($id);
        $info['duration'] = $this->duration($id);
        $info['cooldown'] = $this->cooldown($id);
        if ($triggers = $this->triggers($id)) {
            $info['triggers'] = $triggers;
        }
        if ($this->hasDifficultyRow($id)) {
            $info['variants'] = $this->variants($id);
        }

        return $info;
    }

    private static function signed(int $v): int
    {
        return $v >= 0x80000000 ? $v - 0x100000000 : $v;
    }
}
