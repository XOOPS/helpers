# Upgrading XOOPS Helpers from 1.x to 2.0

This guide compares v2.0.0-RC1 with v1.2.1. The package is still
`xoops/helpers`, the namespace is `Xoops\Helpers` and the license is still
[MIT](LICENSE). Earlier tags retain their original licenses. The `1.x` branch
receives maintenance fixes.

## Before updating

1. Save the working application revision, `composer.json` and `composer.lock`.
   Test on a separate installation with its own cache storage.
2. Check PHP 8.2+ and `ext-mbstring`. Composer now also requires `psr/clock`
   ^1.0 and `psr/simple-cache` ^3.0. Check consumers pinned to older interface
   versions. Keep `ezyang/htmlpurifier` installed if you depend on HTML purification.
3. Run `composer why xoops/helpers` in the application's Composer directory.
   ModuleTools v1.8.1 and SmartyExtensions v2.0.0-RC2 accept Helpers
   `^1.2 || ^2.0`. Their predecessors v1.8.0 and v2.0.0-RC1 require
   Helpers 1.x. Check bundled copies as well as the root manifest. Keep
   XOOPS 2.7 on 1.x. See the [consumer upgrade checks](docs/compatibility.md)
   for a joint update when both packages are installed.
4. For a Helpers-only update in the test project, choose one version.
   Until RC1 appears on Packagist, test the latest `master` with
   `composer require "xoops/helpers:2.0.x-dev" --no-install --no-scripts --no-plugins`.
   Once RC1 is available, run
   `composer require "xoops/helpers:2.0.0-RC1" --no-install --no-scripts --no-plugins`.
   Review the manifest, lockfile and full commit
   shown by `composer show --locked xoops/helpers`. Install the reviewed
   lockfile with `composer install` and run `composer check-platform-reqs`.
   Use `^2.0` for stable deployments once 2.0.0 ships. Never alias 2.0 as
   1.x to bypass a conflict.

## Public API

RC1 retains the public method signatures and all 31 optional global
function signatures from v1.2.1. Two existing classes gain public methods,
`Date::useClock()` and `HtmlSanitizer::useCacheDirectory()`. The remaining
migration work depends on which defaults your application uses.

### Paths and configuration

`Provider\DefaultPathLocator` now throws `LogicException` if an operation
requires a missing or empty `XOOPS_ROOT_PATH`. Bootstrap XOOPS before calling
`Path::base()`, `module()` or `theme()`. For a custom layout, install a
`Contracts\PathLocatorInterface` via `Path::use($locator)`.

A configured `XOOPS_VAR_PATH` or `XOOPS_UPLOAD_PATH` still works independently
for storage or uploads. Without overrides these paths need the root.
Empty root and variable paths are skipped when looking up configuration files.
In standalone code, pass your own root to `Utility\Filesystem::resolveFileWithin()`
or `Utility\LocalizedFile::resolve()`.

### Redirects

`Service\Url::onSiteTarget()` now trusts the base returned by the generator
installed with `Url::use()` ahead of `XOOPS_URL`. Ensure `generate()` with no
arguments returns the intended site URL from trusted configuration. Check the
scheme, host, explicit port and installation directory. `Url::reset()` removes
the override. Without either setting only local paths are accepted, even if
`Url::to()` previously generated a link from request headers.

For standalone redirects use `Utility\Redirect::onSiteTarget($target, $siteUrl, $fallback)`.
The configured directory applies to absolute URLs. A local path such as
`/news` remains local even if the site URL ends in `/shop`.

### Sanitizer storage

A custom `Path::use()` locator no longer changes the HTMLPurifier definition
directory implicitly. If the old location should be preserved, configure both
together and repeat when switching locators. Here `$locator` is your existing
`PathLocatorInterface` implementation.

```php
use Xoops\Helpers\Service\{HtmlSanitizer, Path};

Path::use($locator);
HtmlSanitizer::useCacheDirectory(Path::storage('caches/htmlpurifier'));
```

Pass the final directory, `''` for memory only or `null` for automatic detection.
With a root, automatic detection tries `XOOPS_VAR_PATH/caches/htmlpurifier`
or `XOOPS_ROOT_PATH/xoops_data/caches/htmlpurifier`. Without a root, even if
`XOOPS_VAR_PATH` is set, it uses memory. Unusable directories also fall back to
memory. Changing directories clears memoized purifier instances.
`HtmlSanitizer::flush()` alone preserves the selection.

## Cache migration

Expect **cold reads on native XOOPS and file storage**. Budget for rebuilding
popular entries. Use the adapter for reads, writes and invalidation, including
in scheduled tasks. Code that constructs the old keys directly will miss 2.0
entries.

For native and file stores, **drain 1.x web workers and background jobs before
starting 2.0 traffic**. A per-key deletion by one version leaves the other
version's entry intact. If both versions must run together, invalidate every
changed key through both versions' adapters until all old workers stop.
APCu entries with the same prefix and key still share invalidation. If you
change the APCu prefix, coordinate invalidation across both prefixes too.

| Backend | Key changes and invalidation |
| --- | --- |
| Native `XoopsCache` | The core normalizes punctuation. Helpers now uses `xmf2_` followed by SHA-256 of `serialize([$prefix, $key])`. `forget()` targets that key. **Flush clears the entire native store**, including unrelated entries. |
| Files | Old files used one hash of the concatenated prefix and key. New names use `sha256(prefix)-sha256(key).cache`. Flush now removes only that prefix's entries. A scan or deletion failure returns `false`. |
| APCu | Keys still use the literal prefix plus key. Prefix-only flush dates from v1.2.1. In 2.0 an empty prefix disables all APCu access. Reads miss and mutations return `false`. |

- For file storage, check the PHP process owns the private directory, including
  an existing `XOOPS_VAR_PATH/caches/xmf`. Use `0700` on POSIX. New files use
  `0600`. On Windows restrict access with ACLs. A shared directory can cause
  failed writes. See [fallback locations](docs/xoops.md#choose-cache-and-sanitizer-storage).
- Set a distinct, non-overlapping APCu prefix for every application. The
  default `xmf_` is shared. During a rolling upgrade use a new prefix if the
  value format changes. A 1.x file flush can remove 2.0 files sharing its directory.
- Keep native and file values to scalars and arrays. For PSR-16 use
  `Psr\SimpleCacheAdapter` with `Provider\ArrayCache` or `Provider\ApcuCache`.
  `Psr\InvalidCacheKey` implements the PSR invalid-argument interface.
  PSR-16 TTL zero deletes an entry. The underlying providers use zero for
  no expiry. See [examples and key rules](docs/standalone.md#cache-and-clock).

## Functions

Composer loads `src/functions-namespaced.php` automatically. To migrate,
import the names you use in each PHP file. Calls can keep their existing spelling.

```php
use function Xoops\Helpers\{collect, str};

$names = collect([['name' => 'Ada']])->pluck('name')->all();
$slug = str('New Books')->slug()->toString();
```

Remove the explicit include of `src/functions.php` after the last global caller
migrates. If a module still needs globals, require that file once **after**
Composer. Each wrapper skips a previously defined name, so an existing global
may have different semantics. An explicit `\collect()` always selects the
global function. Remove that leading slash to use the import.

Check for clashes with `value`, `blank`, `filled`, `optional`, `collect`,
`str`, `tap`, `transform`, `retry`, `rescue`, `throw_if`, `throw_unless` and
`env`. Use an alias such as `use function Xoops\Helpers\collect as helperCollect;`
to use both implementations in one file.

## Clocks

`Contracts\DateTimeProviderInterface` now extends `Psr\Clock\ClockInterface`
with the same `now(): DateTimeImmutable` contract. Existing providers still
work with `Date::setProvider()`. Use `Date::useClock()` for any PSR-20 clock.
The most recent setter wins until `Date::resetProvider()`.

## Verify and roll back

Test a module link and a rejected external return URL. Check the actual storage
paths, sanitizer fallback, configuration and language lookup. Write, retrieve
and forget a disposable cache key, then verify a different prefix still works.
Test whole-store flush only on a dedicated disposable store.

If the deployment fails, keep traffic paused while rolling back.

1. Drain 2.0 requests and jobs. Restore the previous application, manifest and
   lockfile, then run `composer install`.
2. **Before resuming 1.x traffic**, use the restored adapter to forget or
   rebuild 1.x entries for all records changed during 2.0 operation. Include
   any old APCu prefix. If the changed keys are unknown, rebuild the affected
   caches or start with a fresh, isolated prefix. Avoid a whole-store flush
   on shared storage.
3. Restart workers and check a recently changed record against its source
   before reopening traffic. Retire unused cache entries after the rollback window.
