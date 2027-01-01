<?php

use MarkupCarve\Tempest\CarveRenderer;
use function Tempest\Container\get;

/**
 * @var string|null $content Carve content passed through the content attribute
 */
$content ??= null;
// A page variable named $idPrefix is visible here, so read the attribute itself.
$idPrefix = $attributes['id-prefix'] ?? null;
$html = get(CarveRenderer::class)->render($content ?? '', idPrefix: $idPrefix);
?>

{!! $html !!}
