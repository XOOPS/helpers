# XOOPS Helpers

Build HTML links, check redirect targets, work with files and transform data in plain PHP.
XOOPS modules can also use the site's paths, URLs, configuration and cache.

[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)
[![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777BB4.svg)](https://www.php.net/)

## Test the 2.0 release candidate

Use PHP 8.2 or later with `ext-mbstring` and Composer. Test RC1 in an empty
project or a separate copy of your application. Keep production sites on
their current 1.x constraint while testing.

Install [v2.0.0-RC1](https://github.com/XOOPS/helpers/releases/tag/v2.0.0-RC1)
from Packagist by requesting the exact version.

```bash
composer require "xoops/helpers:2.0.0-RC1"
```

Save this as `example.php` beside `vendor/` and run `php example.php`.
The requested destination is off site, so the link points to the local catalog.

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use Xoops\Helpers\Utility\{HtmlBuilder, Redirect};

$requested = 'https://other.example/offers';
$href = Redirect::onSiteTarget($requested, 'https://shop.example', '/catalog');

echo HtmlBuilder::tag('a', ['href' => $href], HtmlBuilder::text('Books & Music'));
// <a href="/catalog">Books &amp; Music</a>
```

`HtmlBuilder::tag()` escapes attribute values. Use `text()` for plain text inside
the tag because the content argument also accepts trusted HTML. Check the URL
separately, as shown above.

## Using with XOOPS

Install through the site's Composer project once its dependencies allow 2.0.
After the XOOPS bootstrap, module code can use the existing site configuration.

```php
use Xoops\Helpers\Service\{Config, Path, Url};

$siteName = Config::get('system.sitename', 'XOOPS');
$article = Url::module('news', 'article.php', ['id' => 42]);
$template = Path::module('news', 'templates/article.tpl');
```

Check the [upgrade guide](https://github.com/XOOPS/helpers/blob/master/UPGRADE-2.0.md)
before updating a 1.x site. It covers Composer conflicts, storage, redirect
settings and cache invalidation.

## Choose a guide

| Task | Start here |
| --- | --- |
| Resolve a file inside a directory, find a translation or filter a collection | [Standalone PHP](https://github.com/XOOPS/helpers/blob/master/docs/standalone.md) |
| Inject a PSR-16 cache or PSR-20 clock in PHP, Laravel or Symfony | [Cache and clock examples](https://github.com/XOOPS/helpers/blob/master/docs/standalone.md#cache-and-clock) |
| Configure a module, change a provider or register Smarty plugins | [XOOPS integration](https://github.com/XOOPS/helpers/blob/master/docs/xoops.md) |
| Check whether an application can install RC1 | [Consumer compatibility](https://github.com/XOOPS/helpers/blob/master/docs/compatibility.md) |
| Choose a supported version or report a test result | [Support and RC1 feedback](https://github.com/XOOPS/helpers/blob/master/SUPPORT.md) |
| Adapt existing XOOPS module code | [Developer tutorial](https://github.com/XOOPS/helpers/blob/master/docs/TUTORIAL.md) |
| Review changes by version | [Changelog](https://github.com/XOOPS/helpers/blob/master/CHANGELOG.md) |

Composer loads the 31 functions in `Xoops\Helpers`. After loading the autoloader,
import the functions you need. Global wrappers are opt-in.

```php
use function Xoops\Helpers\{collect, str_slug};

$titles = collect([['title' => 'First Post'], ['title' => 'New Books']])->pluck('title');
$slugs = $titles->map(fn (string $title) => str_slug($title))->all();
// ['first-post', 'new-books']
```

Composer installs `psr/clock` ^1.0 and `psr/simple-cache` ^3.0. Optional packages
include `ext-intl` for locale-aware formatting, `ext-zip` for ZIP operations,
`ext-apcu` for APCu storage and `ezyang/htmlpurifier` for HTML purification.

## Contributing

In a source checkout, run `composer install` and `composer check` for both test
suites, PHPStan and the architecture checks. See the
[contribution guide](https://github.com/XOOPS/helpers/blob/master/CONTRIBUTING.md).

## License

[MIT](LICENSE) · Copyright (c) 2000-2026 XOOPS Project (https://xoops.org).
