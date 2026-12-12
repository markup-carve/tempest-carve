<?php

declare(strict_types=1);

namespace Tests;

use MarkupCarve\Tempest\CarveRenderer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class Engine021Test extends TestCase
{
    #[Test]
    public function testTheHostRendersTheNewArrowContract(): void
    {
        $source = "a <=> b\n\n---> <--- <---> ===> <=== <===>\n";

        self::assertSame(
            "<p>a &lt;=&gt; b</p>\n<p>⟶ ⟵ ⟷ ⟹ ⟸ ⟺</p>",
            CarveRenderer::safe()->render($source),
        );
    }
}
