<?php

declare(strict_types=1);

namespace MarkupCarve\Tempest\Internal;

use MarkupCarve\Carve\Diagnostics\Diagnostic;

/**
 * The lines and columns of the diagnostics of one run, each source indexed once.
 */
final class DiagnosticPositions
{
    private readonly SourcePositions $document;

    /**
     * @var array<string, \MarkupCarve\Tempest\Internal\SourcePositions>
     */
    private array $files = [];

    /**
     * @param string $source
     * @param array<string, string> $sources Included sources by file id.
     */
    public function __construct(string $source, private readonly array $sources = [])
    {
        $this->document = new SourcePositions($source);
    }

    /**
     * @return array{int, int}
     */
    public function of(Diagnostic $diagnostic): array
    {
        if ($diagnostic->range === null) {
            return [1, 1];
        }
        $positions = $this->document;
        if ($diagnostic->file !== null && isset($this->sources[$diagnostic->file])) {
            $positions = $this->files[$diagnostic->file] ??= new SourcePositions($this->sources[$diagnostic->file]);
        }

        return $positions->at($diagnostic->range->startOffset);
    }
}
