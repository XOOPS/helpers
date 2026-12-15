# Support

## Which version should I use?

| Use case | Helpers version |
| --- | --- |
| Production sites, including XOOPS 2.7 | Stay on 1.x. The latest stable release is [v1.2.1](https://github.com/XOOPS/helpers/releases/tag/v1.2.1). |
| Testing a 2.0 upgrade or standalone integration | Request [v2.0.0-RC1](https://github.com/XOOPS/helpers/releases/tag/v2.0.0-RC1) explicitly in a separate installation. Follow the [upgrade guide](UPGRADE-2.0.md) for an existing project. |
| Testing ongoing development | `2.0.x-dev` follows `master`. Record the commit from `composer show --locked xoops/helpers` when reporting a result. |

The [1.x branch](https://github.com/XOOPS/helpers/tree/1.x) receives
security and critical bug fixes only. New features go to `master`.
No end date has been announced for 1.x maintenance.

## Getting help

- Share RC1 test results in [issue #41](https://github.com/XOOPS/helpers/issues/41).
- Use GitHub Discussions if enabled for questions and design discussion.
- Use GitHub Issues for confirmed bugs or concrete feature requests.
- Report vulnerabilities privately using the [security policy](SECURITY.md).

## What to include

- Helpers and PHP versions
- XOOPS, module or framework versions, if applicable
- Cache backend for caching issues
- Steps to reproduce, expected behavior and actual results

Remove credentials, personal data and private configuration from examples and logs.
