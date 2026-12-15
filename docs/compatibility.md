# Helpers 2.0 consumer compatibility

**Keep existing XOOPS 2.7 sites on Helpers 1.x.** For applications testing
Helpers 2.0, [ModuleTools v1.8.1](https://github.com/XOOPS/moduletools/releases/tag/v1.8.1)
and [SmartyExtensions v2.0.0-RC2](https://github.com/XOOPS/smartyextensions/releases/tag/v2.0.0-RC2)
both accept `^1.2 || ^2.0`. SmartyExtensions RC2 is a prerelease. A project
that accepts only stable releases will need to wait for a compatible stable
version or explicitly select the RC in a test installation.

Until Helpers RC1 appears on Packagist, use `2.0.x-dev` in place of
`2.0.0-RC1` for **Helpers only** in the commands below. This tests the
latest `master`. Keep the two consumer versions as shown.

## Upgrade both consumers together

ModuleTools v1.8.0 and SmartyExtensions v2.0.0-RC1 each require Helpers
`^1.2`. If your application uses both packages, save its manifest and lockfile.
In a disposable copy, write a candidate lockfile without installing packages.

```sh
composer require "xoops/helpers:2.0.0-RC1" "xoops/moduletools:1.8.1" "xoops/smartyextensions:2.0.0-RC2" --with-all-dependencies --no-install --no-scripts --no-plugins
composer show --locked xoops/helpers
```

Review both file changes, including shared dependencies and the full Helpers
commit shown by Composer. If you ran a dry run earlier, check that the
locked commit matches the one you reviewed. If it changed, review the new
revision before proceeding. Run `composer install` with the approved lockfile,
then `composer check-platform-reqs`. Repeating `composer require` can change
the selected versions of shared dependencies.

If the application bundles either package, check its local `composer.json`
and the root `path` repositories. An older bundled package can still block
the update.

## Results from the development previews

We installed both published packages from Packagist in two clean PHP 8.4.28
projects. One used [Helpers v1.2.1](https://github.com/XOOPS/helpers/tree/v1.2.1).
The other used [the preview at 0675dd2](https://github.com/XOOPS/helpers/commit/0675dd26b72eaa307081fe3b909e6d91884d1ee6).
Both passed Composer platform checks, the ModuleTools API 1.3.0 runtime check
and a Smarty `nl2p` render that exercised Helpers HTML escaping.

The plain PHP and framework tests used [the earlier preview at fe3bd46](https://github.com/XOOPS/helpers/commit/fe3bd469d2292ed8070ee6fbe1cb4f32761d3db9).

| Consumer | Versions and results |
| --- | --- |
| ModuleTools v1.8.1 | Both Helpers versions passed the package tests. Each run reported 276 tests, 910 assertions, 28 skips and the same test fixture deprecation. |
| SmartyExtensions v2.0.0-RC2 | Both Helpers versions passed with Smarty 4.6.1 and 5.9.1. Each combination ran 648 tests and 10,929 assertions. |
| XOOPS 2.7 | A targeted update under `^1.1` changed only Helpers, from 1.1.4 to 1.2.1. Path, URL, configuration, sanitizer and file cache checks passed with the installed dependencies. |
| XOOPS 2.8 Alpha 1 | The preview ran with both published packages, bundled XMF 1.5.0 and Smarty 5.9.1. The home, Publisher and NewBB index pages rendered. All three Helpers Smarty plugins, native cache operations and file storage checks passed. |
| Plain PHP | The preview passed collection, redirect, escaping, clock, PSR-16 and filesystem checks with file access restricted to the test project. |
| Laravel 12.77.0 | The application booted with the preview. Laravel's global `collect()` and Helpers' namespaced functions coexisted. The scoped cache was replaced between scopes. |
| Symfony 7.4.26 | The application booted with the preview and injected a PSR-16 cache and PSR-20 clock into a service. |

Separate 2.8 and 4.0 snapshots bundled ModuleTools 1.5.0. Each root and its
bundled copy required Helpers `^1.0`. Changing the root alone left Composer
blocked. After adjusting both requirements in test copies, the preview passed
the host and file cache checks. The older 2.8 bundle had one failing
`DirectoryCheckerTest` assertion with both its original lock and the preview.
The 4.0 checks did not cover CMS pages.

## Test the release candidate

Once RC1 is on Packagist, use `2.0.0-RC1` to select that exact release.
The development alias `2.0.x-dev` follows `master`. Its commit and dependencies
can change. To reproduce an earlier run, restore the matching
consumer revision, local packages, `composer.json` and `composer.lock`, then
run `composer install`. Check the Helpers reference in `composer.lock`
against the commit recorded for that run before comparing results.

In a disposable copy of the application, retain the working revision, local
packages, manifest and lockfile. Start in the application's Composer directory.

```sh
composer install
composer why xoops/helpers
composer prohibits xoops/helpers 2.0.0-RC1 --tree
composer require "xoops/helpers:2.0.0-RC1" --dry-run
```

If resolution fails, inspect the reported constraints and any Composer
`path` repositories. Use the joint update above if both older packages are locked.
Never alias Helpers 2.0 as 1.x.

To check a library independently, start with a fresh checkout of its tag for
each run. Select **one** version per checkout, then run the package checks.

```sh
composer update --with "xoops/helpers:1.2.1" --prefer-stable
# For the second checkout, use the following command instead
# composer update --with "xoops/helpers:2.0.0-RC1" --prefer-stable
composer show --locked xoops/helpers
composer check-platform-reqs
composer analyse
composer test
```

For SmartyExtensions, add `--with "smarty/smarty:4.6.1"` or
`--with "smarty/smarty:5.9.1"` to the selected update command. Record the Helpers
commit and the lockfile for every run. Repeat with the actual release
candidate and published consumer constraints before deployment.

Use the [upgrade guide](../UPGRADE-2.0.md) for application checks and rollback.
Track the remaining dependency work in [issue #40](https://github.com/XOOPS/helpers/issues/40).
