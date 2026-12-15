# XOOPS Helpers: The Developer's Toolkit

For plain PHP, Laravel or Symfony, start with [standalone use](standalone.md).
For existing sites, check the [2.0 upgrade guide](../UPGRADE-2.0.md).
These fragments assume the XOOPS bootstrap has run and the surrounding module supplies the data.

## Module links, paths and HTML

Every XOOPS module developer knows the drill. You need a URL to a module page:

```php
// kernel/notification.php:741
$tags['X_MODULE_URL'] = XOOPS_URL . '/modules/' . $module->getVar('dirname') . '/';
```

You need a file path with a language fallback:

```php
// kernel/block.php:602-608
if (file_exists(XOOPS_ROOT_PATH . '/modules/' . $this->getVar('dirname') . '/language/' . $GLOBALS['xoopsConfig']['language'] . '/blocks.php')) {
    include_once XOOPS_ROOT_PATH . '/modules/' . $this->getVar('dirname') . '/language/' . $GLOBALS['xoopsConfig']['language'] . '/blocks.php';
} elseif (file_exists(XOOPS_ROOT_PATH . '/modules/' . $this->getVar('dirname') . '/language/english/blocks.php')) {
    include_once XOOPS_ROOT_PATH . '/modules/' . $this->getVar('dirname') . '/language/english/blocks.php';
}
```

You need to safely output a user-provided value in an HTML attribute:

```php
// banners.php:204
$site = htmlspecialchars($xoopsConfig['sitename'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
$image = htmlspecialchars($imageurl, ENT_QUOTES | ENT_HTML5, 'UTF-8');
$link = htmlspecialchars($clickurl, ENT_QUOTES | ENT_HTML5, 'UTF-8');
```

With the host settings in place, use the corresponding facades and utilities.

```php
use Xoops\Helpers\Service\Url;
use Xoops\Helpers\Service\Path;
use Xoops\Helpers\Utility\HtmlBuilder;

$url  = Url::module($module->getVar('dirname'));
$path = Path::module($dirname, 'language/' . $language . '/blocks.php');
$html = HtmlBuilder::attributes(['data-name' => $sitename, 'href' => $clickurl]);
```

---

## Security by Design

Use `HtmlBuilder::attributes()` for attribute values and `HtmlBuilder::text()`
for plain text inside a tag. The content argument to `tag()` accepts trusted HTML.
Choose tag and attribute names in application code. Escaping a URL does not
validate its destination. Use `Url::onSiteTarget()` for same-site return links.

**Old way — unsafe attribute output, nothing to stop you forgetting:**

```php
// One forgotten htmlspecialchars call on an attribute = stored XSS
$button = "<button data-name='" . $userInput . "' data-url='" . $clickUrl . "'>";
```

**New way — attribute escaping is automatic, content escaping is explicit:**

```php
// Attribute values are escaped automatically
use Xoops\Helpers\Utility\HtmlBuilder;

$button = '<button ' . HtmlBuilder::attributes([
    'data-name' => $userInput,
    'data-url'  => $clickUrl,
]) . '>';

// Tag content: call text() for user-supplied strings — escaping is visible at the call site
echo HtmlBuilder::tag(
    'div',
    ['class' => 'alert alert-info'],
    HtmlBuilder::text($userMessage)     // <-- your responsibility, made explicit
);

// Tag content: pass trusted HTML directly — text() would double-escape rendered markup
echo HtmlBuilder::tag('div', ['class' => 'content'], $renderedHtmlBlock);
```

---

## Table of Contents

0. [Security by Design](#security-by-design)
1. [Installation](#1-installation)
2. [URL Generation](#2-url-generation) · [Tier 2](#architecture-at-a-glance)
3. [Path Resolution](#3-path-resolution) · [Tier 2](#architecture-at-a-glance)
4. [Configuration](#4-configuration) · [Tier 2](#architecture-at-a-glance)
5. [Array Superpowers](#5-array-superpowers) · [Tier 0](#architecture-at-a-glance)
6. [String Utilities](#6-string-utilities) · [Tier 0](#architecture-at-a-glance)
7. [Number Formatting](#7-number-formatting) · [Tier 0](#architecture-at-a-glance)
8. [HTML Builder](#8-html-builder) · [Tier 0](#architecture-at-a-glance)
9. [Collections](#9-collections) · [Tier 0](#architecture-at-a-glance)
10. [Pipeline](#10-pipeline) · [Tier 0](#architecture-at-a-glance)
11. [Fluent Strings](#11-fluent-strings) · [Tier 0](#architecture-at-a-glance)
12. [Date Utilities](#12-date-utilities) · [Tier 0](#architecture-at-a-glance)
13. [File Operations](#13-file-operations) · [Tier 0](#architecture-at-a-glance)
14. [Caching](#14-caching) · [Tier 2](#architecture-at-a-glance) / [Tier 3](#architecture-at-a-glance)
15. [Error Recovery](#15-error-recovery) · [Tier 0](#architecture-at-a-glance)
16. [Environment Detection](#16-environment-detection) · [Tier 0](#architecture-at-a-glance)
17. [Smarty Template Plugins](#17-smarty-template-plugins) · [Tier 4](#architecture-at-a-glance)
18. [Benchmarking](#18-benchmarking) · [Tier 0](#architecture-at-a-glance)
19. [Testing](#19-testing)

---

## 1. Installation

Use the site's Composer project and check [dependency compatibility](../UPGRADE-2.0.md#before-updating)
before changing the lockfile. Use a test project with PHP 8.2+ and `ext-mbstring`.
Until RC1 appears on Packagist, run `composer require "xoops/helpers:2.0.x-dev"`
to test the latest `master`. Once available, install RC1 as follows.

```bash
composer require "xoops/helpers:2.0.0-RC1"
```

Composer loads the namespaced functions. Global wrappers are
[optional](../UPGRADE-2.0.md#functions). This example needs only Composer.

```php
use function Xoops\Helpers\{collect, str_slug};

$labels = collect(['Latest News', 'About Us'])->map(fn (string $s) => str_slug($s))->all();
// ['latest-news', 'about-us']
```

For `Path::base()` and `Path::module()`, bootstrap XOOPS first or register a
locator. Without a root these default paths throw `LogicException`.
See [host settings and overrides](xoops.md).

## Migrating from XMF 1.x

Helpers uses the `Xoops\Helpers` namespace and has no dependency on XMF.
Keep existing XMF services for module-specific work. When migrating from
direct native cache calls, switch readers and writers together. Helpers uses
[its own cache keys](../UPGRADE-2.0.md#cache-migration)
and `remember()` preserves a cached `false` value.

```php
use Xoops\Helpers\Service\Cache;

$moduleConfig = Cache::remember("{$dirname}_config", 3600, fn() => xoops_getModuleConfig($dirname));
```

To expose module preferences through `Config`, register the loader
before the first lookup. The module helper still owns database access.
When switching sources, [isolate or invalidate the old cache](xoops.md#switching-configuration-sources)
for `config.mymod` first. In a process that may hold old settings, call
`Config::reload('mymod')` once after registration and before the first read.

```php
use Xoops\Helpers\Service\Config;

$helper = \XoopsModules\Mymod\Helper::getInstance();
Config::registerLoader('mymod', static function () use ($helper): array {
    return [
        'items_per_page' => $helper->getConfig('items_per_page'),
        'show_tags' => $helper->getConfig('show_tags'),
    ];
});
$perPage = Config::get('mymod.items_per_page', 10);
```

Pass query parameters to `Url::module()` to have them encoded.

```php
// XMF 1.x — before (query string built by hand, no parameter encoding)
use Xoops\Helpers\Service\Url;

$helper  = \XoopsModules\Mymod\Helper::getInstance();
$baseUrl = $helper->url('article.php');
$pageUrl = $baseUrl . '?id=' . $id . '&cat=' . $cat . '&sort=' . $sort;

// XOOPS Helpers — after (parameters encoded automatically)
$pageUrl = Url::module('mymod', 'article.php', [
    'id'   => $id,
    'cat'  => $cat,
    'sort' => $sort,
]);
```

---

## 2. URL Generation

### The Old Way

Real code from the XOOPS Core and modules:

```php
// XoopsCore25/htdocs/kernel/module.php:225
$ret = '<a href="' . XOOPS_URL . '/modules/' . $this->getVar('dirname') . '/">'
     . $this->getVar('name') . '</a>';

// XoopsCore25/htdocs/include/comment_post.php:490  (116 characters of concatenation!)
$comment_tags['X_COMMENT_URL'] = XOOPS_URL . '/modules/' . $not_module->getVar('dirname')
    . '/' . $comment_url . '=' . $com_itemid . '&amp;com_id=' . $newcid
    . '&amp;com_rootid=' . $com_rootid . '&amp;com_mode=' . $com_mode
    . '&amp;com_order=' . $com_order . '#comment' . $newcid;

// yogurt module - config/paths.php:9-13
$paths = [
    'modPath'    => XOOPS_ROOT_PATH . '/modules/' . $moduleDirName,
    'modUrl'     => XOOPS_URL . '/modules/' . $moduleDirName,
    'uploadPath' => XOOPS_UPLOAD_PATH . '/' . $moduleDirName,
    'uploadUrl'  => XOOPS_UPLOAD_URL . '/' . $moduleDirName,
];

// XoopsCore25/htdocs/Frameworks/art/functions.admin.php:72
$adminmenu_text .= '<li><a href="' . XOOPS_URL . '/modules/system/admin.php?fct=preferences'
    . '&op=showmod&mod=' . $GLOBALS['xoopsModule']->getVar('mid') . '"><span>'
    . _PREFERENCES . '</span></a></li>';
```

**Problems:**
- `rtrim()` / `ltrim()` everywhere to handle trailing slashes
- Query string building by hand — no encoding, easy to miss `&`
- The same pattern repeated 25+ times across the XOOPS Core alone

### The New Way

```php
use Xoops\Helpers\Service\Url;

// Module page with query parameters
$commentUrl = Url::module($dirname, $comment_url, [
    'com_itemid' => $com_itemid,
    'com_id'     => $newcid,
    'com_rootid' => $com_rootid,
    'com_mode'   => $com_mode,
    'com_order'  => $com_order,
]);

// Static asset
$css = Url::asset('themes/starter/css/style.css');

// Theme resource
$logo = Url::theme('starter', 'images/logo.png');

// Admin preferences link
$prefsUrl = Url::to('modules/system/admin.php', [
    'fct' => 'preferences',
    'op'  => 'showmod',
    'mod' => $xoopsModule->getVar('mid'),
]);

// Redirect — clean and readable
redirect_header(Url::module($dirname, 'error.php'), 3, $e->getMessage());
```

**Lines saved per module:** 25-50 URL concatenations replaced with one-liners.

---

## 3. Path Resolution

### The Old Way

```php
// XoopsCore25/htdocs/kernel/block.php:602-608 — 7 path concatenations just to load a block
if (file_exists(XOOPS_ROOT_PATH . '/modules/' . $this->getVar('dirname') . '/blocks/' . $this->getVar('func_file'))) {
    if (file_exists(XOOPS_ROOT_PATH . '/modules/' . $this->getVar('dirname') . '/language/' . $GLOBALS['xoopsConfig']['language'] . '/blocks.php')) {
        include_once XOOPS_ROOT_PATH . '/modules/' . $this->getVar('dirname') . '/language/' . $GLOBALS['xoopsConfig']['language'] . '/blocks.php';
    } elseif (file_exists(XOOPS_ROOT_PATH . '/modules/' . $this->getVar('dirname') . '/language/english/blocks.php')) {
        include_once XOOPS_ROOT_PATH . '/modules/' . $this->getVar('dirname') . '/language/english/blocks.php';
    }
    include_once XOOPS_ROOT_PATH . '/modules/' . $this->getVar('dirname') . '/blocks/' . $this->getVar('func_file');
}

// XoopsCore25/htdocs/Frameworks/moduleclasses/moduleadmin/moduleadmin.php:573-581 — language file with 3 fallback paths
$file = XOOPS_ROOT_PATH . "/modules/{$module_dir}/language/{$language}/changelog.txt";
if (!is_file($file) && ('english' !== $language)) {
    $file = XOOPS_ROOT_PATH . "/modules/{$module_dir}/language/english/changelog.txt";
}
if (!is_readable($file)) {
    $file = XOOPS_ROOT_PATH . "/modules/{$module_dir}/docs/changelog.txt";
}

// XoopsCore25/htdocs/include/notification_functions.php:176-178
if (!is_dir($dir = XOOPS_ROOT_PATH . '/modules/' . $module->getVar('dirname') . '/language/' . $xoopsConfig['language'] . '/mail_template/')) {
    $dir = XOOPS_ROOT_PATH . '/modules/' . $module->getVar('dirname') . '/language/english/mail_template/';
}
```

**Problems:**
- The string `XOOPS_ROOT_PATH . '/modules/' . $this->getVar('dirname')` appears **7 times** in one code block
- Forward slash vs `DIRECTORY_SEPARATOR` inconsistency across the codebase
- Every developer re-invents path joining with different slash-trimming strategies

### The New Way

```php
use Xoops\Helpers\Service\Path;

// Resolve a known module file within its language directory, with English fallback.
$base = Path::module('news', 'language');
$language = $GLOBALS['xoopsConfig']['language'] ?? 'english';
$langFile = Path::resolveLocalizedFile($base, $language, 'blocks.php');
if ($langFile !== null) {
    include_once $langFile;
}

// Standard paths
Path::base();                      // XOOPS_ROOT_PATH
Path::storage();                   // XOOPS_VAR_PATH
Path::uploads();                   // XOOPS_UPLOAD_PATH
Path::modules('news');             // XOOPS_ROOT_PATH/modules/news
Path::themes('starter');           // XOOPS_ROOT_PATH/themes/starter
Path::module('news', 'language');  // XOOPS_ROOT_PATH/modules/news/language
Path::theme('starter', 'css');     // XOOPS_ROOT_PATH/themes/starter/css
```

Slashes, separators, trailing slashes — all handled automatically.

---

## 4. Configuration

### The Old Way

```php
// XoopsCore25/htdocs/include/common.php:222-243 — $GLOBALS['xoopsConfig'] 4 times in 20 lines
if (!empty($GLOBALS['xoopsConfig']['usercookie'])) {
    // ...
    xoops_setcookie($GLOBALS['xoopsConfig']['usercookie'], null, time() - 3600, '/', XOOPS_COOKIE_DOMAIN, 0, true);
    xoops_setcookie($GLOBALS['xoopsConfig']['usercookie'], null, time() - 3600);
}

// Inconsistent access patterns across the codebase:
$language = $GLOBALS['xoopsConfig']['language'];                                    // no empty check
$language = empty($GLOBALS['xoopsConfig']['language']) ? 'english' : $GLOBALS['xoopsConfig']['language'];  // with fallback

// XoopsCore25/htdocs/include/comment_view.php — $xoopsModuleConfig 8+ times
$commentsEnabled = XOOPS_COMMENT_APPROVENONE != $xoopsModuleConfig['com_rule'];
$canPost = !empty($xoopsModuleConfig['com_anonpost']) || is_object($xoopsUser);

// wggallery module — helper->getConfig() repeated per-line
$GLOBALS['xoopsTpl']->assign('panel_type', $helper->getConfig('panel_type'));
$GLOBALS['xoopsTpl']->assign('show_breadcrumbs', $helper->getConfig('show_breadcrumbs'));
$GLOBALS['xoopsTpl']->assign('displayButtonText', $helper->getConfig('displayButtonText'));
```

### The New Way

```php
use Xoops\Helpers\Service\Config;

// System config — just works, with safe defaults
$language = Config::get('system.language', 'english');
$debug    = Config::get('system.debug_mode');
$cookie   = Config::get('system.usercookie');

// Module config uses a loader, a supporting provider or a configuration file
$comRule  = Config::get('comments.com_rule');
$anonPost = Config::get('comments.com_anonpost');

// Bulk assign to template
foreach (['panel_type', 'show_breadcrumbs', 'displayButtonText'] as $key) {
    $xoopsTpl->assign($key, Config::get("wggallery.{$key}"));
}

// Check existence
$hasTemplate = Config::has('news.custom_template');

// Get all module config
$allConfig = Config::all('news');
```

`Config::reload($module)` clears the in-memory settings and attempts to delete
the shared entry before reading again. If deletion fails, the old settings
can return. [Verify the refresh and isolate the cache if needed](xoops.md#switching-configuration-sources).

---

## 5. Array Superpowers

### The Old Way

```php
// XMF-Final xmfblog module — admin/category.php:50-58
// Building lookup maps from handler results
$allCategories = $categoryRepo->findAll();
$categoryMap = [];
foreach ($allCategories as $cat) {
    $categoryMap[(int) $cat->getVar('category_id')] = [
        'name'      => (string) $cat->getVar('name'),
        'parent_id' => (int) $cat->getVar('parent_id'),
        'weight'    => (int) $cat->getVar('weight'),
    ];
}

// XoopsCore25/htdocs/include/findusers.php:289 — array_map + implode for SQL
$sql = 'SELECT u.* FROM ' . $this->db->prefix('users') . ' AS u'
    . ' LEFT JOIN ' . $this->db->prefix('groups_users_link') . ' AS g ON g.uid = u.uid'
    . ' WHERE g.groupid IN (' . implode(', ', array_map('intval', $groups)) . ')';

// Deep nested access with fallback — common in module settings
$value = isset($config['section']['subsection']['key'])
    ? $config['section']['subsection']['key']
    : 'default';
```

### The New Way

```php
use Xoops\Helpers\Utility\Arr;

// Deep nested access — one line
$value = Arr::get($config, 'section.subsection.key', 'default');

// Build option arrays from data
$names = Arr::pluck($users, 'uname', 'uid');
// => [1 => 'admin', 2 => 'john', 3 => 'jane']

// Filter, group, sort
$activeUsers = Arr::where($users, 'status', 'active');
$byRole      = Arr::groupBy($users, 'role');
Arr::sortBy($articles, 'date_created');

// Whitelist / blacklist keys
$safeData = Arr::only($formData, ['title', 'body', 'category_id']);
$public   = Arr::except($userData, ['password', 'email', 'ip']);

// Check multiple keys at once
if (Arr::has($formData, ['title', 'body', 'author_id'])) {
    // all required fields present
}

// Flatten nested config to dot notation (and back)
$flat   = Arr::dot($nestedConfig);   // ['db.host' => 'localhost', 'db.port' => 3306]
$nested = Arr::undot($flat);          // ['db' => ['host' => 'localhost', 'port' => 3306]]
```

---

## 6. String Utilities

### The Old Way

```php
// wgtransifex module — admin/resources.php:118-124  (manual slug, 4 lines)
$slug = \preg_replace('~[^\pL\d]+~u', '', $res_name);
$slug = iconv('utf-8', 'us-ascii//TRANSLIT', $slug);
$slug = \preg_replace('~[^-\w]+~', '', $slug);
$slug = strtolower($slug);

// XoopsCore25/htdocs/class/xoopsform/formselectuser.php:157 — URL building inside onclick
$searchUsers->setExtra(' onclick="openWithSelfMain(\''
    . XOOPS_URL . '/include/findusers.php?target=' . $name
    . '&amp;multiple=' . $multiple . '&amp;token=' . $token
    . '\', \'userselect\', 800, 600, null); return false;" ');

// XoopsCore25 — manual base64 URL encoding (Utility.php)
$encoded = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($input));
```

**4 lines for a slug. 6 concatenations for a URL in an onclick. 3 lines for base64url.**

### The New Way

```php
use Xoops\Helpers\Utility\Str;
use Xoops\Helpers\Utility\Encoding;

// Slug — one line, handles Unicode via intl extension
$slug = Str::slug('Willkommen bei XOOPS');  // => "willkommen-bei-xoops"

// Base64 URL encoding — for tokens, JWT, etc.
$token = Encoding::base64UrlEncode($data);
$data  = Encoding::base64UrlDecode($token);

// Validation — clear method names
Str::isEmail('user@example.com');   // true
Str::isUrl('https://xoops.org');    // true
Str::isIp('192.168.1.1');           // true
Str::isJson('{"valid": true}');     // true
Str::isHexColor('#FF5733');         // true

// Case conversion
Str::camel('module_config');   // "moduleConfig"
Str::snake('moduleConfig');    // "module_config"
Str::studly('module_config');  // "ModuleConfig"
Str::kebab('moduleConfig');    // "module-config"

// String inspection
Str::contains($body, ['spam', 'phishing'], ignoreCase: true);
Str::startsWith($path, '/admin/');
Str::endsWith($filename, ['.jpg', '.png', '.gif']);

// Truncate safely (UTF-8)
Str::limit($article->getVar('body'), 150);  // "First 150 chars..."

// Mask sensitive data
Str::mask('user@example.com', '*', 4, 7);  // "user*******e.com"

// Cryptographically secure random strings
$apiKey = Str::random(32);
```

---

## 7. Number Formatting

### The Old Way

There's no standard file size formatter in XOOPS Core. Every module that needs one writes its own:

```php
// Common pattern across XOOPS modules (10 lines per module)
function formatFileSize($bytes) {
    $units = ['B', 'KB', 'MB', 'GB'];
    for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
        $bytes /= 1024;
    }
    return round($bytes, 2) . ' ' . $units[$i];
}

// wgtimelines module — class/RatingsHandler.php:115
$ItemRating['avg_rate_value'] = number_format($current_rating / $count, 2);

// No ordinal formatting, no human-readable numbers, no locale-aware currency
```

### The New Way

```php
use Xoops\Helpers\Utility\Number;

// File sizes — one line
Number::fileSize(1572864);       // "1.50 MB"
Number::fileSize(2147483648);    // "2.00 GB"

// Human-readable large numbers
Number::forHumans(1500);         // "1.5K"
Number::forHumans(2300000);      // "2.3M"
Number::forHumans(1000000000);   // "1.0B"

// Ordinals (handles the 11th/12th/13th edge case correctly)
Number::ordinal(1);   // "1st"
Number::ordinal(2);   // "2nd"
Number::ordinal(3);   // "3rd"
Number::ordinal(11);  // "11th"
Number::ordinal(21);  // "21st"

// Locale-aware formatting (with intl extension)
Number::format(1234567, locale: 'de_DE');    // "1.234.567"
Number::percentage(75.5, 1, 'en_US');        // "75.5%"
Number::currency(99.99, 'EUR', 'de_DE');     // e.g. "99,99 €" with intl

// Clamp to range
Number::clamp($userInput, min: 1, max: 100);
```

---

## 8. HTML Builder

This is the one that prevents security bugs.

### The Old Way

```php
// XoopsCore25/htdocs/banners.php — htmlspecialchars repeated 5 times in one file
$site = htmlspecialchars($xoopsConfig['sitename'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
$image = htmlspecialchars($imageurl, ENT_QUOTES | ENT_HTML5, 'UTF-8');
$link = htmlspecialchars($clickurl, ENT_QUOTES | ENT_HTML5, 'UTF-8');

// XoopsCore25/htdocs/custom_blocks/example_welcome.php:39
$uname = htmlspecialchars($xoopsUser->getVar('uname', 'n'), ENT_QUOTES | ENT_HTML5, 'UTF-8');

// XoopsCore25/htdocs/class/xoopsform/renderer/XoopsFormRendererLegacy.php:176
// 235-character inline concatenation mixing URL, JS, and security token:
$button = "<button type='button' class='btn btn-primary' onclick=\"form_instantPreview('"
    . XOOPS_URL . "', '" . $element->getName() . "','" . XOOPS_URL . "/images', "
    . (int) $element->doHtml . ", '" . $GLOBALS['xoopsSecurity']->createToken()
    . "')\" title='" . _PREVIEW . "'>" . _PREVIEW . "</button>";

// wgtimelines module — class/Items.php:128  (inline JS with escaped quotes)
$imageSelect->setExtra("onchange='showImgSelected(\"image1\", \"item_image\", \""
    . $imageDirectory . '", "", "' . \XOOPS_URL . "\")'");
```

**Every attribute, every value, every time — `htmlspecialchars($x, ENT_QUOTES | ENT_HTML5, 'UTF-8')`.** Miss it once and you have an XSS vulnerability. The `htmlspecialchars` call appears **30+ times** across the XOOPS Core alone.

### The New Way

```php
use Xoops\Helpers\Utility\HtmlBuilder;

// Attributes — auto-escaped, boolean support, null filtering
echo HtmlBuilder::attributes([
    'class'       => 'btn btn-primary',
    'data-id'     => $userInput,     // auto-escaped
    'disabled'    => $isDisabled,    // true => "disabled", false => omitted
    'data-config' => null,           // null => omitted
    'title'       => 'Click "here"', // quotes escaped automatically
]);
// => class="btn btn-primary" data-id="safe&amp;value" disabled title="Click &quot;here&quot;"

// Conditional CSS classes — the pattern every Bootstrap module needs
echo HtmlBuilder::classes([
    'btn',                           // always included
    'btn-primary' => $isPrimary,     // included when true
    'btn-lg'      => $isLarge,       // included when true
    'disabled'    => $isDisabled,    // included when true
]);
// => "btn btn-primary btn-lg"

// Complete tags — user-supplied text must go through text()
echo HtmlBuilder::tag('div', ['class' => 'alert alert-info'], HtmlBuilder::text($message));
// => <div class="alert alert-info">Your message here (safely escaped)</div>

// Trusted HTML block — e.g. output already produced by another HtmlBuilder call
echo HtmlBuilder::tag('div', ['class' => 'card-body'], $renderedHtmlBlock);
// => <div class="card-body">[trusted inner HTML, not double-escaped]</div>

// Self-closing tags
echo HtmlBuilder::tag('input', ['type' => 'text', 'name' => 'q', 'value' => $query], selfClose: true);
// => <input type="text" name="q" value="safe&amp;value" />

// Convenience methods
echo HtmlBuilder::stylesheet('/css/style.css');
echo HtmlBuilder::script('/js/app.js', ['defer' => true]);
echo HtmlBuilder::meta(['name' => 'description', 'content' => $description]);
```

**XSS split by design.** Attribute values and class names are escaped automatically — you
cannot forget those. Tag content is your responsibility: use `HtmlBuilder::text($value)` for
user-supplied strings, and pass trusted HTML blocks (rendered markup, translated strings that
have already been escaped upstream) directly.

---

## 9. Collections

### The Old Way

```php
// XMF-Final xmfblog — blocks/blog_blocks.php:54-62
// The same foreach-getVar-build-array pattern, repeated hundreds of times across XOOPS
$block = ['posts' => []];
foreach ($posts as $post) {
    $block['posts'][] = [
        'id'      => $post->getVar('post_id'),
        'title'   => $post->getVar('title'),
        'excerpt' => $post->getVar('excerpt')
            ?: mb_substr((string) $post->getVar('body'), 0, 100) . '...',
        'date'    => formatTimestamp((int) $post->getVar('date_created'), 's'),
        'views'   => $post->getVar('view_count'),
    ];
}

// wggallery module — index.php:43-50
foreach ($atoptions as $atoption) {
    $GLOBALS['xoopsTpl']->assign($atoption['name'], $atoption['value']);
    if ('number_cols_album' === $atoption['name']) {
        $number_cols_album = $atoption['value'];
    }
    if ('number_cols_cat' === $atoption['name']) {
        $number_cols_cat = $atoption['value'];
    }
}
```

### The New Way

```php
use Xoops\Helpers\Utility\{Collection, Str};
use Xoops\Helpers\Integration\XoopsCollection;

// From handler results — fluent transformation
$block['posts'] = XoopsCollection::fromHandler($postHandler, $criteria)
    ->map(fn($post) => [
        'id'      => $post->getVar('post_id'),
        'title'   => $post->getVar('title'),
        'excerpt' => $post->getVar('excerpt')
            ?: Str::limit((string) $post->getVar('body'), 100),
        'date'    => formatTimestamp((int) $post->getVar('date_created'), 's'),
        'views'   => $post->getVar('view_count'),
    ])
    ->toArray();

// Extract a config lookup in one line
$configValues = Collection::make($atoptions)->pluck('value', 'name')->all();
$number_cols_album = $configValues['number_cols_album'] ?? null;

// Chain operations fluently
$topAuthors = Collection::make($articles)
    ->groupBy('author_id')
    ->map(fn($group) => count($group))
    ->sortBy(fn($count) => $count, descending: true)
    ->take(10)
    ->all();

// Aggregation
$stats = [
    'total'   => $orders->count(),
    'revenue' => $orders->sum('amount'),
    'average' => $orders->avg('amount'),
];
```

---

## 10. Pipeline

`Utility\Pipeline` passes a value through a series of transformations.

### The Old Way

```php
// Typical input processing — nested, hard to read
$clean = htmlspecialchars(strip_tags(trim($rawInput)), ENT_QUOTES, 'UTF-8');

// Multi-step data transformation
$result = $data;
$result = array_filter($result, fn($item) => $item['active']);
$result = array_map(fn($item) => $item['name'], $result);
$result = array_unique($result);
sort($result);
```

### The New Way

```php
use Xoops\Helpers\Utility\Pipeline;

// Reads top to bottom instead of inside-out
$clean = Pipeline::send($rawInput)
    ->pipe(fn($v) => trim($v))
    ->pipe(fn($v) => strip_tags($v))
    ->pipe(fn($v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8'))
    ->thenReturn();

// Batch processing
$result = Pipeline::send($rawFormData)
    ->through([
        [$validator, 'sanitize'],
        [$transformer, 'normalize'],
        [$formatter, 'format'],
    ])
    ->thenReturn();
```

---

## 11. Fluent Strings

```php
use Xoops\Helpers\Utility\Stringable;
use function Xoops\Helpers\str;

// Reads left to right, each step crystal clear
$slug = Stringable::of($title)->trim()->slug()->toString();

// With the Composer-loaded namespaced helper
$slug = str($title)->trim()->slug()->toString();

// Conditional operations
$display = Stringable::of($username)
    ->trim()
    ->when($showUppercase, fn($s) => $s->upper())
    ->limit(20)
    ->toString();
```

---

## 12. Date Utilities

### The Old Way

```php
// wgtimelines module — class/Items.php:153
$itemDate = $this->isNew()
    ? \mktime(0, 0, 0, (int)date("m"), (int)date("d"), (int)date("Y"))
    : $this->getVar('item_date');

// wgtimelines module — rss.php:60
$tpl->assign('channel_lastbuild', \formatTimestamp(\time(), 'rss'));
```

### The New Way

```php
use Xoops\Helpers\Utility\Date;

// Date ranges — for reports, calendars
$days = Date::range('2025-01-01', '2025-01-31');

// Validation
Date::isValid('2025-13-01');   // false
Date::isValid('not-a-date');   // false

// Date math
Date::addDays('2025-01-01', 30);   // "2025-01-31"
Date::subDays('2025-03-01', 1);    // "2025-02-28"

// Quick checks
Date::isWeekend('2025-03-15');     // true (Saturday)
Date::isPast('2020-01-01');        // true
Date::isFuture('2030-01-01');      // true

// Reformat between formats
Date::reformat('15/06/2025', 'd/m/Y', 'Y-m-d');  // "2025-06-15"

// Age calculation
Date::age('1990-05-15');  // age at the current clock time
```

---

## 13. File Operations

### The Old Way

```php
// XoopsCore25 — common pattern (no error handling)
$config = json_decode(file_get_contents($configFile), true);

// XoopsCore25/htdocs/class/zipdownloader.php:61
$data = fread($fp, filesize($filepath));

// XoopsCore25/htdocs/class/xoopsmailer.php:298
$this->setBody(fread($fd, filesize($path)));
```

### The New Way

For the ZIP example, enable `ext-zip` and configure `XOOPS_VAR_PATH` as an
absolute, private directory outside the web root. Restrict access to the
application account. Verify this setting before exporting module data.
The default `Path::storage()` fallback can be inside the web root.
`unzip()` limits expanded data to 1 GiB by default.

```php
use Xoops\Helpers\Service\Path;
use Xoops\Helpers\Utility\Filesystem;

// JSON I/O — one line each, with error handling built in
$config = Filesystem::readJson($configFile);   // null on failure
Filesystem::putJson($path, $data);             // false on failure

// MIME detection
Filesystem::mimeType($uploadedFile);  // "image/jpeg"
Filesystem::isImage('photo.webp');    // true

// Directory operations
Filesystem::mkdir(Path::storage('caches/mymod'));
Filesystem::copyDirectory($source, $destination);
Filesystem::deleteDirectory($tempDir);
Filesystem::isWritableRecursive(Path::uploads());

// Use a fresh directory under the configured private storage root.
if (!defined('XOOPS_VAR_PATH') || !is_string(XOOPS_VAR_PATH) || XOOPS_VAR_PATH === '') {
    throw new RuntimeException('Configure private storage before exporting.');
}
$workDir = XOOPS_VAR_PATH . '/news-' . bin2hex(random_bytes(12));
$archive = $workDir . '/news-export.zip';
if (!mkdir($workDir, 0700)
    || !Filesystem::zip(Path::module('news', 'data'), $archive)
    || !Filesystem::unzip($archive, $workDir . '/imports')
) {
    throw new RuntimeException('Module export or extraction failed.');
}
```

Remove the private work directory once the export and extracted files are no
longer needed. Include failed attempts in cleanup.

---

## 14. Caching

The default `Cache` facade can persist entries across requests using native
XOOPS storage, APCu or files. See [backend selection and clear scope](xoops.md#choose-cache-and-sanitizer-storage).
Use `Cache::use(new \Xoops\Helpers\Provider\ArrayCache())` to scope entries to
a single in-memory instance.

### The Old Way

```php
// XoopsCore25/htdocs/admin.php:105-137 — the classic null-check pattern
if (!$items = XoopsCache::read($rssfile)) {
    // ... fetch from network ...
    XoopsCache::write($rssfile, $items, 86400);
}

// Frameworks/art/functions.config.php:38-40 — module config caching
if (!$moduleConfig = XoopsCache::read("{$dirname}_config")) {
    $moduleConfig = xoops_getModuleConfig($dirname);
    XoopsCache::write("{$dirname}_config", $moduleConfig);
}
```

### The New Way

```php
use Xoops\Helpers\Service\Cache;

// Compute-and-cache in one call
$items = Cache::remember('rss_feed', 86400, function () {
    return fetchRssFeed();
});

$moduleConfig = Cache::remember("{$dirname}_config", 3600, function () use ($dirname) {
    return xoops_getModuleConfig($dirname);
});

// Basic operations
Cache::set('key', $value, 3600);
$value = Cache::get('key');
Cache::forget('key');
```

---

## 15. Error Recovery

```php
use Xoops\Helpers\Utility\Retry;

// Retry with exponential backoff
$result = Retry::retry(
    times: 3,
    callback: fn($attempt) => callExternalApi($url),
    sleepMs: fn($attempt) => 100 * (2 ** ($attempt - 1)),
);

// Graceful fallback
$result = Retry::rescue(
    callback: fn() => riskyOperation(),
    default: 'safe fallback value',
);

// Guard clauses
use Xoops\Helpers\Utility\ThrowHelper;
ThrowHelper::throwIf($id < 1, \InvalidArgumentException::class, 'ID must be positive');
ThrowHelper::throwUnless($user->isAdmin(), \RuntimeException::class, 'Admin required');
```

---

## 16. Environment Detection

```php
use Xoops\Helpers\Utility\Environment;

if (Environment::isDevelopment()) {
    // show debug toolbar
}

$dbHost = Environment::get('XOOPS_DB_HOST', 'localhost');
$apiKey = Environment::require('STRIPE_SECRET_KEY');  // throws if missing
```

---

## 17. Smarty Template Plugins

Register all helper plugins with one call:

```php
use Xoops\Helpers\Integration\Smarty\PluginRegistrar;
PluginRegistrar::register($xoopsTpl);
```

Then in your templates (with XOOPS delimiters):

```smarty
<link rel="stylesheet" href="<{asset_url path='css/style.css'}>">
<p>File size: <{format_number value=$filesize type="filesize"}></p>
<p>Downloads: <{format_number value=$downloads type="human"}></p>
<div class="<{css_classes classes=$rowClasses}>">
```

---

## 18. Benchmarking

```php
use Xoops\Helpers\Utility\Benchmark;

$result = Benchmark::measure(function () use ($handler, $criteria) {
    return $handler->getObjects($criteria);
});
echo "Query took {$result['time_ms']}ms, used {$result['memory_bytes']} bytes";

// Compare approaches
$avg = Benchmark::average(fn() => directDbQuery(), iterations: 100);
echo "Average: {$avg['avg_ms']}ms (min: {$avg['min_ms']}ms, max: {$avg['max_ms']}ms)";
```

---

## 19. Testing

Inject an in-memory cache and a loader, then reset the facades after the test.

```php
use PHPUnit\Framework\TestCase;
use Xoops\Helpers\Service\{Path, Url, Config, Cache};
use Xoops\Helpers\Provider\ArrayCache;

class MyModuleTest extends TestCase
{
    protected function setUp(): void
    {
        Cache::use(new ArrayCache());
        Config::registerLoader('mymod', fn() => ['items_per_page' => 10]);
    }

    public function testPageSize(): void
    {
        self::assertSame(10, Config::get('mymod.items_per_page'));
    }

    protected function tearDown(): void
    {
        Path::reset();
        Url::reset();
        Cache::reset();
        Config::reset();
    }
}
```

---

## Quick Reference Card

| Task | Old Way | New Way |
|------|---------|---------|
| HTML attributes | Manual `htmlspecialchars` per attribute | `HtmlBuilder::attributes([...])` |
| Escape HTML | `htmlspecialchars($v, ENT_QUOTES\|ENT_HTML5, 'UTF-8')` | `HtmlBuilder::escape($v)` |
| CSS classes | Ternary concatenation | `HtmlBuilder::classes([...])` |
| Module URL | `XOOPS_URL.'/modules/'.$dir.'/page.php?id='.$id` | `Url::module($dir, 'page.php', ['id' => $id])` |
| Module path | `XOOPS_ROOT_PATH.'/modules/'.$dir.'/class'` | `Path::module($dir, 'class')` |
| Deep array access | `isset($a['x']['y']) ? $a['x']['y'] : 'def'` | `Arr::get($a, 'x.y', 'def')` |
| Module config | `global $xoopsModuleConfig; $xoopsModuleConfig['key']` | `Config::get('module.key')` |
| System config | `$GLOBALS['xoopsConfig']['sitename']` | `Config::get('system.sitename')` |
| Generate slug | 4-line preg_replace chain | `Str::slug($title)` |
| File size display | 10-line loop function | `Number::fileSize($bytes)` |
| JSON file read | `json_decode(file_get_contents(...), true)` | `Filesystem::readJson($path)` |
| Extract column | `foreach ($items as $i) { $out[] = $i['name']; }` | `Arr::pluck($items, 'name')` |
| Cache with fallback | 5-line if/read/write pattern | `Cache::remember($key, $ttl, $fn)` |
| Retry operation | 15-line while/try/catch loop | `Retry::retry(3, $callback, 500)` |
| Random string | `bin2hex(random_bytes($n / 2))` | `Str::random(32)` |

---

## Appendix: Other Useful Helpers

These utilities are part of the library but do not appear in the main sections above. They are compositional helpers — they support other patterns rather than being primary use cases on their own.

### Value — Resolve, Inspect, Guard

```php
use Xoops\Helpers\Utility\{Arr, Value};

// Resolve a value that might be a Closure or a literal
$label = Value::value($config['label'] ?? fn() => xoops_getModuleInfo('name'));

// Blank/filled — smarter than empty(): 0 and false are NOT blank
Value::blank('');          // true
Value::blank('  ');        // true  (whitespace-only)
Value::blank(0);           // false (numeric values are never blank)
Value::blank(false);       // false (booleans are never blank)
Value::filled($username);  // true if not blank

// Null-safe property access — no more isset() chains
$email = Value::optional($user)?->getVar('email');
$city  = Value::optional($profile)?->getVar('city') ?? 'Unknown';

// Memoize an expensive call within a request
$loadSite = fn() => xoops_getModuleConfig('system');
$siteConfig = Value::once($loadSite);

// Distinguish "key missing" from "key is null" in Arr::get()
$sentinel = Value::missing();
$val = Arr::get($data, 'optional_key', $sentinel);
if ($val instanceof \Xoops\Helpers\Utility\MissingValue) {
    // key was not present at all — different from $val === null
}
```

### Data — Convert Between Shapes

```php
use Xoops\Helpers\Utility\Data;

// stdClass response from an API or XoopsObject::toArray() alternative
$array  = Data::toArray($stdClassResponse);
$object = Data::toObject($configArray);

// Query strings — useful for building redirect URLs or API calls
$qs     = Data::toQueryString(['fct' => 'preferences', 'op' => 'showmod', 'mod' => $mid]);
// => "fct=preferences&op=showmod&mod=42"

$params = Data::fromQueryString($_SERVER['QUERY_STRING'] ?? '');
```

### Transform — Conditional Value Processing

```php
use Xoops\Helpers\Utility\{Number, Str, Transform};

// Apply a callback only when the value is filled (not blank)
// Returns $default if blank — replaces common ternary patterns
$slug = Transform::transform(
    $article->getVar('custom_slug'),
    fn($s) => Str::slug($s),
    fn() => Str::slug($article->getVar('title'))  // default: generate from title
);

// Predicate-based branching in a chain
$display = Transform::when(
    $article->getVar('views'),
    fn($v) => $v > 1000,
    fn($v) => Number::forHumans($v),   // "1.2K"
    fn()   => '< 1K'
);
```

### Tap — Side Effects Without Breaking a Chain

```php
use Xoops\Helpers\Utility\Tap;
use Xoops\Helpers\Traits\Tappable;

final class Article
{
    use Tappable;

    public function __construct(public string $title) {}
}

$article = Tap::tap(new Article('News'), static function (Article $item): void {
    $item->title = 'Latest ' . $item->title;
});
$sameArticle = $article->tap(static function (Article $item): void {
    echo $item->title; // Latest News
});
```

### Path::languageFile() — Language fallback with trusted names

Use only fixed or allowlisted names with `languageFile()`. It returns the
requested path when neither file exists. Use the [directory-confined lookup](#3-path-resolution)
when the language varies by request.

```php
use Xoops\Helpers\Service\Path;

$file = Path::languageFile('news', 'french', 'blocks.php');
if (is_file($file)) {
    include_once $file;
}
```

---

## Architecture at a Glance

| Layer | Role |
| --- | --- |
| Tier 0 · Utility | Standalone data, text, date, file and redirect operations |
| Tier 1 · Contracts | Interfaces for clocks, configuration, paths, URLs and caching |
| Tier 2 · Service | Facades for host defaults and explicit overrides |
| Tier 3 · Provider | Standalone stores and clocks, plus XOOPS-specific adapters |
| Tier 4 · Integration | XOOPS objects and Smarty plugins |

The [standalone guide](standalone.md#cache-and-clock) shows PSR-16 and PSR-20
examples. The [XOOPS guide](xoops.md) explains host detection and storage.
