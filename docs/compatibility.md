# Helpers 2.0 consumer compatibility

**Keep existing XOOPS 2.7 sites on Helpers 1.x.** ModuleTools v1.8.0 and
SmartyExtensions v2.0.0-RC1 both require Helpers `^1.2`. Composer will reject
Helpers 2.0 with either published package. Applications that bundle their own
copies also need to check each local package's `composer.json`.

## What we tested

These results cover PHP 8.4.28 and Helpers [v1.2.1](https://github.com/XOOPS/helpers/tree/v1.2.1)
and [the 2.0 preview at fe3bd46](https://github.com/XOOPS/helpers/commit/fe3bd469d2292ed8070ee6fbe1cb4f32761d3db9).
The preview tracks `dev-master` through the `2.0.x-dev` branch alias.

| Consumer | Versions and results |
| --- | --- |
| [ModuleTools v1.8.0](https://github.com/XOOPS/moduletools/tree/v1.8.0) | Both Helpers versions passed the package checks and PHPStan. Each run reported 276 tests, 910 assertions, 28 skips and the same test fixture deprecation. |
| [SmartyExtensions v2.0.0-RC1](https://github.com/XOOPS/smartyextensions/tree/v2.0.0-RC1) | Both Helpers versions passed with Smarty 4.6.1 and 5.9.1. Each combination ran 648 tests and 10,929 assertions. |
| XOOPS 2.7 | A targeted update under `^1.1` changed only Helpers, from 1.1.4 to 1.2.1. Path, URL, configuration, sanitizer and file cache checks passed with the installed dependencies. |
| XOOPS 2.8 Alpha 1 | With local copies of both packages allowing `^1.2 \|\| ^2.0`, the preview ran with XMF 1.5.0 and Smarty 5.9.1. The home, Publisher and NewBB index pages rendered. All three Helpers Smarty plugins, native cache operations and file storage checks passed. |
| Plain PHP | The preview passed collection, redirect, escaping, clock, PSR-16 and filesystem checks with file access restricted to the test project. |
| Laravel 12.77.0 | The application booted with the preview. Laravel's global `collect()` and Helpers' namespaced functions coexisted. The scoped cache was replaced between scopes. |
| Symfony 7.4.26 | The application booted with the preview and injected a PSR-16 cache and PSR-20 clock into a service. |

For the two library suites we changed the Helpers requirement in disposable
checkouts to select each version explicitly. The application test used the
same library sources with widened requirements. Sites need compatible releases
of both packages before they can use that combination from Packagist.

Separate 2.8 and 4.0 snapshots bundled ModuleTools 1.5.0. Each root and its
bundled copy required Helpers `^1.0`. Changing the root alone left Composer
blocked. After adjusting both requirements in test copies, the preview passed
the host and file cache checks. The older 2.8 bundle had one failing
`DirectoryCheckerTest` assertion with both its original lock and the preview.
The 4.0 checks did not cover CMS pages.

## Test the latest preview

The commands using `2.0.x-dev` select the current tip of `master`. Its commit and
dependencies can change. To reproduce an earlier run, restore the matching
consumer revision, local packages, `composer.json` and `composer.lock`, then
run `composer install`. Check the Helpers reference in `composer.lock`
against the commit recorded for that run before comparing results.

In a disposable copy of the application, retain the working revision, local
packages, manifest and lockfile. Start in the application's Composer directory.

```sh
composer install
composer why xoops/helpers
composer prohibits xoops/helpers 2.0.0 --tree
composer require "xoops/helpers:2.0.x-dev" --dry-run
```

If resolution fails, inspect the reported constraints and any Composer
`path` repositories. Wait for compatible packages before upgrading a site.
Never alias Helpers 2.0 as 1.x.

To check a library independently, start with a fresh checkout of its tag for
each run. Select **one** version per checkout, then run the package checks.

```sh
composer require "xoops/helpers:1.2.1" --no-update
# For the second checkout, use the following command instead
# composer require "xoops/helpers:2.0.x-dev" --no-update
composer update --prefer-stable
composer show --locked xoops/helpers
composer check-platform-reqs
composer analyse
composer test
```

For SmartyExtensions, repeat with `composer update "smarty/smarty:4.6.1"`
and `composer update "smarty/smarty:5.9.1"`. Record the selected Helpers
commit and the lockfile for every run. Repeat with the actual release
candidate and published consumer constraints before deployment.

Use the [upgrade guide](../UPGRADE-2.0.md) for application checks and rollback.
Track the remaining dependency work in [issue #40](https://github.com/XOOPS/helpers/issues/40).
