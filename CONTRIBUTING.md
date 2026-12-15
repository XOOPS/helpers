# Contributing

## Scope

XOOPS Helpers aims to stay small, dependency-light, and compatible with PHP 8.2 through 8.5. New helpers should be broadly reusable and justified by repeated XOOPS development needs.

## Development workflow

1. Create a feature branch from `master`.
2. Keep changes focused on one bugfix or feature.
3. Add or update tests for every behavior change.
4. Run the local checks before opening a pull request.

## Local checks

Run `composer check` to validate the package and run all four checks.

| Command | What it checks |
| --- | --- |
| `composer test` | Host behavior with XOOPS constants and stubs |
| `composer test:standalone` | Toolkit behavior in a fresh PHP process with Composer autoloading only |
| `composer analyse` | PHPStan level 6 |
| `composer architecture` | Dependencies from the toolkit into XOOPS, Smarty and host services |

Place host-independent tests in `tests/Standalone/`. CI compares PHPUnit's
test lists and checks the sanitizer fallback after a production-only install.

The host layer is listed in [HostLayer](tests/Architecture/HostLayer.php).
Everything else under `src/` belongs to the toolkit. The architecture check
uses PHPStan to catch class references, imports, `$GLOBALS`, direct constant
reads and literal host names such as `defined('XOOPS_URL')`. It cannot
resolve arbitrary names assembled at runtime. Keep host detection in `Support\HostDefaults`.
The rule permits one constant per method in that class. Only `rootPath()`,
`varPath()`, `siteUrl()` and `environment()` may read `XOOPS_ROOT_PATH`,
`XOOPS_VAR_PATH`, `XOOPS_URL` and `XOOPS_ENVIRONMENT` respectively.

## License and distribution checks

From the repository root, run `php tests/check-licenses.php` after staging new
PHP files. The first PHPDoc block in each tracked PHP file must include the
XOOPS Project copyright and MIT notice shown in `src/Utility/Arr.php`.

CI extracts a Git archive, checks that it contains only `src/`, `LICENSE`,
`README.md` and `composer.json`, then installs it without development dependencies.

## Coding expectations

- Use `declare(strict_types=1)` in PHP files.
- Prefer explicit types and small, composable methods.
- Keep pure utilities framework-agnostic when possible.
- Avoid breaking public APIs without documenting the change in `CHANGELOG.md`.
- Add integration tests for XOOPS- or Smarty-specific behavior.

## Pull requests

- Contributions are accepted under the project's [MIT License](LICENSE).
- Explain the problem, the approach, and any compatibility impact.
- Link related issues when available.
- Call out BC breaks explicitly.
