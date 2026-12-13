<?php

declare(strict_types=1);

namespace AcExtract\Data;

/**
 * creature_template (script name -> entry) and creature_text (what Talk() says)
 * from the AzerothCore world database dumps.
 */
final class CreatureDb
{
    public const TEXT_TYPES = [12 => 'say', 14 => 'yell', 16 => 'emote', 41 => 'boss_emote', 15 => 'whisper', 42 => 'boss_whisper'];

    /** @var array<string,list<int>> */
    private array $entriesByScript = [];

    /** @var array<int,string> */
    private array $names = [];

    /** @var array<int,array<int,array<int,array<string,mixed>>>> creature => group => id => row */
    private array $texts = [];

    /** @var list<string> */
    public array $sources = [];

    /**
     * @param string $acDir root of an AzerothCore checkout
     */
    public static function load(string $acDir): self
    {
        $db = new self();
        $base = $acDir . '/data/sql/base/db_world';
        if (is_file("$base/creature_template.sql")) {
            $sql = (string) file_get_contents("$base/creature_template.sql");
            $db->addTemplates($sql, SqlDump::columns($sql, 'creature_template'));
            $db->sources[] = 'data/sql/base/db_world/creature_template.sql';
        }
        if (is_file("$base/creature_text.sql")) {
            $sql = (string) file_get_contents("$base/creature_text.sql");
            $db->addTexts($sql, SqlDump::columns($sql, 'creature_text'));
            $db->sources[] = 'data/sql/base/db_world/creature_text.sql';
        }
        // Updates are applied in file name order (they are named by date).
        $columns = ['CreatureID', 'GroupID', 'ID', 'Text', 'Type', 'Language', 'Probability', 'Emote', 'Duration', 'Sound', 'BroadcastTextId', 'TextRange', 'comment'];
        foreach (['data/sql/updates/db_world', 'data/sql/updates/pending_db_world'] as $dir) {
            $files = glob("$acDir/$dir/*.sql") ?: [];
            sort($files);
            $used = 0;
            foreach ($files as $file) {
                $sql = (string) file_get_contents($file);
                if (stripos($sql, 'creature_text') === false) {
                    continue;
                }
                $used += $db->addTexts($sql, $columns) > 0 ? 1 : 0;
            }
            if ($used > 0) {
                $db->sources[] = "$dir/*.sql ($used files with creature_text inserts)";
            }
        }

        return $db;
    }

    /** @param list<string> $columns */
    public function addTemplates(string $sql, array $columns): void
    {
        foreach (SqlDump::rows($sql, 'creature_template', $columns) as $row) {
            $entry = (int) ($row['entry'] ?? 0);
            $script = (string) ($row['ScriptName'] ?? '');
            $this->names[$entry] = (string) ($row['name'] ?? '');
            if ($script !== '') {
                $this->entriesByScript[$script][] = $entry;
            }
        }
    }

    /**
     * Inserted rows replace existing ones with the same key.
     *
     * @param list<string> $columns
     */
    public function addTexts(string $sql, array $columns): int
    {
        $count = 0;
        foreach (SqlDump::rows($sql, 'creature_text', $columns) as $row) {
            if (!isset($row['CreatureID'], $row['GroupID'])) {
                continue;
            }
            $creature = (int) $row['CreatureID'];
            $group = (int) $row['GroupID'];
            $id = (int) ($row['ID'] ?? 0);
            $type = (int) ($row['Type'] ?? 0);
            $this->texts[$creature][$group][$id] = [
                'npcId' => $creature,
                'group' => $group,
                'id' => $id,
                'text' => (string) ($row['Text'] ?? ''),
                'type' => self::TEXT_TYPES[$type] ?? (string) $type,
                'sound' => (int) ($row['Sound'] ?? 0),
                'comment' => (string) ($row['comment'] ?? ''),
            ];
            $count++;
        }

        return $count;
    }

    /** @return list<int> */
    public function entriesForScript(string $scriptName): array
    {
        return $this->entriesByScript[$scriptName] ?? [];
    }

    public function name(int $entry): ?string
    {
        return $this->names[$entry] ?? null;
    }

    /** @return list<array<string,mixed>> */
    public function texts(int $creature, int $group): array
    {
        return array_values($this->texts[$creature][$group] ?? []);
    }

    /** @return array<int,array<int,array<string,mixed>>> group => id => row */
    public function textsOf(int $creature): array
    {
        return $this->texts[$creature] ?? [];
    }
}
