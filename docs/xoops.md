# Using Helpers with XOOPS

Check the site's [Composer constraints](../UPGRADE-2.0.md#before-updating) first.
Use the same Composer autoloader as XOOPS. After the normal site bootstrap the
facades read host settings on demand. No service registration is required for
the defaults.

## Build a module link

```php
use Xoops\Helpers\Service\{Config, Url};
use Xoops\Helpers\Utility\HtmlBuilder;

$label = (string) Config::get('system.sitename', 'Home');
$href = Url::module('news', 'article.php', ['id' => 42]);
echo HtmlBuilder::tag('a', ['href' => $href], HtmlBuilder::text($label));
```

## What the host supplies

The internal `Support\HostDefaults` reads four constants when requested.
Loading Composer before the host defines them does not freeze their values.

| Constant | Uses |
| --- | --- |
| `XOOPS_ROOT_PATH` | Installation root for `Path::base()`, `public()`, modules, themes and default subdirectories. Required for automatic sanitizer disk caching. |
| `XOOPS_VAR_PATH` | `Path::storage()`, configuration files, file cache and sanitizer definitions. |
| `XOOPS_URL` | Site URL for generated links and the default trusted base for `Url::onSiteTarget()`. |
| `XOOPS_ENVIRONMENT` | `Environment::current()` checks an explicit override first, then this constant, then `APP_ENV` and finally `production`. |

The default providers also read `XOOPS_UPLOAD_PATH` and `XOOPS_UPLOAD_URL`
directly for upload paths and links. Without overrides, storage defaults to
`xoops_data` under the root and uploads to `uploads`. A missing or empty root
throws `LogicException` only for paths that require it.

- Use `Path::use($locator)` with a `PathLocatorInterface` for a custom layout.
  `Path::languageFile('news', 'french', 'main.php')` tries English if needed.
  Use only trusted, allowlisted module, language and file names. When both
  files are missing, it returns the requested path. An `is_file()` check
  establishes existence only. For directory containment, pass a trusted base
  to `Path::resolveLocalizedFile()` and check for `null` before inclusion.
  See the [language file example](TUTORIAL.md#3-path-resolution).
- `Url::use($generator)` accepts a `UrlGeneratorInterface`. Its `generate()`
  result becomes the trusted site for `Url::onSiteTarget()`. Configure a fixed
  site URL. Without an explicit generator or `XOOPS_URL`, the default generator
  can build links from the request, but same-site redirects accept local paths only.

## Load configuration

`Config::get('system.sitename', 'XOOPS')` reads the system settings. For a module
whose settings live in the database, register a loader before the first lookup.
This example uses a module settings array provided by the bootstrap.

```php
use Xoops\Helpers\Service\Config;

$settings = $GLOBALS['xoopsModuleConfig'] ?? [];
Config::registerLoader('news', static function () use ($settings): array {
    return $settings;
});
$perPage = Config::get('news.items_per_page', 10);
```

Register this loader only in the corresponding module context. The closure
captures a snapshot. A dynamic loader can query the module on each reload.

`Config` keeps loaded settings in memory and can read an optional cache set
with `Config::setCache()`. On a miss, the source order is a registered loader,
a supporting `Config::setProvider()` provider, `$GLOBALS['xoopsConfig']` for
`system`, then PHP files returning arrays. The file candidates are
`XOOPS_VAR_PATH/configs/<module>.php` and
`XOOPS_ROOT_PATH/modules/<module>/config.php` when their respective bases exist.

### Switching configuration sources

Registering a loader leaves cached settings in place. When changing sources,
use a fresh cache prefix for all new workers or drain requests and jobs using
the old source before reusing a shared prefix. Otherwise an old worker can
write stale settings back after the switch.

For a shared prefix, delete `config.news` through the configured cache and
verify the old entry is gone. If deletion fails or the old value is still
readable, switch to a clean, isolated cache before proceeding.
`Config::reload()` attempts deletion but does not report failure and can
read the old value again.

After registering the new loader, call `Config::reload('news')` once before
the first lookup in each process that could hold old settings in memory.
Check the result against the new source before resuming traffic. Fresh
processes with an empty cache can use the normal first lookup.

## Choose cache and sanitizer storage

`Cache` uses `XoopsCacheAdapter` unless you supply a Helpers
`Contracts\CacheInterface` through `Cache::use()`. The default adapter checks
each operation in this order.

1. An already loaded `XoopsCache` class selects the native backend.
   `Cache::flush()` clears the **whole native store**. Use `forget($key)` for one entry.
2. Enabled APCu uses the literal prefix `xmf_` by default. Assign different,
   non-overlapping prefixes to applications sharing APCu.
3. File storage uses `XOOPS_VAR_PATH/caches/xmf`. Without that constant it
   tries `xmf_cache` under the Windows temporary directory or a per-user
   `xmf_cache_<uid>` directory under the POSIX temporary directory. The POSIX
   temporary fallback requires `posix_geteuid()`. If no private directory is
   available, expect cache misses and failed writes.

The adapter chooses a backend by availability. A failed write does not retry
on another backend. Keep values portable by storing scalars and arrays.
For a site with its own prefix, configure the adapter once during bootstrap.

```php
use Xoops\Helpers\Provider\XoopsCacheAdapter;
use Xoops\Helpers\Service\Cache;

Cache::use(new XoopsCacheAdapter('news_site_'));
```

`Service\HtmlSanitizer` uses the optional `ezyang/htmlpurifier` package.
Without it, `purifier()` and `purify()` on nonblank input return `null`. For a plain-text fallback,
escape the original input before rendering.

```php
use Xoops\Helpers\Service\HtmlSanitizer;
use Xoops\Helpers\Utility\HtmlBuilder;

$input = '<em>Welcome</em>';
$html = HtmlSanitizer::purify($input) ?? HtmlBuilder::text($input);
```

With a root, automatic storage uses `caches/htmlpurifier` under `XOOPS_VAR_PATH`
or under the root's `xoops_data` directory. Without a root or usable directory,
definitions stay in memory. [Set a custom directory explicitly](../UPGRADE-2.0.md#sanitizer-storage)
when switching path locators.

## Integrate and reset

- Use `Integration\XoopsCollection::fromHandler($handler, $criteria)` and
  `pluckVar()` for objects exposing `getVar()`.
- Call `Integration\Smarty\PluginRegistrar::register($xoopsTpl)` once per Smarty
  instance for `asset_url`, `format_number` and `css_classes`. See the
  [template examples](TUTORIAL.md#17-smarty-template-plugins).
- In tests or long-running workers, call `Path::reset()`, `Url::reset()`,
  `Cache::reset()` and `Config::reset()` between host contexts. Reset sanitizer
  storage with `HtmlSanitizer::useCacheDirectory(null)` and clear memoized
  purifiers with `HtmlSanitizer::flush()`. Resetting a facade does not erase
  entries in a persistent cache. If you changed the clock with `Date::useClock()`
  or `Date::setProvider()`, call `Date::resetProvider()`. After
  `Environment::set()`, call `Environment::reset()`.
