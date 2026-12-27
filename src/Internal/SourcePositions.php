<?php

declare(strict_types=1);

namespace MarkupCarve\Tempest\Internal;

/**
 * The positions of `Carve::positionOf()` for many offsets of one source: columns count code points, without the BOM.
 */
final class SourcePositions
{
    /**
     * @var string
     */
    private const BOM = "\xEF\xBB\xBF";

    /**
     * @var list<int> The byte offset at which each line starts.
     */
    private array $lines;

    private int $offset;

    private int $line = 1;

    private int $column = 1;

    public function __construct(private readonly string $source)
    {
        $this->lines = [str_starts_with($source, self::BOM) ? strlen(self::BOM) : 0];
        for ($at = strpos($source, "\n"); $at !== false; $at = strpos($source, "\n", $at + 1)) {
            $this->lines[] = $at + 1;
        }
        $this->offset = $this->lines[0];
    }

    /**
     * @return array{int, int}
     */
    public function at(int $offset): array
    {
        $offset = max($this->lines[0], min($offset, strlen($this->source)));
        $line = $this->lineAt($offset);
        // Counting on from the last position keeps many offsets on one long line linear.
        if ($line !== $this->line || $offset < $this->offset) {
            $this->line = $line;
            $this->offset = $this->lines[$line - 1];
            $this->column = 1;
        }
        $this->column += mb_strlen(mb_scrub(substr($this->source, $this->offset, $offset - $this->offset), 'UTF-8'), 'UTF-8');
        $this->offset = $offset;

        return [$line, $this->column];
    }

    private function lineAt(int $offset): int
    {
        $low = 0;
        $high = count($this->lines) - 1;
        while ($low < $high) {
            $middle = intdiv($low + $high + 1, 2);
            if ($this->lines[$middle] <= $offset) {
                $low = $middle;
            } else {
                $high = $middle - 1;
            }
        }

        return $low + 1;
    }
}
