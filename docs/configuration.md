# Configuration

The package discovers `CarveConfig` automatically. Create `carve.config.php` in a folder listed under `autoload.psr-4` in the application's `composer.json`, such as `app/carve.config.php`, to override it. A top-level `config` folder is not searched by default:

```php
use MarkupCarve\Tempest\CarveConfig;
use MarkupCarve\Tempest\CarveProfile;
use Tempest\DateTime\Duration;

return new CarveConfig(
    profile: CarveProfile::Article,
    smartTypography: true,
    sourceLines: false,
    headingIds: 'lower',
    mode: 'interactive',
    sections: true,
    rawHtml: false,
    extensions: ['tempest_highlight', 'tabs'],
    cacheEnabled: true,
    cacheExpiration: Duration::hours(1),
    cacheKeySalt: 'site-rendering',
    namedRenderers: [
        'comments' => new CarveConfig(profile: CarveProfile::Comment),
    ],
    includeResolver: App\Content\DatabaseIncludeResolver::class,
);
```

## Rendering policy

The default profile is `full`. `CarveProfile` offers `Full`, `Article`, `Comment`, and `Minimal`; a matching string is also accepted. Profiles constrain rendered content, while `rawHtml: false` and the engine's default `urlPolicy` keep the secure HTML policy. Set `rawHtml: true` only for trusted source. Pass a custom `urlPolicy` map when the default scheme policy is unsuitable. The engine validates the map.

`headingIds` accepts `off`, `keep-case`, `lower`, `ascii`, `ascii-lower`, `ascii-strict`, or `ascii-strict-lower`. `mode` accepts `interactive` or `static`. `sections` controls heading sections, `smartTypography` is a boolean, and `sourceLines` adds source line attributes. `softBreakMode` maps to the engine `softBreak` option (`newline`, `space`, or `br`).

`idPrefix` goes in front of every id and in-page link of the HTML. It is empty by default. Texts that share a page need different values, so it is usually set per call or with the `id-prefix` attribute, which both replace the configured value; an empty string turns it off. See [Several texts on one page](usage.md#several-texts-on-one-page).

Three more options are passed to the engine's HTML renderer unchanged:

| Option | Does |
| --- | --- |
| `symbols` | Maps a symbol name to its output, so `:star:` becomes the value of `star`. The values are written unescaped; never take them from untrusted input. |
| `labels` | A `MarkupCarve\Carve\Option\Labels` object with the generated texts, such as `new Labels(admonitionWarning: 'Warnung')`. |
| `roundtrip` | Writes what HTML import reads back, such as the frontmatter in a `<template>`. Off by default. Leave `idPrefix` empty with it. |

The profile applies to every output format. A one-off profile can be passed to `render()`, `renderHtml()`, `renderMarkdown()`, `renderPlainText()`, `renderAnsi()`, or `renderWithReport()`:

```php
$html = $carve->render($source, CarveProfile::Comment);
```

## Extensions

`extensions` accepts Carve `ExtensionDefinition` and `ExtensionProvider` objects, or their container-resolvable class names. This adapter also supplies the names `tabs`, `mermaid`, `plantuml` (including `puml` fences), `fenced_render` with a `language` option, and `tempest_highlight`. The names `lowercase_heading_ids` and `ascii_heading_ids` moved to `headingIds`. The engine bundle names are available through `EngineExtensionFactory::types()`. Option arrays use a `type` and snake case factory parameter names. `wikilinks` accepts `url_template`, `url_generator`, `css_class`, and `new_window`. Unknown names and options fail at startup.

`table_chart` (the engine's `carve.tableChart`) draws a chart from each pipe table with the attribute `chart=bar`, `chart=line` or `chart=pie`, and keeps the table below it. The page needs Chart.js and a script that passes it the JSON in the `chart` element. `['type' => 'table_chart', 'table' => 'details', 'summary' => 'Data']` puts the table in a collapsed `<details>`.

A `CarveRenderer` created without the container reads `extensions` from its `CarveConfig` too, unless its own `$extensions` argument is given. Class names need the container, so they are refused there; pass the extension object instead.

A diagram fence keeps its id, classes, other attributes and title on the rendered element. With `mermaid`, `fenced_render`, or `plantuml` with a `language`, the element also gets `role="img"` and an `aria-label` with the fence language, so a screen reader announces the diagram instead of reading its source. Write a better name on the fence with `{aria-label="Login flow"}` or `{aria-labelledby="some-id"}`. A `role` you set is kept too.

Every engine name also exists as a `MarkupCarve\Carve\Extension\Name` case. Use it in place of the string, alone or as the `type` of an option array:

```php
use MarkupCarve\Carve\Extension\Name;

// String form
new CarveConfig(extensions: ['tabs', ['type' => 'external_links', 'internal_hosts' => ['example.com']]]);

// Name form, same result
new CarveConfig(extensions: [Name::Tabs, ['type' => Name::ExternalLinks, 'internal_hosts' => ['example.com']]]);
```

`writers` accepts Carve `OutputWriter` instances. The engine ships `html`, `carve`, `plain`, `markdown`, and `ansi`; a custom `text` writer replaces the plain text output. Register custom writers only for additional targets.

`renderers` maps extension names to `'standard'`, a `Closure`, or a supported `['standard' => [option => value]]` map. The adapter registers the standard renderer for `table_of_contents` and `toc_placement` when configured. An entry in `renderers` for the same extension takes precedence.

## Lint rules

`lintRules` turns individual lint rules on or off for `lint()`, `lintIncluded()` and `carve:lint`. Since carve-php 0.2.3 the eight style rules are off by default: `block-opener-overindented`, `fence-closer-indented`, `figure-group-single-panel`, `heading-marker-mixed`, `list-item-block-overindented`, `plus-attach`, `slash-emphasis-across-lines`, and `table-column-arity`. Map a rule id to `RuleState::On` to enable it, or a default rule to `RuleState::Off` to silence it:

```php
use MarkupCarve\Carve\Option\RuleState;
use MarkupCarve\Tempest\CarveConfig;

return new CarveConfig(
    lintRules: [
        'heading-marker-mixed' => RuleState::On,
        'fence-closer-indented' => RuleState::On,
        'markdown-strong-double-star' => RuleState::Off,
    ],
);
```

A Carve `Rules` object built from `RuleSetting` values with `LintRule` cases is accepted as well. An unknown rule id fails at startup. Rules not listed keep their engine default. Since carve-php 0.2.4 `markdown-table-separator-row` is on by default and reports the `|---|` row of a pasted Markdown table.

## Cache and includes

Caching is off by default. A cache key covers source, target, profile, id prefix, rendering policy, extensions, writers, renderers, and `cacheKeySalt`. A custom extension, writer, or renderer with nonserializable state requires an explicit salt. Change the salt when its behavior changes.

`includeResolver` is a container-resolvable Carve `IncludeResolver`. Its `resolve(IncludeRequest $request): IncludeResponse` method receives `path`, `from`, `options`, `section`, and `budget`. Return `new IncludeResponse(text: $source, id: $stableId)` for a document or `new IncludeResponse(failure: IncludeFailure::NotFound)` for a missing one. All parsing and rendering use the 0.2 include resolver. Include output is cached only when the resolver also implements `IncludeCacheKeyProvider`. `IncludeOptions` can narrow depth and byte limits and set `warningLimit`, the number of include diagnostics to keep. `resolverCallLimit` caps the includes of one document, refused ones too. It is 1,000 by default and accepts 0 to 1,000. An include past the cap stays unexpanded and `include-budget` reports it.
