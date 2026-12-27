<?php

declare(strict_types=1);

namespace Tests;

use MarkupCarve\Carve\Carve;
use MarkupCarve\Carve\CarveOptionError;
use MarkupCarve\Tempest\CarveRenderer;
use MarkupCarve\Tempest\Internal\SourcePositions;
use MarkupCarve\Tempest\LintFinding;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Tests\Fixtures\DatabaseIncludeResolver;

final class SourcePositionsTest extends TestCase
{
    #[Test]
    #[TestWith([''])]
    #[TestWith(["é 😀 a\r\n\n日本 b\n"])]
    #[TestWith(["\xEF\xBB\xBFa é\n\xEF\xBB\xBFb"])]
    #[TestWith(["a \xE2\x82 \xFF\xC3 b\n\xF0\x9F\x98 c"])]
    public function testAgreesWithTheEngineInAnyOrder(string $source): void
    {
        $expected = [];
        foreach (range(0, strlen($source)) as $offset) {
            try {
                $position = Carve::positionOf($source, $offset);
            } catch (CarveOptionError) {
                // The engine refuses an offset inside a code point.
                continue;
            }
            $expected[$offset] = [$position->line, $position->column];
        }
        $positions = new SourcePositions($source);

        foreach ([$expected, array_reverse($expected, true)] as $order) {
            foreach ($order as $offset => $position) {
                self::assertSame($position, $positions->at($offset), 'offset ' . $offset);
            }
        }
    }

    #[Test]
    public function testCountsMalformedBytesWhateverTheSubstituteCharacter(): void
    {
        $substitute = mb_substitute_character();
        mb_substitute_character('none');
        try {
            self::assertSame([1, 3], (new SourcePositions("\xFF **bold**"))->at(2));
            self::assertSame('none', mb_substitute_character());
        } finally {
            mb_substitute_character($substitute);
        }
    }

    #[Test]
    public function testIndexesNoLinesWithoutALookup(): void
    {
        $source = str_repeat("\n", 100000);
        $before = memory_get_usage();
        $positions = new SourcePositions($source);

        self::assertLessThan(100000, memory_get_usage() - $before);
        self::assertSame([100001, 1], $positions->at(100000));
    }

    #[Test]
    #[TestWith(['é 😀 **bold**', 1, 5])]
    #[TestWith(["= Title\r\n\r\né 😀 **bold**", 3, 5])]
    #[TestWith(["\xEF\xBB\xBF**bold**", 1, 1])]
    public function testLintCountsCodePoints(string $source, int $line, int $column): void
    {
        self::assertSame([[$line, $column]], self::positions(CarveRenderer::safe()->lint($source)));
    }

    #[Test]
    public function testIncludedFindingsAndReportsCountCodePoints(): void
    {
        $renderer = CarveRenderer::safe(includeResolver: new DatabaseIncludeResolver([
            'lint' => "日本\n\né 😀 **bold**",
            'loss' => "日本\n\né [x](file:notes)",
        ]));

        self::assertSame([[1, 3], [3, 5]], self::positions($renderer->lintIncluded("é **a**\n\n{{ lint }}")));

        $report = $renderer->renderWithReport('é 😀 [x](file:notes)');
        self::assertSame([1, 9], [$report->losses[0]['line'], $report->losses[0]['column']]);

        $included = $renderer->renderIncluded('{{ loss }}');
        self::assertSame([3, 3], [$included->warnings[0]['line'], $included->warnings[0]['column']]);
    }

    /**
     * @param list<\MarkupCarve\Tempest\LintFinding> $findings
     *
     * @return list<array{int, int}>
     */
    private static function positions(array $findings): array
    {
        return array_map(static fn (LintFinding $finding): array => [$finding->line, $finding->column], $findings);
    }
}
