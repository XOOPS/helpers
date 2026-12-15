# Changelog

All notable changes to this project will be documented in this file.

The format is based on Keep a Changelog and this project follows Semantic Versioning where practical.

## [2.0.0-RC1] — 2026-12-15

This first release candidate brings the standalone PHP toolkit and XOOPS
integration together in one MIT-licensed package. Test it in a separate
installation. Keep XOOPS 2.7 sites on the 1.x maintenance line.

See the [upgrade guide](UPGRADE-2.0.md) for dependency checks, storage
configuration, cache invalidation and rollback. [ModuleTools v1.8.1](https://github.com/XOOPS/moduletools/releases/tag/v1.8.1)
and [SmartyExtensions v2.0.0-RC2](https://github.com/XOOPS/smartyextensions/releases/tag/v2.0.0-RC2)
accept both Helpers majors.

### Added

- Composer loads all 31 functions in `Xoops\Helpers`. The optional global wrappers
  keep their signatures and skip names already defined by the application.
- Standalone `FileCache` and `ApcuCache` providers and a PSR-16 adapter for
  `ArrayCache` and `ApcuCache`. File and native caches retain restricted object reads.
- `Date::useClock()` accepts PSR-20 clocks. Existing date providers remain compatible.
  `DateTimeProviderInterface` now extends PSR-20's `ClockInterface`.
- `Utility\Redirect` and `Utility\LocalizedFile` provide standalone versions
  of the redirect and language-file helpers. The existing facade signatures remain available.
- `HtmlSanitizer::useCacheDirectory()` sets the definition cache directory.
  Pass `null` to restore automatic detection or an empty string for in-memory definitions.
- Guides for [standalone applications](docs/standalone.md) and
  [XOOPS modules](docs/xoops.md) include installation and configuration examples.

### Changed

- Composer now requires `psr/clock` ^1.0 and `psr/simple-cache` ^3.0.
  PHP 8.2 and `ext-mbstring` remain the minimum platform requirements.
- Native and file cache keys now separate prefixes from keys. Both stores
  start cold after upgrading. File flush is scoped to one prefix. Native
  XOOPS flush still clears the entire store.
- File caching requires a private directory. On POSIX use mode `0700`
  and the PHP process owner. An empty APCu prefix now disables all access.
- Default paths that need a missing or empty installation root now throw
  `LogicException`. Independent storage and upload paths remain usable.
  Configuration file lookup skips empty root and storage paths.
- Custom `Path::use()` locators no longer configure the sanitizer implicitly.
  Pass `Path::storage('caches/htmlpurifier')` to `HtmlSanitizer::useCacheDirectory()`
  after setting the locator.
- Composer resolves `dev-master` as `2.0.x-dev`. The `1.x` branch receives
  maintenance fixes for the 1.x series.

### Fixed

- `Url::onSiteTarget()` honors an explicitly configured generator. Without one
  or `XOOPS_URL`, redirects remain local even after generating a request-based URL.

## [1.2.1] — 2026-12-15

### Changed

- XOOPS Helpers is now licensed under the [MIT License](LICENSE).

### Fixed

- **`Service\HtmlSanitizer`** uses in-memory definitions by default when `XOOPS_ROOT_PATH`
  is undefined. It skips the default `/xoops_data/caches/htmlpurifier` path while
  honoring custom storage configured through `Path::use()`.
- **`Provider\XoopsCacheAdapter::flush()`** deletes only keys with the adapter's literal
  prefix on APCu. An empty prefix returns `false` and leaves the cache untouched. Sites
  sharing APCu need distinct, non-overlapping prefixes. The file backend now returns
  `false` on a failed scan or deletion and continues after individual deletion failures,
  even with a throwing warning handler. A failed write logs a generic message if
  its temporary file cannot be removed. Native XOOPS clearing is unchanged.
- **`Utility\Str::limitHtml()` and `limitHtmlWords()`** exclude scripts and styles,
  count textarea and foreign CDATA text, and recognize semicolonless numeric
  and legacy named references. Closing a parent also closes its children.
  A trailing slash leaves non-void HTML elements open. The plain-text fallback
  uses the same word boundaries and reference decoding. Long comments no longer
  hide following text. A failed scan throws `UnexpectedValueException` with the
  PCRE error code to prevent a partial result from appearing complete.
- **`Utility\Filesystem`** checks containment on the exact path returned by
  `resolveFileWithin()` and `resolveDirWithin()`. When `copyDirectory()` creates
  parents above the destination root, it now checks their identities after each
  `onFile` callback before writing the next entry.

### Deprecated

- **`Provider\DefaultPathLocator`** emits `E_USER_DEPRECATED` once when a path needs
  an undefined `XOOPS_ROOT_PATH`. The 1.x return values are unchanged. Configure
  a locator with `Path::use()` before upgrading to 2.0, which will throw in this case.

## [1.2.0] — 2026-12-12

### Added

- **Cache lookup in one read** — `Contracts\CacheLookupInterface::lookup()` returns
  `['found' => bool, 'value' => mixed]`, so a stored `null` or `false` is told apart from a
  miss in one read by `Provider\ArrayCache` and the base `Provider\XoopsCacheAdapter`.
  Subclasses overriding `has()` can require multiple reads.
  `Service\Cache::remember()` uses `lookup()` when the configured adapter implements it.
  Adapters that implement only `CacheInterface` work as before. `XoopsCacheAdapter` thus
  gains a public `lookup(string $key): array` method, which matters to subclasses: one that
  already declares an incompatible `lookup()` no longer loads. A subclass answers through
  its own `get()` and `has()`: with the inherited `has()` it cannot tell a stored `null`
  from a miss, while one that overrides `has()` can, through that method.
- **`Utility\Filesystem::copyDirectory()` options** — an optional third argument: `links`
  (`'copy'`, the default, or `'fail'`: a link or junction in the source fails the call
  before anything is written, and each file is written with `putAtomic()`), `skip` (a
  callback that leaves entries out), `fileMode`, `dirMode` and `onFile` (a callback after
  each written file). An unknown key, or a `null` `links` or `dirMode`, throws
  `InvalidArgumentException`. With `'fail'` a link in a folder that the source path names
  is refused too, also after a `..`. On POSIX (Windows ignores the mode), a created
  directory gets `dirMode` less the umask and, where `umask()` is available, less the umask
  in force when the copy began too, so a callback that loosens the umask widens none.
  Where `umask()` is available, a `dirMode` that so withholds owner write or search
  (`0555`, or any mode under a umask of `0200`) is set once that directory's entries are
  copied; a directory whose mode cannot be set fails the copy. A directory another process
  creates meanwhile keeps its own mode, and so does one put in place of a created directory
  during the copy (which then fails). A created directory keeps a setgid bit inherited from
  its parent. After each `onFile` call, the copy checks the enclosing folders up to
  the destination root before writing the next entry. It detects replacements by
  device and inode or a link. On Windows, a directory link whose target is inside
  the source is refused also when `skip` leaves that folder out.
- **`Utility\Filesystem::moveDirectory()` options** — an optional third argument with
  `fileMode` and `dirMode`. A move always refuses links, whatever `links` says; `skip` and
  `onFile` throw `InvalidArgumentException`.
- **`Utility\Filesystem::putAtomic()`** replaces a file with a string or the rest of a
  readable stream: the content is staged beside the destination (on POSIX in a new
  owner-only folder, so no other user can open it before it is published) and renamed into place, and
  an existing regular file's permission bits (`mode & 0777`) are kept by default.
  Replacement does not copy the original owner or ACL. The parent directory must
  stay in place during the read or staged data may be left behind. Its folder path is
  followed one name at a time: a `..` returns to the folder before it, a link in any folder
  the path names is refused, a file on the way is no folder, and a Windows share or drive
  that cannot be found gives `false`. The file is renamed to that folder's absolute path, so
  a working-directory change while a stream is read does not move it. A failed file
  operation gives `false`, not a warning; a warning from the caller's stream still reaches
  the caller's error handler. A stream is read until it reports its end, so a transfer that a
  closed or reset connection cut short can be published with only the bytes that arrived:
  check the length or a hash of network input.
- **`Utility\Filesystem::replace()`** renames a file over another, and returns `false` when
  `stat()` reports the source and the destination folder on different devices, where PHP's
  `rename()` would copy and delete. Known limits: two bind mounts of one filesystem report
  the same device, so `rename()` can still copy and delete between them, and a source that
  is a symlink is checked through its target while `rename()` moves the link itself. Pass a
  regular file.
- **`Utility\Filesystem::isWithin()`, `resolveFileWithin()` and `resolveDirWithin()`** check
  that a path is the root or below it, and resolve an existing file (optionally limited to a
  list of extensions) or directory there (`resolveDirWithin($root, '')` gives the root).
  `..` segments, NUL bytes, stream wrappers and links that lead outside the root are refused,
  and so is a root that cannot be resolved (outside an `open_basedir` limit), without a
  warning, and a path that goes on below an existing file. Names are compared as
  `realpath()` spells them, case included, so a case-variant sibling in a case-sensitive
  Windows folder is outside; `zip()` and `unzip()` now compare the same way.
- **`Utility\Filesystem::directorySize()`** sums the sizes of the regular files below a
  directory. It returns `false` for a directory that is itself a link, also when a trailing
  `.` follows the link, for a path with a `..` segment in which any folder is a link, for a
  file whose size cannot be read, and for an entry whose metadata cannot be read. An
  `open_basedir` root, whose parent cannot be read, is measured when named by its canonical
  path.
- **`Utility\HtmlBuilder::escape()`** takes `$html5` (default `false`) for the HTML5 entity
  table, so `'` becomes `&apos;`. **`HtmlBuilder::escapeOnce()`** escapes without encoding
  existing entities a second time.
- **`Utility\Str::limitBytes()`** cuts to a byte length that includes the ending, never inside
  a UTF-8 sequence. **`Str::limitHtml()`** and **`Str::limitHtmlWords()`** truncate HTML to a
  number of visible characters or words and keep the tags balanced. Comments and
  declarations such as a doctype count for nothing (one never closed runs to the end, as in
  HTML), a character reference counts as the text an HTML parser reads (`&#128;` is one
  euro sign; one standing for whitespace, `&#13;` too, separates words), every HTML block
  element ends a word, and invalid UTF-8 is replaced first.
  **`Str::escapeCsvCell()`** neutralizes a spreadsheet formula: it puts `'` before a cell
  that starts with a tab, CR or LF, or whose first character after any leading ASCII
  whitespace is `=`, `+`, `-` or `@`. A negative number such as `-1.5` is left as it is.
  **`Str::isHttpUrl()`** accepts only `http` and `https` URLs.
- **`Utility\Str::isUrl()`** takes an optional list of allowed schemes, **`Str::isIp()`**
  optional `FILTER_FLAG_*` flags (for example `FILTER_FLAG_NO_PRIV_RANGE`), and
  **`Str::mask()`** an optional `$maskLength` for a fixed-length mask that also covers an
  index at or past the end. Calls without the new arguments behave as before.
- **`Utility\Data::toCsv()`** writes rows as CSV text with RFC 4180 quoting. Rows end in
  `\n`, not RFC 4180's `\r\n`, and a row that is one empty cell is written as an empty line,
  which a CSV reader takes as a blank line. `Data::CSV_ESCAPE_FORMULAS`
  passes every cell through `Str::escapeCsvCell()`, and `Data::CSV_BOM` starts the text with
  a UTF-8 byte-order mark. Each row's length is checked as it is written (in memory up to
  2 MB, then in a temporary file), so a row that cannot be written in full (a full disk, no
  usable temporary folder), or text that cannot be read back in full, throws
  `RuntimeException` instead of giving a truncated text.
- **`Utility\Data::toQueryString()`** takes the pair separator (default `&`).
- **`Service\Path::resolveLocalizedFile()`** returns the real path of
  `<baseDir>/<language>/<file>`, else of the fallback language's file, else `null`. A
  language that is not a plain ASCII folder name and a link that leads outside the base
  folder are refused.
- **`Service\Url::isLocalPath()` and `localPath()`** check or choose a local path, with a
  local fallback. **`Url::navigationTarget()`** accepts any HTTP(S) URL, on this site or not,
  or a local path; it does not check the site. **`Url::onSiteTarget()`** is for a redirect
  that must stay on this site: it accepts a local path, or an absolute URL that is
  `XOOPS_URL` or lies under it. A target whose path holds an encoded slash or backslash
  (`%2f` or `%5c`, in any case), or that starts or ends with a space, gives the fallback. Any other local path is not checked
  against `XOOPS_URL`'s folder: with `XOOPS_URL` `https://example.org/shop`, `/news` is
  accepted, while `https://example.org/news` gives the fallback. **`Url::share()`** builds
  the share link of a social network, or a `mailto:` link, for an HTTP(S) URL.
- **`Utility\Pagination`** — pagination arithmetic without output: page count, current page,
  offset, row range, previous and next, and a band of page numbers (`pages()`), from a page
  number or from an offset (`Pagination::fromOffset()`).
- **`Integration\XoopsCollection::fromHandler()`** takes `$idAsKey` to key the collection by
  object id.

### Changed

- **`Provider\ArrayCache` and `Provider\XoopsCacheAdapter`** — `many()` returns a stored
  `null` instead of the default, and `XoopsCacheAdapter::has()` reports it as present
  (`ArrayCache::has()` already did). `set()` with a negative TTL deletes the entry, and a
  deadline past `PHP_INT_MAX` is capped. In `ArrayCache` and on the adapter's file fallback
  an entry expires at its deadline second; the native XOOPS cache and APCu keep their own
  expiry, and the native file engine still returns an entry during that second. On the file
  fallback, `set()` returns `false` when the cache directory cannot be created, a read
  leaves an expired entry on disk, and an entry without a valid expiry time is a miss.
- **`Utility\Filesystem::readJson()`** returns `[]` for `{}` and decodes objects with numeric
  keys. A top-level list or scalar still gives `null`. It reads only a path that `is_file()`
  reports as a readable regular file: a stream path without file metadata, such as `php://`
  or `http://`, now gives `null`, also under an error handler that throws, while a
  `file://` path to a regular file is still read.
- **`Utility\Filesystem::putJson()`** writes through `putAtomic()`, so a reader never sees a
  half-written file. It refuses a stream-wrapper path and a path whose folders run through a
  link (an ordinary `..` works, as in 1.1.4), and it replaces the name instead of writing
  through it: a symlink at the destination
  becomes a file, and other hard links to the old file keep the old content. The process
  must now be able to create entries in the file's folder: where it can write only the
  existing file, `putJson()` returns `false` and the file is unchanged. As with
  `putAtomic()`, replacement does not copy the original owner or ACL.
- **`Utility\Filesystem::copyDirectory()`** also refuses a destination that is an ancestor of
  the source (`false`, nothing written).
- **`Utility\Filesystem::moveDirectory()`** refuses overlapping source and destination trees,
  and a source path with a `..` segment, even one that leads to an ordinary folder. Its copy
  replaces an existing destination file by rename, so other hard links to that file keep the
  old content.
- **`Utility\Filesystem::secureDir()`** fails when a link holds the guard's name, and writes a
  new guard in full before it appears under its name (on POSIX, in a folder whose name ends
  in `\`, not its namesake without it). An existing guard file is kept, as before.
  If `link()` is unavailable or fails, a rename after a final absence check can
  replace a guard another process publishes between the check and the rename.
- **`Utility\Filesystem::mkdir()`** returns `true` when another process created the directory
  first. Both `mkdir()` and `secureDir()` handle native directory creation warnings
  locally, including when the caller's error handler would throw.
- **`Utility\HtmlBuilder::attributes()`** skips entries with an integer key, and an attribute
  name with a trailing newline is no longer accepted. **`HtmlBuilder::tag()`** uses the same
  name check: a tag name with a trailing newline now gives a `div`.
- **`Utility\Str::isHexColor()`** no longer accepts a trailing newline.
- **`Utility\Str::random()`** draws every character evenly from letters and digits. The
  characters `A` and `z` were twice as likely as the others. A negative length gives `''`;
  it could give up to three characters.
- **`Integration\XoopsCollection::fromHandler()`** throws `InvalidArgumentException` for a
  handler without `getObjects()`. It returned an empty collection. It always passes
  `$idAsKey` (default `false`) to `getObjects()` as the second argument, which overrides a
  handler's own default for that parameter, and accepts a handler whose `getObjects()` is
  reached through `__call()`.

### Fixed

- **`Utility\Number::currency()`** keeps the currency when `intl` is not loaded or the
  formatter fails: `currency(12.5, 'EUR')` gives `EUR 12.50` instead of `12.50`. A code that
  is not three letters is left out of the result.
- **`Integration\XoopsCollection::toArray()`** keeps the keys, scalar values and `null`
  entries of a collection. It turned each scalar into a one-element array and `null` into
  `[]`. Objects are exported as before, and an object's export method may now return
  something other than an array, which is kept (it raised a `TypeError`).
- **`Utility\Filesystem::moveDirectory()`** refuses a source path that runs through a link or
  junction and a source tree that holds a link to a file, and checks the whole source before
  it copies anything.
- **`Service\Cache::remember()`** with a subclass of `Provider\XoopsCacheAdapter` asks the
  subclass's `has()` first and reads the value only when it reports a hit; the adapter's
  `many()` asks the same way for each key. A `null` value is checked with `has()` once
  more, so an entry that expires between the calls is a miss. Upgrade note: a subclass that
  overrides `has()` now receives a `has()` call and, on a hit, a `get()` call (and for a
  `null` value a second `has()` call), where 1.1.4 called `get()` first. Its `has()` should not read the value through `get()`, or repeated reads must be
  safe. A subclass that overrides only `get()` is read once, as in 1.1.4.
- **`Utility\Filesystem::moveDirectory()`** refuses a destination path that runs through a link
  or junction, and so does `copyDirectory()` with `links => 'fail'`. With a `skip` callback,
  `links => 'fail'` checks only the entries the callback keeps.

## [1.1.4] — 2026-11-21

### Fixed

- **`Filesystem::mimeType()`** no longer calls `finfo_close()`, which raises a deprecation
  notice on PHP 8.5 and later. The call had no effect: the `finfo` object is freed when it
  goes out of scope.

## [1.1.3] — 2026-11-20

### Fixed

- **NUL bytes in paths, query strings and variable names** — PHP 8.6 throws a `ValueError`
  from every function that takes a path, from `parse_str()` and from `getenv()` when the
  argument holds a NUL byte; `fopen()`, `mkdir()`, `rename()`, `realpath()` and
  `ZipArchive::open()` already did. The helpers now report such input as the failure
  they document instead of letting the error through, on every PHP version:
  - `Utility\Filesystem`: every method returns its failure value (`false`, `null` for
    `readJson()` and `mimeType()`, `''` for `extension()`) for a path with a NUL byte, so
    `isImage()` is `false` for one whatever its extension. `delete()` returns `true` as
    for any path that does not exist.
  - `Utility\Data::fromQueryString()` returns an empty array for a string with a raw NUL
    byte. Up to PHP 8.5 it returned the pairs before the NUL, the last one cut off. An
    encoded `%00` is still decoded.
  - `Utility\Environment::get()` returns the default for such a name, so `has()` is
    `false` and `require()` throws its `RuntimeException`.
  - `Service\Path::languageFile()` and the file fallback of `Service\Config` treat such a
    name as a missing file.

## [1.1.2] — 2026-11-15

### Fixed

- **`Provider\XoopsCacheAdapter::get()`** — on the native XOOPS cache with the core file
  engine (the default), every read was a miss, so `Cache::remember()` recomputed its value
  on each call. The adapter stored an array marked `'__xmf_hit' => true` and accepted only
  that exact `true`, but the file engine runs `stripslashes()` over every element of a
  cached array, so the marker came back as `'1'`. The same pass turns every scalar inside
  an array into a string and strips backslashes. Values are now stored as a single base64
  string, which every engine returns unchanged, so types and backslashes survive. It is
  unserialized without classes, as the file engine and the adapter's file fallback already
  did, so an object comes back as `__PHP_Incomplete_Class` on every native engine; on the
  `apc` and `memcache` engines objects used to round-trip. Cache scalars and arrays. An
  entry that `unserialize()` warns about is a miss, even when it still returns a value.
  Entries written by 1.1.1 and earlier read as a miss once and are then rewritten.

## [1.1.1] — 2026-11-14

### Fixed

- **`Provider\XoopsCacheAdapter::flush()`** — called `XoopsCache::clear()` statically,
  but `clear()` is an instance method in XOOPS 2.5 and 2.7, so `flush()` threw `Error`
  whenever the native XOOPS cache was in use (`get`, `set` and `forget` were unaffected).
  It now calls `XoopsCache::getInstance()->clear()`. As on the APCu branch, `flush()`
  clears the whole backing store, not only this adapter's keys. One core limitation: in
  XOOPS 2.5 the file cache engine's `clear()` rebuilds each file name with the extension
  twice, deletes nothing and still reports success, so there `flush()` returns `true`
  and the entries stay. XOOPS 2.7 fixed that engine. PHPStan now checks the adapter
  against a `XoopsCache` test double with the core's static/instance split.

## [1.1.0] — 2026-11-02

### Security

- **`Utility\Filesystem::unzip()`** — a member overwriting an existing file in the
  destination wrote through it in place, so a hard link to a file outside the destination
  changed that file too, and an existing FIFO passed the member's bytes to its reader. An
  existing non-directory output entry that is not a plain file with exactly one name now refuses the
  whole archive (`false`, nothing written), as `copyDirectory()` already did for hard
  links. A Windows junction whose target is gone, which PHP reports as neither a link
  nor an existing path, is refused the same way instead of being taken for a missing
  directory. (CWE-59) On Windows, members whose names differ only in separator or case
  (`a/b.txt`, `a\b.txt`, `A/B.TXT`) write one file, so the later replaced the earlier;
  such an archive is now refused like one with a repeated name.
- **`Utility\Filesystem::deleteDirectory()`** — a linked root (symlink or junction) was
  followed, so `deleteDirectory('/x/link')` emptied the link's target. It now returns
  `false` for a linked root, as `moveDirectory()` already did, and for a path ending in
  `.` or `..` or a filesystem root. The root check also covers `moveDirectory()`, which
  accepted `/` (or `C:\`) while the working directory was that root, and both now return
  `false` instead of throwing `ValueError` on a path with a NUL byte. (CWE-59)
- **`Utility\Filesystem::deleteDirectory()`, `delete()`** — a Windows junction or
  directory symlink was not removed: `deleteDirectory()` returned `false` on a tree
  holding one, and `delete()` could not remove one (for a junction whose target is gone it
  even returned `true` and left it). Both now remove the link itself, dangling or not, and
  leave its target alone; `delete()` refuses a path ending in `.` or `..`, which names a
  real directory.
- **`Utility\Filesystem::deleteDirectory()`** — documented that its no-follow check on
  links inside the tree precedes each delete, so a tree an untrusted party can change
  concurrently must not be deleted with it: a directory replaced by a link in between is
  deleted through. PHP offers no descriptor-relative delete that would close the window.
  (CWE-367)
- **`Utility\Filesystem::unzip()`** — member names were checked, but not what already sat
  in the destination: a directory link (`sub` → `/etc`) carried `sub/passwd` outside it,
  and a dangling file link created its target. Every existing component of each output
  path must now be a non-link that resolves inside the destination, or `unzip()` returns
  `false` before writing anything. The path checked is the path ext/zip writes, so members
  with a directory ending in `.` (extracted with that prefix dropped) and, on Windows,
  members containing `:` are refused, and on POSIX a backslash stays part of the name, in
  members and in the destination alike. The check precedes extraction, so extract into a
  directory no untrusted party can change concurrently. (CWE-59)
- **`Utility\Filesystem::unzip()`** — a small archive could expand without limit. A new
  third parameter `$maxBytes` (default `Filesystem::UNZIP_MAX_BYTES`, 1 GiB; `null` for
  no limit) caps the total size the members decompress to. Every member is decompressed
  and counted before extraction, since libzip does not check a header that understates
  the size, so a larger archive is refused before anything is written. The archive is
  decompressed twice when a limit is set. Archives with a repeated member name are
  refused too, since extraction opens members by name and would write the first one
  again for each repeat. (CWE-409)
- **`Utility\Filesystem::copyDirectory()` / `moveDirectory()`** — a destination inside
  the source was copied into itself level after level, and a directory link pointing
  back up the tree was followed without end. A destination that resolves to the source
  or below it (through `..` or a link too) is now refused before anything is created,
  and directory links are recreated as links with the same target instead of being
  descended into (if `symlink()` fails, the copy returns `false`). A link already in
  the destination is no longer written through: the copy returns `false`, unless it is
  the same directory link from an earlier copy. Windows junctions count as links here
  (PHP reports them as neither links nor directories); a junction in the source makes
  the copy return `false`. The copy now writes to the resolved destination, so a `..`
  after a link is followed as the check did, not applied lexically by `mkdir()`. Aliases
  no path check sees (bind mounts, a UNC path to a local folder) are caught by device and
  inode. The source tree's directories are collected first (a tree that contains itself
  further down is refused), and the copy is refused when the destination or one of its
  ancestors is a source directory (so `moveDirectory()` can no longer delete what it just
  "copied" onto itself), when a destination directory is any source directory, and when
  a source directory is one the copy created. An existing destination file with other
  names (a hard link) or that is a source file (a file bind mount) is refused rather than
  written through. The checks precede the writes, so do not copy from or into a tree an
  untrusted party can change concurrently. `moveDirectory()` refuses a source that is, or
  contains, a directory link, junction or dangling link, leaving it in place: a recreated
  link would keep its old target and point into the deleted source, and deleting a linked
  source would empty its target. (CWE-674)
- **`Utility\Filesystem::zip()`** — the containment check folded every backslash to a
  forward slash, so on POSIX a symlink inside the source tree pointing at a sibling such
  as `src\secret.txt` compared as `src/secret.txt` and the outside file was archived.
  Backslashes are now treated as separators (and case folded) only on Windows. On POSIX,
  files whose name contains a literal backslash are left out, since extracting on Windows
  would read it as a path separator. `zip()` also returns `false` when the source
  directory cannot be resolved.
- **`Provider\XoopsCacheAdapter`** — the file-cache fallback used when `XOOPS_VAR_PATH`
  is undefined lived in the shared `sys_get_temp_dir()/xmf_cache`, where another local
  account could pre-create the directory and plant entry symlinks that redirected cache
  writes. On POSIX it now uses `xmf_cache_<euid>` (mode 0700) and refuses a linked,
  foreign-owned or group/other-accessible directory; without ext-posix the file cache is disabled. Entries are
  written to an exclusively created temp file and renamed into place, so an existing
  symlink is replaced rather than written through. Entry names are now SHA-256 (was
  MD5) of the key, so every file-cache user sees a one-time cache miss.
- **`Integration\Smarty\AssetUrlPlugin`** — `<{asset_url}>` returned the URL unescaped,
  so a path holding `"` could break out of the `href`/`src` attribute it is used in. The
  output is now HTML-escaped (`&` becomes `&amp;`); `Url::asset()` still returns the raw
  URL. Drop any `|escape` added after `<{asset_url}>`, or the URL is escaped twice. (CWE-79)
- **`Utility\Filesystem::isWritableRecursive()`** — directory links (and Windows
  junctions) were followed, so a link to an ancestor recursed until the path grew too
  long and a link graph multiplied the work. A directory link is now checked as an
  entry and not descended into. The path is resolved first, so like `copyDirectory()`
  it takes local paths only: a `file://` URL now returns `false`. (CWE-400)
- **Test suite** — the bootstrap now allocates a fresh private test root per run
  instead of the fixed `sys_get_temp_dir()/xoops_test`; filesystem and language-file
  fixtures live under it, and fixture setup fails loudly.

## [1.0.0] — 2026-07-22

First stable release. No breaking changes since 1.0.0 Beta2.

### Added

- **`Service\HtmlSanitizer`** — shared HTMLPurifier front-end replacing the per-module
  copy-paste that either disabled the definition cache (`Cache.DefinitionImpl => null`,
  forcing a ~40–60 ms HTML-definition rebuild on every request) or let the default
  serializer attempt writes inside `vendor/`. Definitions are serialized once into a
  writable directory resolved via `Path::storage('caches/htmlpurifier')` and load in
  ~1 ms afterwards; purifier instances are memoized per configuration for the rest of
  the request. `ezyang/htmlpurifier` is an optional dependency — when it is absent
  `purify()` and `purifier()` return `null` instead of throwing, so callers can fall
  back to their own sanitizer.

### Fixed

- **`Utility\Benchmark::average()`** — now throws `InvalidArgumentException` when
  `$iterations` is less than 1. Previously the averaging divided by zero and
  `min()`/`max()` on the empty sample array raised a `ValueError` on PHP 8.
- **`Utility\Filesystem::zip()`** — strips any trailing separator from the resolved base
  path, so a root base (`/` or `C:\`) no longer builds a doubled separator that skipped
  every file and produced an empty archive. Entries resolving outside the base directory
  (for example via an escaping symlink) are now skipped rather than added, and the prefix
  comparison normalises separators to forward slashes so a mixed-separator path on
  Windows cannot defeat the check.

## [1.0.0 Beta2] — 2026-06-16

### Added

- `Filesystem::copy()`, `Filesystem::delete()`, `Filesystem::move()`, `Filesystem::rename()` — single-file
  operations complementing the existing directory-level `copyDirectory()`/`deleteDirectory()`/`moveDirectory()`.
  `copy()`/`move()` create the destination directory when missing; `move()` falls back to copy-then-delete when
  `rename()` cannot cross filesystems; `delete()` treats an absent path as success and refuses real directories.
- `Filesystem::secureDir()` — creates a directory and writes an anti-listing `index.html` guard (the
  `history.go(-1)` redirect XOOPS modules otherwise write by hand after each `mkdir`).
- `Url::upload()` and `Url::moduleUpload()` — generate URLs under the uploads root, honoring the
  independently-configurable `XOOPS_UPLOAD_URL` (falling back to a site-rooted `uploads/` path only when it is
  undefined). `UrlGeneratorInterface` gains the matching `upload()` / `moduleUpload()` contract methods.
- `Path::moduleUpload()` — filesystem-path counterpart resolving a module's uploads subfolder under
  `XOOPS_UPLOAD_PATH`.
- Tests: `DefaultPathLocatorTest`, `DefaultUrlGeneratorTest`, and new cases in `FilesystemTest`, `UrlTest`,
  and `PathTest` covering the above.
- `HtmlBuilder::text(string $value): string` — semantic wrapper over `escape()` for inserting
  user-supplied plain text into tag bodies. Makes content escaping visible at the call site and
  distinguishes it from trusted HTML blocks passed directly to `tag()`.
- `Path::languageFile(string $dirname, string $language, string $file): string` — resolves the
  full path to a module language file, falling back to `english/` when the requested locale is
  absent, mirroring the pattern used throughout XOOPS Core.
- Mermaid architecture and ecosystem diagrams (`architecture.mermaid`, `ecosystem.mermaid`),
  replacing the ASCII diagram previously embedded in `TUTORIAL.md`.
- Direct test coverage for eleven previously untested classes:
  `Filesystem`, `Environment`, `Encoding`, `Retry`, `ThrowHelper`, `Transform`, `Tap`,
  `Stringable`, `AssetUrlPlugin`, `CssClassesPlugin`, and `FormatNumberPlugin`.
- Seven new tests in `HtmlBuilderTest` covering `text()`, its equivalence to `escape()`, XSS
  payloads, and the full `tag(…, HtmlBuilder::text($input))` integration pattern.
- Four new tests in `PathTest` covering `languageFile()`: primary found, English fallback,
  neither found (returns primary path), and English-language short-circuit.

### Changed

- `README.md` rewritten: `HtmlBuilder` example promoted to first position, security contract
  clarified (attributes auto-escaped; content is caller responsibility), Quick Start updated with
  `text()` and `languageFile()` examples, XMF 1.x migration decision tree added, optional
  `functions.php` bootstrap convention documented.
- `TUTORIAL.md` rewritten: new "Security by Design" section added before the TOC; all tag-body
  examples updated to use `HtmlBuilder::text()` for user-supplied strings; XMF 1.x migration
  section with three before/after diffs added; "Other Helpers" appendix covering `Value`, `Data`,
  `Transform`, `Tap`, and `Path::languageFile()` added; Mermaid ecosystem diagram replaces ASCII.
- `HtmlBuilder::tag()` `$content` parameter docblock tightened: now explicitly states content is
  not auto-escaped, directs callers to `text()` for user strings, and notes that trusted HTML
  should be passed directly to avoid double-escaping.
- `HtmlBuilder::escape()` docblock updated to point to `text()` as the preferred method for
  tag-body content contexts.
- `AssetUrlPlugin` `secure` parameter test coverage extended to cover `'yes'` (unrecognised →
  falls back to `false`) and `'1'` (recognised truthy → `true`), pinning the `filter_var`
  fallback behaviour as a specification.

### Fixed

- `DefaultPathLocator` now always emits forward slashes. It previously joined with `DIRECTORY_SEPARATOR`,
  producing backslashes on Windows that could not be compared against XOOPS's forward-slash path constants;
  paths are now normalized to `/` (which PHP accepts on every platform), so the `Path::*` helpers are safe for
  building path *string* values, not only for file I/O.
- `Filesystem::secureDir()` now returns `false` when the `index.html` guard cannot be written, instead of
  silently reporting success.
- `DefaultUrlGenerator` HTTPS forcing now preserves the query string and fragment (it previously rebuilt the
  URL from host/port/path only, discarding `?…`/`#…`).
- `Stringable::when()` now applies its callback on a *truthy* condition (matching its docblock). It previously
  used `Value::filled()`, which treats boolean `false` as "filled" and wrongly ran the callback for
  `when(false, …)`.
- `Filesystem::readChunked()` no longer emits a trailing empty chunk to the callback at end-of-file.
- `Filesystem::readJson()` returns `null` for a bare JSON list (e.g. `[1,2,3]`), honoring its
  `array<string, mixed>` object contract.
- Resolved 5 PHPStan 2.x findings surfaced once the analyser resolved to 2.x in CI: corrected
  `XoopsCollection::fromHandler()`'s `@param` to `object` (it duck-types via `method_exists`), relaxed the
  by-reference `array` phpdoc on `Arr::set()`/`Arr::forget()` (and the `arr_set()` wrapper), dropped a
  redundant `is_array()` in `Arr::collapse()`, and made `Collection` consume the `Tappable` trait (removing a
  duplicated `tap()` and the "trait used zero times" report). Pinned `phpstan/phpstan` to `^2.0` so local and
  CI analyse with the same major (the prior `^1.0 || ^2.0` + uncommitted lock let them drift).
- Resolved a fatal inheritance conflict in `XoopsCollection`.
- Hardened `Optional` so non-object method calls return `null` instead of throwing.
- Corrected `Arr::isAssoc([])` to return `false`.
- Added integration coverage for XOOPS collection helpers.
- `TUTORIAL.md` section 8 previously showed `$message` passed raw into `HtmlBuilder::tag()` then
  claimed escaping was automatic — corrected to `HtmlBuilder::text($message)` with accurate prose
  distinguishing attribute escaping (automatic) from content escaping (explicit).

### Infrastructure

- Added PHPStan configuration and XOOPS stubs for static analysis.
- Added repository health files, issue forms, PR template, and dependency/security workflows.
