<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use MarkupCarve\Carve\Option\RuleState;
use MarkupCarve\Tempest\CarveProfile;
use MarkupCarve\Tempest\CarveRenderer;
use MarkupCarve\Tempest\Mapper\CarveCaster;
use MarkupCarve\Tempest\Mapper\CarveContent;
use MarkupCarve\Tempest\Mapper\CarveSerializer;
use MarkupCarve\Tempest\Validation\ValidCarve;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ValidCarveTest extends TestCase
{
    #[Test]
    public function testAcceptsCarveAndEmptyValues(): void
    {
        $rule = new ValidCarve();

        self::assertTrue($rule->isValid("# Heading\n\n/text/"));
        self::assertTrue($rule->isValid(''));
        self::assertTrue($rule->isValid(null));
    }

    #[Test]
    public function testRejectsNonStrings(): void
    {
        $rule = new ValidCarve();

        self::assertFalse($rule->isValid(42));
        self::assertSame('The value is not valid Carve markup: value must be a string', $rule->getErrorMessage());
    }

    #[Test]
    public function testRejectsMarkupTheProfileForbids(): void
    {
        $rule = new ValidCarve(profile: CarveProfile::Minimal);

        self::assertTrue($rule->isValid('/fine/'));
        self::assertFalse($rule->isValid("# Heading\n"));
        self::assertStringContainsString('not allowed by the minimal profile', $rule->getErrorMessage());
    }

    #[Test]
    public function testFindsForbiddenMarkupBehindManyOtherLosses(): void
    {
        $rule = new ValidCarve(profile: CarveProfile::Comment);
        $links = str_repeat("[x](file:notes)\n\n", 100);

        self::assertTrue($rule->isValid($links));
        self::assertFalse($rule->isValid($links . '= Title'));
        self::assertStringContainsString('not allowed by the comment profile', $rule->getErrorMessage());
    }

    #[Test]
    public function testEnforcesTheMaximumLength(): void
    {
        $rule = new ValidCarve(maxLength: 3, message: 'Body: {error}');

        self::assertTrue($rule->isValid('äöü'));
        self::assertFalse($rule->isValid('abcd'));
        self::assertSame('Body: must not exceed 3 characters', $rule->getErrorMessage());
    }

    #[Test]
    public function testRejectsANegativeMaximumLength(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ValidCarve(maxLength: -1);
    }

    #[Test]
    public function testLintFindingsFailOnlyWhenAskedFor(): void
    {
        self::assertTrue((new ValidCarve())->isValid("**bold**\n"));

        $rule = new ValidCarve(lint: true);
        self::assertFalse($rule->isValid("**bold**\n"));
        // C2-W-103 uses the 0.2 lint catalog message.
        self::assertStringContainsString('literal text in Carve', $rule->getErrorMessage());
    }

    #[Test]
    public function testLintRulesSelectWhichFindingsFail(): void
    {
        self::assertTrue((new ValidCarve(lint: true))->isValid("# A\n\n= B\n"));
        self::assertFalse((new ValidCarve(lint: true, lintRules: ['heading-marker-mixed' => RuleState::On]))->isValid("# A\n\n= B\n"));
        self::assertTrue((new ValidCarve(lint: true, lintRules: ['markdown-strong-double-star' => RuleState::Off]))->isValid("**bold**\n"));
    }

    #[Test]
    public function testStrictModeFailsOnParseWarnings(): void
    {
        // C2-N-083 reports an unresolved include on the parse channel.
        $source = "{{ missing }}\n";

        self::assertTrue((new ValidCarve())->isValid($source));
        self::assertFalse((new ValidCarve(strict: true))->isValid($source));
    }

    #[Test]
    public function testCasterAndSerializer(): void
    {
        $caster = new CarveCaster(CarveRenderer::safe());
        $content = $caster->cast('/x/');

        self::assertInstanceOf(CarveContent::class, $content);
        self::assertSame('<p><em>x</em></p>', $content->html());
        self::assertNull($caster->cast(null));
        self::assertSame($content, $caster->cast($content));
        self::assertSame('/x/', (new CarveSerializer())->serialize($content));
        self::assertSame('/y/', (new CarveSerializer())->serialize('/y/'));

        $this->expectException(InvalidArgumentException::class);
        $caster->cast(['not', 'source']);
    }
}
