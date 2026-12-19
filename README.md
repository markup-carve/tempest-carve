# Carve for Tempest

[![CI](https://github.com/markup-carve/tempest-carve/actions/workflows/ci.yml/badge.svg)](https://github.com/markup-carve/tempest-carve/actions/workflows/ci.yml)
[![PHP](https://img.shields.io/badge/PHP-%5E8.5-777bb4)](composer.json)
[![Tempest](https://img.shields.io/badge/Tempest-%5E3.19-1a1a1a)](https://tempestphp.com/)
[![PHPStan](https://img.shields.io/badge/PHPStan-level%209-brightgreen.svg?style=flat)](https://phpstan.org/)
[![License](https://img.shields.io/github/license/markup-carve/tempest-carve)](LICENSE)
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

```html
<x-carve :content="$document" />
```

This release uses Carve 0.2 through carve-php 0.2. The renderer supports named configurations, profiles, diagnostics, includes, caching, lint, formatting, HTML import, validation, and a model property type. Markdown, text, and ANSI service methods use Carve's built-in writers. Markdown import uses the engine importer.

The `carve:*` console commands need `tempest/console`, which
`tempest/framework` already includes. The package does not require it, so it
installs under Composer's default advisory blocking. Tempest 3.19 to 3.21 pin
`nette/php-generator` versions covered by advisory `PKSA-255c-td5d-vgjc`
through `tempest/framework`, `tempest/console` and `tempest/http`, so an
application that requires one of them adds that id to its own
`config.policy.advisories.ignore-id` until Tempest moves the pin.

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
