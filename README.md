# Carve for Tempest

[![CI](https://github.com/markup-carve/tempest-carve/actions/workflows/ci.yml/badge.svg)](https://github.com/markup-carve/tempest-carve/actions/workflows/ci.yml)
[![PHP](https://img.shields.io/badge/PHP-%5E8.5-777bb4)](composer.json)
[![Tempest](https://img.shields.io/badge/Tempest-%5E3.19-1a1a1a)](https://tempestphp.com/)
[![PHPStan](https://img.shields.io/badge/PHPStan-level%209-brightgreen.svg?style=flat)](https://phpstan.org/)
[![License](https://img.shields.io/badge/license-MIT-blue)](LICENSE)
[![Packagist](https://img.shields.io/packagist/v/markup-carve/tempest-carve)](https://packagist.org/packages/markup-carve/tempest-carve)
[![Downloads](https://img.shields.io/packagist/dt/markup-carve/tempest-carve)](https://packagist.org/packages/markup-carve/tempest-carve)

Render [Carve](https://markup-carve.github.io/carve/), a lightweight markup
language for documents and the web, in
[Tempest](https://tempestphp.com/) views with a safe-by-default component.

**[View the live demo →](https://markup-carve.github.io/tempest-carve-demo/)**

```sh
composer require markup-carve/tempest-carve:^0.2
php tempest discovery:generate --no-interaction
```

Tempest 3.19 to 3.21 pins a `nette/php-generator` version with two security
advisories, so Composer 2.11 can refuse to install any Tempest application. See
[#59](https://github.com/markup-carve/tempest-carve/issues/59) for the details and
the Composer setting that allows it until Tempest releases a fix.

```html
<x-carve :content="$document" />
```

Give each text its own `id-prefix` when a page shows more than one, so that
footnotes and equal headings do not share ids (see
[Several texts on one page](docs/usage.md#several-texts-on-one-page)):

```html
<x-carve :content="$article" id-prefix="article-" />
<x-carve :content="$comment" id-prefix="comment-" />
```

This release uses Carve 0.2 through carve-php 0.2. The renderer supports named configurations, profiles, diagnostics, includes, caching, lint, formatting, HTML import, validation, and a model property type. Markdown, text, and ANSI service methods use Carve's built-in writers. Markdown import uses the engine importer.

Tempest discovers the component and its `CarveRenderer` initializer from the
package. See [Usage](docs/usage.md), [Configuration](docs/configuration.md),
[Design](docs/design.md), and [Security](docs/security.md) for details.

## Related

[tempest-highlight-carve](https://github.com/markup-carve/tempest-highlight-carve)
adds Carve as a language to [tempest/highlight](https://github.com/tempestphp/highlight),
so a `.crv` source listing can be syntax-highlighted. That is the complement to
this package: this one renders Carve to output, that one colors the source.
With both installed, the `tempest_highlight` extension highlights Carve fences
inside rendered documents.
