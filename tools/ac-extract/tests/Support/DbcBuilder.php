<?php

declare(strict_types=1);

namespace AcExtract\Tests\Support;

/** Builds small WDBC files so tests do not depend on client data. */
final class DbcBuilder
{
    /** @var list<array<int,int>> */
    private array $rows = [];

    private string $strings = "\0";

    public function __construct(private readonly int $fields)
    {
    }

    /**
     * @param array<int,int|string> $values field index => value; strings go to the string block
     */
    public function row(array $values): self
    {
        $row = array_fill(0, $this->fields, 0);
        foreach ($values as $index => $value) {
            if (is_string($value)) {
                $row[$index] = strlen($this->strings);
                $this->strings .= $value . "\0";
            } else {
                $row[$index] = $value;
            }
        }
        $this->rows[] = $row;

        return $this;
    }

    public function build(): string
    {
        $data = 'WDBC' . pack('V4', count($this->rows), $this->fields, $this->fields * 4, strlen($this->strings));
        foreach ($this->rows as $row) {
            $data .= pack('V*', ...$row);
        }

        return $data . $this->strings;
    }

    /**
     * A DBC directory with the spells of the test fixtures.
     * Field indices are those of the 3.3.5a Spell.dbc (see SpellDb).
     */
    public static function writeSpellFixtures(string $dir): void
    {
        $spell = new self(234);
        // id, cast time index, duration index, trigger, name
        $spell->row([0 => 69057, 28 => 16, 40 => 0, 136 => 'Bone Spike Graveyard']);
        $spell->row([0 => 70826, 28 => 16, 136 => 'Bone Spike Graveyard']);
        $spell->row([0 => 72088, 28 => 16, 136 => 'Bone Spike Graveyard']);
        $spell->row([0 => 72089, 28 => 16, 136 => 'Bone Spike Graveyard']);
        $spell->row([0 => 69076, 28 => 16, 40 => 3, 116 => 69075, 136 => 'Bone Storm']);
        $spell->row([0 => 69075, 28 => 1, 136 => 'Bone Storm']);
        $spell->row([0 => 69140, 28 => 1, 136 => 'Coldflame']);
        $spell->row([0 => 26662, 28 => 1, 40 => 4, 136 => 'Berserk']);
        $spell->row([0 => 47008, 28 => 1, 40 => 4, 136 => 'Berserk']);
        $spell->row([0 => 69165, 28 => 17, 29 => 0, 30 => 30000, 117 => 69166, 136 => 'Inhale Blight']);
        $spell->row([0 => 69166, 28 => 1, 136 => 'Inhaled Blight']);
        $spell->row([0 => 69195, 28 => 16, 136 => 'Pungent Blight']);
        $spell->row([0 => 69278, 28 => 1, 136 => 'Gas Spore']);
        $spell->row([0 => 69279, 28 => 1, 136 => 'Gas Spore']);
        $spell->row([0 => 69240, 28 => 1, 40 => 5, 136 => 'Vile Gas']);
        $spell->row([0 => 72219, 28 => 1, 136 => 'Gastric Bloat']);
        $spell->row([0 => 72296, 28 => 1, 136 => 'Malleable Goo']);
        file_put_contents("$dir/Spell.dbc", $spell->build());

        $cast = (new self(4))->row([0 => 1, 1 => 0])->row([0 => 16, 1 => 3000])->row([0 => 17, 1 => 3500]);
        file_put_contents("$dir/SpellCastTimes.dbc", $cast->build());

        $duration = (new self(4))->row([0 => 3, 1 => 60000])->row([0 => 4, 1 => 300000])->row([0 => 5, 1 => 6000]);
        file_put_contents("$dir/SpellDuration.dbc", $duration->build());

        $difficulty = (new self(5))->row([0 => 1822, 1 => 69057, 2 => 70826, 3 => 72088, 4 => 72089]);
        file_put_contents("$dir/SpellDifficulty.dbc", $difficulty->build());
    }
}
