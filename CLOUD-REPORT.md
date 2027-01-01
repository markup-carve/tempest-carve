# Cloud report: id prefix and engine options

Base: `origin/main` at `e56ae1a`. Engine: carve-php 0.2.4. Branch: `cloud/b20-tempest`.

## What changed

1. **Id prefix** (C2-H-223), commit "Add an id prefix for pages that show several texts".
   - `CarveConfig::$idPrefix`, empty by default. A bad value fails at startup, like an unknown lint rule.
   - A last argument `?string $idPrefix = null` on `render()`, `renderHtml()`, `renderIncluded()` and `renderWithReport()`. Null takes the configured value, an empty string turns it off.
   - `CarveRenderer::withIdPrefix()`, as in laravel-carve. It also reaches the named renderers.
   - The attribute `id-prefix` (or `:id-prefix`) on `<x-carve>`.
   - `CarveContent::html(idPrefix: ...)` for model properties; its memo is kept per prefix.
   - The prefix is part of both cache keys (render and include).
   - Documented in the README, `docs/usage.md` and `docs/configuration.md`.
2. **Plain pass-through options**, commit "Pass symbols, labels and roundtrip to the HTML renderer".
   - `CarveConfig::$symbols`, `$labels` and `$roundtrip`, also part of the cache key.
   - Documented in `docs/configuration.md` and `docs/security.md` (symbol values are written unescaped, C2-H-124).

New parameters are last in every signature, so existing positional calls keep their meaning.

## Changelog lines (CHANGELOG.md is not touched)

- Add an id prefix, so that several texts on one page do not share ids: `idPrefix` in `CarveConfig` and on the HTML render methods, `withIdPrefix()`, and `id-prefix` on `<x-carve>`.
- Add the `symbols`, `labels` and `roundtrip` options to `CarveConfig`.

## Repro

Two renders of one text on one page; the script prints the ids that occur twice.

```php
<?php require 'vendor/autoload.php';
$r = new MarkupCarve\Tempest\CarveRenderer();
$s = "= Title\n\nText[^a].\n\n::: warning \"Careful\"\nBody\n:::\n\n[^a]: Note\n";
$dup = static function (string $h): string { preg_match_all('/ id="([^"]*)"/', $h, $m); return json_encode(array_keys(array_filter(array_count_values($m[1]), fn ($n) => $n > 1))); };
echo 'without prefix: ', $dup($r->render($s) . $r->render($s)), "\n";
try { echo 'with prefix: ', $dup($r->render($s, idPrefix: 'a-') . $r->render($s, idPrefix: 'b-')), "\n"; } catch (Error $e) { echo $e->getMessage(), "\n"; }
```

Saved as `repro.php` and run with `php repro.php` in the repository root.

Base:

```
without prefix: ["Title","fnref1","adm-1","fn1"]
with prefix: Unknown named parameter $idPrefix
```

This branch:

```
without prefix: ["Title","fnref1","adm-1","fn1"]
with prefix: []
```

## Tests and checks

PHP 8.5.14 from conda-forge, because the container has PHP 8.3 only.

| Check | Base | Branch |
| --- | --- | --- |
| PHPUnit, stable dependencies | 201 tests, 540 assertions, 1 skipped | 214 tests, 616 assertions, 1 skipped |
| PHPUnit, lowest dependencies, `display_errors=0` | not run | 214 tests, 616 assertions, 1 skipped |
| PHPUnit, lowest dependencies, without an ini file | 1 failure | 1 failure, the same test (run after the first commit) |
| PHPStan level 9 (`--memory-limit=2G`) | crashed at the 128M default limit | no errors |
| phpcs | clean | clean |
| `composer validate` | not run | valid |

- New: `tests/IdPrefixTest.php` (10 tests) and `tests/RenderOptionsTest.php` (3 cases). 9 of the 10 and all 3 failed before their change. The tenth, for a page variable named `$idPrefix`, guards a regression that the first version of this change had: Tempest passes page variables into components, so the component reads the attribute itself.
- The skipped test is `testFmtCommandSkipsAnUnreadableDirectory`, because the container runs as root.
- The failure without an ini file is `testConvertCommandReportsLossesOnStandardError`: PHP prints deprecations of an old Guzzle release to standard output. It is not related to this change.

### Output comparison

All 1,322 `.crv` and `.md` files of the spec repository, base against branch with the same dependencies:

- default configuration: HTML, report, Markdown, text, ANSI, formatted source and lint findings
- with `tabs`, `table_of_contents`, `tempest_highlight` and raw HTML: HTML

10,576 results, **no difference**.

The same files were also rendered with two prefixes: no id was shared between the two, and the output with the prefix removed equals the output without one.

### Time

`render()`, median of 15 runs, two rounds:

| Input | Base | Branch, no prefix | Branch, with prefix |
| --- | --- | --- | --- |
| ordinary document, 128 KB | 79.0 / 80.2 ms | 80.5 / 78.8 ms | 84.1 / 82.4 ms |
| repeated input, 128 KB | 236.9 / 237.2 ms | 235.2 / 238.2 ms | 249.9 / 257.6 ms |

## Engine options compared with this package

Already passed on: `alignTables`, `codeBlockRenderer` (through `tempest_highlight`), `extensions`, `headingIds`, `headingShift` (through an extension), `includes`, `maxLosses` and `strictLosses` (report only), `mode`, `profile`, `rawHtml`, `renderers`, `rules` (`lintRules`), `sections`, `smartTypography`, `softBreak`, `sourceLines`, `urlPolicy`.

Added here: `idPrefix`, `symbols`, `labels`, `roundtrip`.

Still missing:

| Option | Read by | Recommendation |
| --- | --- | --- |
| `social` | HTML render, Markdown export | Add next. It holds host functions, so it needs a decision on the cache key, and it has to reach the Markdown export too. |
| `allowLosses` | render, import, exports | Add as an argument of `renderWithReport()` if strict mode is used with known losses. It changes what the report counts. |
| `strictLosses`, `maxLosses`, `allowLosses` for the exports | Markdown, text and ANSI | The export methods return a string and no loss report. Add together with a report for exports. |
| `platforms`, `upgrade` | lint | Useful for `lint()` and `carve:lint`; needs a config key, arguments and console flags. |
| `normalize`, and the `layout` argument | format | `normalize` fits next to `alignTables` in `format()` and `carve:fmt`. Leave `layout` to direct engine use. |
| `adapter`, `listTable`, `alignmentClasses`, `maxDepth`, `maxNodes` | import | `import()` takes no options. Let it accept an engine `Options` object in one step. The two limits matter for untrusted HTML. |
| `PhpImport` switches (`preserveHeadingIds`, `math`, `highlight`, ...) | import | Same step: accept a `PhpImport` object. |
| `PhpRender` (`xhtml`, `stripAuthoredStyle`) | HTML render | Leave out until asked for. `renderWithDocumentTransforms()` takes it as an extra argument. |
| `xrefDisplay` | HTML render | Leave out. It acts only on a `display` field that source syntax never sets (C2-H-096), and this package renders source. |

## Points of the task that did not match

- The task names no base branch, so `origin/main` was used.
- symfony-carve has `id_prefix` only as a per-call option, without a configuration key. The task asks for one here, so there is one; the docs say that it is usually set per call.
- The list of comment cases to check on the base is not part of this task text, so there was nothing to reproduce beyond the three points.
- Nothing in the engine or the formatter was changed, so formatted source and lint reports could only stay equal.

## Still open

- The missing options in the table above.
- `carve:render` has no `--id-prefix` flag. It writes one document, so it was left out; the configured prefix applies.
- HTML that the engine does not write keeps its ids (C2-H-223): raw HTML with `rawHtml: true`, and the HTML string of a closure in `renderers`. This is documented.
- Cache keys have new parts, so cached output is rendered once more after the update.

DONE
