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
     * @var non-empty-list<int>|null The byte offset at which each line starts, built at the first lookup.
     */
    private ?array $lines = null;

    private int $offset = 0;

    private int $line = 1;

    private int $column = 1;

    public function __construct(private readonly string $source)
    {
    }

    /**
     * @return array{int, int}
     */
    public function at(int $offset): array
    {
        $lines = $this->lines ??= $this->index();
        $offset = max($lines[0], min($offset, strlen($this->source)));
        $line = $this->lineAt($lines, $offset);
        // Counting on from the last position keeps many offsets on one long line linear.
        if ($line !== $this->line || $offset < $this->offset || $this->offset < $lines[0]) {
            $this->line = $line;
            $this->offset = $lines[$line - 1];
            $this->column = 1;
        }
        $this->column += self::codePoints(substr($this->source, $this->offset, $offset - $this->offset));
        $this->offset = $offset;

        return [$line, $this->column];
    }

    /**
     * @return non-empty-list<int>
     */
    private function index(): array
    {
        $lines = [str_starts_with($this->source, self::BOM) ? strlen(self::BOM) : 0];
        for ($at = strpos($this->source, "\n"); $at !== false; $at = strpos($this->source, "\n", $at + 1)) {
            $lines[] = $at + 1;
        }

        return $lines;
    }

    private static function codePoints(string $text): int
    {
        if (mb_check_encoding($text, 'UTF-8')) {
            return mb_strlen($text, 'UTF-8');
        }
        // The application's substitute may be none, which would drop malformed bytes from the count.
        $substitute = mb_substitute_character();
        mb_substitute_character(0xFFFD);
        try {
            return mb_strlen(mb_scrub($text, 'UTF-8'), 'UTF-8');
        } finally {
            mb_substitute_character($substitute);
        }
    }

    /**
     * @param non-empty-list<int> $lines
     * @param int $offset
     */
    private function lineAt(array $lines, int $offset): int
    {
        $low = 0;
        $high = count($lines) - 1;
        while ($low < $high) {
            $middle = intdiv($low + $high + 1, 2);
            if ($lines[$middle] <= $offset) {
                $low = $middle;
            } else {
                $high = $middle - 1;
            }
        }

        return $low + 1;
    }
}
