<?php

declare(strict_types=1);

namespace AcExtract\Data;

/**
 * Reader for client DBC files (WDBC format, 3.3.5a). Every field is exposed
 * as an unsigned 32-bit integer; string fields hold offsets into the string block.
 */
final class Dbc
{
    public readonly int $records;
    public readonly int $fields;
    public readonly int $recordSize;

    private string $data;
    private int $stringStart;

    /** @var array<int,int>|null id => record number */
    private ?array $index = null;

    public function __construct(string $data, public readonly string $path = '')
    {
        if (strlen($data) < 20 || substr($data, 0, 4) !== 'WDBC') {
            throw new \RuntimeException("Not a WDBC file: $path");
        }
        /** @var array{1:int,2:int,3:int,4:int} $h */
        $h = unpack('V4', $data, 4);
        [$this->records, $this->fields, $this->recordSize] = [$h[1], $h[2], $h[3]];
        $this->stringStart = 20 + $this->records * $this->recordSize;
        if (strlen($data) < $this->stringStart + $h[4]) {
            throw new \RuntimeException("Truncated DBC file: $path");
        }
        $this->data = $data;
    }

    public static function open(string $path): self
    {
        $data = @file_get_contents($path);
        if ($data === false) {
            throw new \RuntimeException("Cannot read $path");
        }

        return new self($data, $path);
    }

    public function has(int $id): bool
    {
        return isset($this->index()[$id]);
    }

    /** @return list<int> */
    public function ids(): array
    {
        return array_keys($this->index());
    }

    /** One field of the record with the given id (first column), or null if there is no such record. */
    public function field(int $id, int $field): ?int
    {
        $n = $this->index()[$id] ?? null;
        if ($n === null) {
            return null;
        }
        /** @var array{1:int} $v */
        $v = unpack('V', $this->data, 20 + $n * $this->recordSize + $field * 4);

        return $v[1];
    }

    /** @return list<int>|null all fields of a record */
    public function row(int $id): ?array
    {
        $n = $this->index()[$id] ?? null;
        if ($n === null) {
            return null;
        }
        /** @var array<int,int> $v */
        $v = unpack('V' . intdiv($this->recordSize, 4), $this->data, 20 + $n * $this->recordSize);

        return array_values($v);
    }

    public function string(int $id, int $field): ?string
    {
        $offset = $this->field($id, $field);
        if ($offset === null) {
            return null;
        }
        $start = $this->stringStart + $offset;
        $end = strpos($this->data, "\0", $start);

        return substr($this->data, $start, ($end === false ? strlen($this->data) : $end) - $start);
    }

    /** @return array<int,int> */
    private function index(): array
    {
        if ($this->index === null) {
            $this->index = [];
            for ($i = 0; $i < $this->records; $i++) {
                /** @var array{1:int} $v */
                $v = unpack('V', $this->data, 20 + $i * $this->recordSize);
                $this->index[$v[1]] = $i;
            }
        }

        return $this->index;
    }
}
