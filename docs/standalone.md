# Using Helpers without XOOPS

Start in an empty project with PHP 8.2+ and `ext-mbstring`.
Until RC1 appears on Packagist, run `composer require "xoops/helpers:2.0.x-dev"`
to test the latest `master`. Once available, pin RC1 with
`composer require "xoops/helpers:2.0.0-RC1"`.

Save the PHP examples next to `vendor/`. Start each script with `<?php` and
`require __DIR__ . '/vendor/autoload.php';` unless your framework loads Composer.

## Import functions by name

Composer loads [31 namespaced functions](../src/functions-namespaced.php).
An alias makes the choice explicit when the application already uses `collect()`.

```php
use function Xoops\Helpers\{collect as helperCollection, arr_get};

$catalog = ['books' => [['title' => 'Dune'], ['title' => 'Emma']]];
$titles = helperCollection(arr_get($catalog, 'books', []))->pluck('title')->all();
// ['Dune', 'Emma']
```

For a legacy application that needs globals, load
`require_once __DIR__ . '/vendor/xoops/helpers/src/functions.php';` after
Composer, adjusting the vendor path as needed. Each wrapper skips names already
defined. In a framework, prefer imports to avoid [name collisions](../UPGRADE-2.0.md#functions).

## Find a file or a translation

Suppose `manual/english/start.md` exists and the French translation is missing.

```php
use Xoops\Helpers\Utility\{Filesystem, LocalizedFile};

$root = __DIR__ . '/manual';
$page = Filesystem::resolveFileWithin($root, 'english/start.md', ['md']);
$translation = LocalizedFile::resolve($root, 'french', 'start.md');
```

Both calls return the real path of the English file. Check for `null` before
reading. The first call restricts the extension and rejects paths outside the
root. The second tries the requested language, then `english` by default.
Pass a fourth argument to choose a different fallback. For writes to a trusted
destination, `Filesystem::putAtomic()` returns a boolean. Check it before
reporting success.

For return links, use [the README example](../README.md#test-the-20-release-candidate).
`Redirect::localPath()` accepts local paths. `onSiteTarget()` also allows
absolute URLs within a configured site. A site directory such as `/shop`
restricts absolute URLs only. A local `/news` remains valid.
`navigationTarget()` also permits external HTTP(S) links.

## Cache and clock

Composer installs `psr/simple-cache` ^3.0 and `psr/clock` ^1.0.
Use these interfaces in code that only needs a cache or a clock.

```php
use Psr\Clock\ClockInterface;
use Psr\SimpleCache\CacheInterface;
use Xoops\Helpers\Provider\{ArrayCache, SystemDateTimeProvider};
use Xoops\Helpers\Psr\SimpleCacheAdapter;

function recordVisit(CacheInterface $cache, ClockInterface $clock): bool
{
    return $cache->set('article.42', $clock->now()->format(DATE_ATOM), new DateInterval('PT5M'));
}

$cache = new SimpleCacheAdapter(new ArrayCache());
if (recordVisit($cache, new SystemDateTimeProvider())) {
    echo $cache->get('article.42');
}
```

| Provider | Lifetime and clear scope | PSR-16 adapter |
| --- | --- | --- |
| `ArrayCache` | In memory, one instance. Reuse that instance for subsequent reads. | Yes |
| `ApcuCache` | Shared APCu storage, cleared by literal prefix. | Yes |
| `FileCache` | Local directory, cleared by prefix digest. | No |
| `XoopsCacheAdapter` | Host selection, including a native store with a store-wide flush. | No |

For APCu, check `ApcuCache::available()` in the PHP runtime that serves the
request. Use `new SimpleCacheAdapter(new ApcuCache('catalog_v2_'))` with a
unique, nonempty prefix. Avoid overlapping prefixes. Clearing `catalog_`
also affects `catalog_v2_`. An empty prefix disables reads and writes.

**PSR-16 semantics**

- A miss returns your default, including in bulk reads. Stored `null` and `false` retain their values.
- Omitted or `null` TTL means no expiry. Zero, negative and elapsed TTLs delete
  the entry. Positive fractional intervals round up to a whole second.
- Keys must be nonempty strings without `{}()/\@:`. Bulk writes validate keys
  before changing the store. PHP converts decimal string array keys to integers.
  Use `set('123', $value)` or a generator yielding `'123' => $value` in that case.

**Direct file storage**

Use a private directory outside the web root. This example assumes the project
serves only its `public/` subdirectory. On POSIX use the PHP process owner and
mode `0700`. On Windows restrict the directory ACL to the application account.

```php
use Xoops\Helpers\Provider\FileCache;

$files = new FileCache(__DIR__ . '/var/catalog', 'books');
if (!$files->set('book/42', ['title' => 'Dune'], 300)) {
    throw new RuntimeException('Check the cache directory and permissions.');
}
$entry = $files->lookup('book/42');
$title = $entry['found'] ? $entry['value']['title'] : 'Unavailable';
```

The provider API accepts slashes in keys and uses `0` for no expiry on
`FileCache`, `ArrayCache` and `ApcuCache`. Their default TTL is 3,600 seconds.
File and native XOOPS caches disable class instantiation on read. Store scalars
and arrays there. Use `lookup()` to distinguish a stored `null` from a miss.

**Use an existing clock**

```php
use Xoops\Helpers\Provider\SystemDateTimeProvider;
use Xoops\Helpers\Utility\Date;

Date::useClock(new SystemDateTimeProvider());
try {
    $today = Date::now()->format('Y-m-d');
} finally {
    Date::resetProvider();
}
```

Pass your test clock to `Date::useClock()` for deterministic reads.
`Date::setProvider()` and `useClock()` set the same static clock. The last
setter wins. Reset it between jobs or tests. Cache expiry uses system time.

### Laravel

In a service provider, import the classes at file scope and put the bindings
inside `register()`. Inject the concrete types into the consumer and pass them
to `recordVisit()` above. This preserves existing framework interface bindings.

```php
use Xoops\Helpers\Provider\{ArrayCache, SystemDateTimeProvider};
use Xoops\Helpers\Psr\SimpleCacheAdapter;

// Inside register()
$this->app->scoped(SimpleCacheAdapter::class, static fn () => new SimpleCacheAdapter(new ArrayCache()));
$this->app->singleton(SystemDateTimeProvider::class);
```

The array store lives for one request or job under Laravel's scoped lifecycle.
Use the namespaced imports even when Laravel already provides a global helper.

### Symfony

Merge these definitions into `config/services.yaml` under `services`.
With autowiring enabled, inject `SimpleCacheAdapter` and `SystemDateTimeProvider`
by type. You can also wire their service IDs explicitly to arguments typed with
the PSR interfaces. A shared array store lives as long as the container.

```yaml
services:
    Xoops\Helpers\Provider\ArrayCache: ~
    Xoops\Helpers\Psr\SimpleCacheAdapter:
        arguments: ['@Xoops\Helpers\Provider\ArrayCache']
    Xoops\Helpers\Provider\SystemDateTimeProvider: ~
```

## Toolkit reference

| Class | Purpose |
|-------|---------|
| [`HtmlBuilder`](../src/Utility/HtmlBuilder.php) | `attributes`, `classes`, `tag`, `escape`, `text`, `stylesheet`, `script`, `meta` — attribute values escaped automatically; use `text()` to explicitly escape tag content |
| [`Arr`](../src/Utility/Arr.php) | Array helpers with dot notation: `get`, `set`, `has`, `pluck`, `groupBy`, `sortBy`, `where`, `flatten`, `dot`/`undot`, `only`/`except`, `first`/`last`, `wrap`, `collapse` |
| [`Str`](../src/Utility/Str.php) | String helpers: `slug`, `camel`/`snake`/`studly`/`kebab`, `limit`, `random`, `contains`/`startsWith`/`endsWith`, `between`, `mask`, `isEmail`/`isUrl`/`isIp`/`isJson`/`isHexColor` |
| [`Number`](../src/Utility/Number.php) | Number formatting: `format`, `fileSize`, `forHumans`, `percentage`, `ordinal`, `currency`, `clamp` |
| [`Date`](../src/Utility/Date.php) | Date helpers with injectable time source: `now`, `range`, `diff`, `isValid`, `addDays`/`subDays`, `isWeekend`/`isToday`/`isPast`/`isFuture`, `reformat`, `age` |
| [`Value`](../src/Utility/Value.php) | Value resolution: `value` (Closure resolver), `blank`/`filled`, `optional` (null-safe access), `once` (memoization), `missing` (sentinel) |
| [`Collection`](../src/Utility/Collection.php) | Fluent array wrapper: `map`, `filter`, `reject`, `reduce`, `pluck`, `groupBy`, `sortBy`, `first`/`last`, `chunk`, `take`/`skip`, `sum`/`avg`/`min`/`max`, `when`, `pipe`, `tap` |
| [`Pipeline`](../src/Utility/Pipeline.php) | Data transformation chains: `send`, `pipe`, `through`, `thenReturn` |
| [`Stringable`](../src/Utility/Stringable.php) | Fluent string builder: `of`, `trim`, `lower`, `slug`, `toString` |
| [`Filesystem`](../src/Utility/Filesystem.php) | File operations: `readJson`/`putJson`, `mimeType`, `isImage`, `mkdir`, `deleteDirectory`, `copyDirectory`, `zip`/`unzip`, `readChunked` |
| [`Redirect`](../src/Utility/Redirect.php) | Validate local paths, navigation links and same-site redirects with an explicit site URL |
| [`LocalizedFile`](../src/Utility/LocalizedFile.php) | Resolve a file within a language directory, with a fallback language |
| [`Environment`](../src/Utility/Environment.php) | Runtime detection: `isProduction`/`isDevelopment`/`isTesting`, `get`/`require`/`has` |
| [`Benchmark`](../src/Utility/Benchmark.php) | Profiling: `measure` (time + memory), `time`, `average` (multi-iteration) |
| [`Encoding`](../src/Utility/Encoding.php) | URL-safe base64: `base64UrlEncode`/`base64UrlDecode` |
| [`Data`](../src/Utility/Data.php) | Conversion: `toArray`, `toObject`, `toQueryString`, `fromQueryString` |
| [`Retry`](../src/Utility/Retry.php) | Error recovery: `retry` (with backoff), `rescue` (with fallback) |
| [`ThrowHelper`](../src/Utility/ThrowHelper.php) | Guard clauses: `throwIf`, `throwUnless` |
| [`Transform`](../src/Utility/Transform.php) | Conditional transforms: `transform` (if filled), `when` (predicate-based) |
| [`Tap`](../src/Utility/Tap.php) | Side-effect helper: call callback, return original value |
| [`Optional`](../src/Utility/Optional.php) | Access a property or call a method on a possibly missing object |
| [`MissingValue`](../src/Utility/MissingValue.php) | Sentinel returned by `Value::missing()` to distinguish absence from null |
| [`Pagination`](../src/Utility/Pagination.php) | Calculate page counts and clamp the current page to the available range |

`Environment::current()` reads `APP_ENV` outside XOOPS unless explicitly overridden.

Standalone applications can skip the `Service` facades, `DefaultPathLocator`,
`DefaultUrlGenerator`, `XoopsCacheAdapter`, `Integration\XoopsCollection` and
`Integration\Smarty`. The internal `Support\HostDefaults` needs no registration.
See [XOOPS integration](xoops.md) if the host supplies site settings.
