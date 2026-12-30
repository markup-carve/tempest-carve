# Changelog

All notable changes to Carve for Tempest are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and the project follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.2.3] - 2026-12-30

### Breaking

- A `CarveRenderer` created without the container now uses the `extensions` of its configuration. Class names in that list need the container, so they throw there; pass the extension object, or `extensions: []` for the old output (#65).
- Require carve-php 0.2.4, which needs the `ctype` and `mbstring` extensions. It expands at most 1,000 includes per document; split a larger one (#69).
- `carve:lint` and `lint: true` in `ValidCarve` report the `|---|` row of a pasted Markdown table through the new default rule `markdown-table-separator-row`. Set it to `RuleState::Off` in `lintRules` to accept such tables (#69).

### Fixes

- Markdown, plain text and ANSI exports use the selected profile and the configured extensions, as HTML does. Input over the length limit of a profile throws `CarveInputError` in every format (#62).
- `ValidCarve` rejects markup that the profile prohibits even when many other losses come first (#62).
- Reports count every loss, list every profile violation and honor a loss limit above 100. A negative limit counts as zero (#61).
- `strictLosses: true` rejects any loss; it could return HTML with a loss in it (#61).
- Lines and columns of diagnostics count code points, not bytes, and large documents with many findings no longer take quadratic time (#60).
- `carve:lint` with an include root reports a file once when it is both linted and included (#60).
- Diagram fences keep their id, classes, other attributes and title, with carve-php 0.2.4 also in `plantuml` without a `language` (#63, #69).
- `carve:convert` lists dropped or changed content on standard error; it used to drop it without a report (#68).
- `carve:fmt` names a file it cannot format, leaves it unchanged and goes on with the next one. It used to stop with a stack trace (#68).
- `carve:fmt` and `carve:lint` skip an unreadable directory, name it and exit 1 (#68).
- Lint and import messages print control characters of the document as escapes (#68).
- Rendering with includes no longer asks the resolver for a cache key when caching is off (#64).

### Improvements

- The `table_chart` extension of carve-php 0.2.4 draws a chart from a pipe table with a `chart` attribute and keeps the table below it (#69).
- `IncludeOptions::$resolverCallLimit` lowers the include cap. Every value but the default used to throw (#69).
- `mermaid`, `fenced_render` and `plantuml` with a `language` write `role="img"` and an `aria-label`, so screen readers announce the diagram. Set your own with `aria-label` or `aria-labelledby` on the fence (#67).
- New `CarveRenderer::import()` returns the converted source together with the importer's diagnostics (#68).
- The documentation names `app/carve.config.php` as the configuration file, and describes the include warning limit and the writer names as they are (#64).

## [0.2.2] - 2026-12-19

### Fixes

- `TempestHighlightExtension` used directly as a Carve extension writes a fence title before the authored attributes, as carve-php and `CarveRenderer` do (#55).
- `lintIncluded()` applies the configured `headingIds`, like `lint()` (#53).

### Improvements

- New `lintRules` setting on `CarveConfig` and `ValidCarve` turns lint rules on or off. carve-php 0.2.3 makes its eight style rules opt-in; list one with `RuleState::On` to check it again (#53).
- Require carve-php 0.2.3 (#53).
- The security policy now comes from the markup-carve organization (#52).

## [0.2.1] - 2026-12-12

### Fixes

- Update the integration for the typed carve-php 0.2.1 API, including immutable trees and typed options (#48).
- Preserve configured code group classes when selecting ARIA tab mode.
- Keep custom renderers active in static mode and for extension subrows, and reject unknown URL policy keys.
- Keep custom exporter, apostrophe and trusted raw settings of an extension that registers a document transform (#50).

### Improvements

- Require carve-php 0.2.1 for rendering, conversion, formatting, and diagnostics.
- Show package and CI status badges in the README (#47).
- Cancel superseded pull request CI runs to keep the current run visible.

## [0.2.0] - 2026-12-04
### Breaking

- Requires carve-php 0.2. Carve source follows the 0.2 syntax and HTML follows the 0.2 renderer; bundled fixtures use canonical 0.2 syntax (#24).
- Options use the Carve 0.2 names for profiles, heading ids, mode, smart typography, raw HTML and URL policy (#24).
- The engine classes are `MarkupCarve\Carve\Carve` and friends; the 0.1 code paths are gone (#25).

### Improvements

- Rendering, includes, lint, formatting, HTML import, validation and extensions run on carve-php 0.2 (#24).
- Markdown, text and ANSI output use the engine's built-in writers, and heading numbers, wiki links, lint and include diagnostics use the engine's APIs (#27).
- `fromMarkdown()` and `carve:convert --from=markdown` read GitHub Flavored Markdown again, so tables, task lists and strikethrough convert; `--from=gfm` is accepted too (#31).
- Named Carve 0.2 extension bundles are available through a checked factory registry; `wikilinks` takes its class and window options, `plantuml` accepts `puml`, and `softBreakMode` reaches the engine (#30).
- The render cache key includes the installed carve-php commit, so an engine update no longer serves stale HTML (#33).
- `composer.json` requires `league/commonmark`, which the Markdown import needs (#36).
- Extension entries accept the `MarkupCarve\Carve\Extension\Name` cases from carve-php, as the entry itself or as its `type`. `tabs` takes `mode` (`css` or `aria`) and `external_links` takes `internal_hosts` (#41).
- PlantUML fences are named `carve.plantuml.plantuml` and `carve.plantuml.puml`; their HTML is unchanged (#41).
- A configured table of contents renders through carve-php's standard renderer; a renderer the host registers for the same name wins (#40).
- Tempest Highlight highlights Carve fences that carry attributes or a title, and applies the line number and line highlight options of a fence (#38, #39).

## [0.1.3] - 2026-11-12

### Changed

- Require carve-php `^0.1.17`, up from `^0.1.14` (#22).
- `render()`, `renderHtml()` and `CarveContent::html()` return HTML without a
  final line feed, as the Carve HTML API specifies (#22).
- `format()` and `carve:fmt` write `|=` header cells, `***` thematic breaks and
  braced table alignment (`|={>}`); the old `|=>` spelling is still read and is
  reported by the `deprecated-cell-alignment` lint rule (#22).
- `lint()`, `carve:lint` and `ValidCarve` honor `%% carve-lint-disable-next-line`
  and the other suppression comments (#22).

### Removed

- The lint rule alias `a11y/heading-jump`; use `heading-level-skip`.
- `fromHtml()` and `carve:convert` no longer read `data-djot-*` attributes
  (markup-carve/carve#5735).

## [0.1.2] - 2026-10-23

### Added

- `CarveRenderer::lint()` and `lintIncluded()` over the engine's
  `DocumentLinter` and `IncludeLinter`, with the configured extensions (#19).
- `CarveRenderer::format()` with `alignTables`, and `fromMarkdown()` /
  `fromHtml()` import (#19).
- Console commands `carve:render`, `carve:lint`, `carve:fmt` (with
  `--align-tables`) and `carve:convert` (#19).
- `ValidCarve` validation rule (#19).
- `CarveContent` property type with a mapper caster and serializer (#19).
- Extensions configured by name or as arrays with options, including a wiki-link
  `url_template` (#19).
- `tempest_highlight` extension that highlights fenced code with
  tempest/highlight and tempest-highlight-carve (#19).

### Changed

- Require carve-php `^0.1.14`, up from `^0.1.11`, and `tempest/console`,
  `tempest/mapper` and `tempest/validation` (#19).

## [0.1.1] - 2026-10-08
### Changed

- Require carve-php `^0.1.11`, up from `^0.1.9`. That release added the
  `destination-denied` render-loss code, so a denied destination such as
  `[x](javascript:alert(1))` now appears in `RenderReport::$losses` and
  `renderWithReport(..., strictLosses: true)` rejects the document instead of
  rendering it with a blanked target. On 0.1.9 the same document reported
  nothing and strict mode accepted it.

## [0.1.0] - 2026-09-20

### Added

- First release: Carve rendering for Tempest applications
- Safe-by-default `x-carve` Tempest View component
- Discoverable singleton `CarveRenderer` service
- Tempest-native configuration with named profiles and extension registration
- Optional content-hash rendering cache through Tempest Cache
- Rendering diagnostics, profile violations, and bounded loss reports
- Opt-in source-line annotations for editor preview synchronization
- HTML, Markdown, plain-text, and ANSI service outputs
- Container-resolved include resolvers with structured results and bounded expansion
- Dependency-aware include caching through resolver-provided invalidation keys
- Named renderer configurations and per-call profile overrides
- Reusable PHPUnit assertions for rendering, safety, and warnings
