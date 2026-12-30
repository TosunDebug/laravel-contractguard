# Laravel ContractGuard

[![CI](https://github.com/TosunDebug/laravel-contractguard/actions/workflows/ci.yml/badge.svg)](https://github.com/TosunDebug/laravel-contractguard/actions/workflows/ci.yml) [![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

Find a Blade form that submits with a method its Laravel route does not accept, without booting the application. After installing ([below](#install-in-a-separate-tool-directory)):

```text
# vendor/tosundebug/laravel-contractguard/examples/broken/form.blade.php posts to a GET/HEAD route:
#   <form action="{{ route('entries.index') }}" method="POST">
$ php vendor/tosundebug/laravel-contractguard/bin/contractguard check --root vendor/tosundebug/laravel-contractguard/examples/broken --inventory vendor/tosundebug/laravel-contractguard/examples/inventory.json --format text
ContractGuard 0.2.0: findings (exit 1)
Scope: static declarations and supplied inventory; runtime behavior is not proven.
form.blade.php:1:1 CG002_METHOD_MISMATCH
Files: 1; forms: 1; findings: 1; unknowns: 0
```

ContractGuard checks two relationships between static Blade form declarations and a supplied Laravel route inventory:

Static form method values follow HTML's GET default when empty, valueless or invalid. Character references in those values are decoded. Dynamic method expressions and submitter overrides remain unknown.

- **CG001_ROUTE_ABSENT:** a literal named route is absent from an inventory explicitly marked complete.
- **CG002_METHOD_MISMATCH:** the unambiguous declared method of a supported request form is absent from its unique supplied route's methods.

A report describes the supplied files and inventory. Standard Laravel helper/directive semantics and the inventory owner's completeness assertion are explicit assumptions. Application execution, actual requests, validation, persistence and custom runtime behavior are outside this result.

[Türkçe rehber](docs/README.tr.md) · [Exact scope and JSON contract](docs/SCOPE.md) · [Contributing](CONTRIBUTING.md)

## Install in a separate tool directory

Keep the tool's Composer installation **outside the application being inspected**. The CLI refuses to load an autoloader located inside the selected target root. It never chooses the target's bootstrap or autoloader.

Requirements: PHP 8.3+, mbstring and Composer 2. The dependency constraints cover Laravel 12/13; the source lockfile is the PHP 8.4 / Laravel 13 development resolution. See the CI matrix for actual platform results.

The package is not registered on Packagist yet. A separate tool directory can install the tagged release through a Composer VCS repository:

```sh
mkdir contractguard-tool
cd contractguard-tool
composer init --no-interaction --name=local/contractguard-tool
composer config repositories.contractguard vcs https://github.com/TosunDebug/laravel-contractguard
composer require --no-scripts --no-plugins "tosundebug/laravel-contractguard:0.2.*"
php vendor/tosundebug/laravel-contractguard/bin/contractguard --help
```

For a source checkout:

```sh
composer install --no-scripts --no-plugins
php bin/contractguard --version
```

For a PHP 8.3 / Laravel 12 development resolution:

```sh
composer update --with "laravel/framework:12.*" --no-scripts --no-plugins
```

A GitHub source release and Packagist availability are separate publication steps. Repository: [TosunDebug/laravel-contractguard](https://github.com/TosunDebug/laravel-contractguard).

## Try the complete examples

From the source checkout:

```sh
php bin/contractguard check --root examples/healthy --inventory examples/inventory.json
php bin/contractguard check --root examples/broken --inventory examples/inventory.json
php bin/contractguard check --root examples/unknown --inventory examples/inventory.json
```

| Example | Expected exit | Meaning |
| --- | ---: | --- |
| healthy | 0 | Both selected rules are clean within the supplied scope. |
| broken | 1 | POST targets the supplied GET/HEAD route. |
| unknown | 3 | A raw hidden _method control makes method resolution unsupported. |

The inventory is synthetic. To create one from the package's own trusted synthetic Laravel route collection:

```sh
php examples/export-inventory.php > inventory-demo.json
php bin/contractguard check --root examples/healthy --inventory inventory-demo.json
```

This example creates its own collection. It does not boot an application or discover route files.

## Check an application

Supply an inventory exported from a trusted, separately controlled environment:

```sh
php bin/contractguard check \
  --root /path/to/application \
  --inventory /path/to/routes.json \
  --include "resources/views/**/*.blade.php" \
  --exclude "resources/views/archive/**" \
  --format json
```

On Windows, use one command line or PowerShell continuation syntax. Include/exclude globs always use forward slashes. Repeated include options replace the default include; exclusions add to the visible defaults: vendor/**, node_modules/**, .git/** and storage/**.

The default include is **/*.blade.php. Excluded files/directories appear in the report. Empty or fully excluded scope returns 3. A missing/unreadable input, rejected source link, invalid inventory or size limit returns 2.

`--format text` provides a readable report. `--output report.json` writes exclusively to a new file; an existing output is preserved and the command returns 2. The source inputs are read only and their hashes are checked again before output.

## Route inventory

The version 1 JSON envelope requires:

```json
{
  "schema_version": 1,
  "complete": true,
  "metadata": {
    "framework_version": "13.49.0",
    "generated_by": "supplied_json",
    "captured_at": "2026-12-24T00:00:00Z"
  },
  "routes": [
    {"name": "entries.store", "methods": ["POST"], "uri": "entries", "domain": null}
  ]
}
```

`complete` is the exporter/caller's assertion; the tool cannot establish its freshness or completeness. A missing route in a partial inventory is unknown. Duplicate names stay ambiguous, including when the later record would appear to fix a method mismatch. Duplicate JSON object keys, malformed schema/methods and unexpected fields are rejected.

For a trusted, already-created Laravel RouteCollectionInterface:

```php
$json = \TosunDebug\ContractGuard\RouteInventoryExporter::export(
    $collection,
    complete: true,
    capturedAt: gmdate('Y-m-d\TH:i:s\Z'),
);
```

The exporter reads collection metadata only. It does not bootstrap an application or dispatch a route. Unnamed routes are retained with a null name. Export metadata must identify Laravel 12.x/13.x, a supported generator and a UTC timestamp. Names use the bounded ASCII identifier grammar documented in [SCOPE.md](docs/SCOPE.md).

## Supported declarations and honest unknowns

A request form needs a whole regular Blade echo containing a call such as `route(name: 'entries.store', absolute: false)`, `route('literal.name', ...)` or `\route('literal.name', ...)` as its action. PHP expressions are parsed with an AST and never evaluated. This recognizes syntax under the stated standard-helper assumption; it does not prove that application code has not replaced a helper.

Native GET/POST values are ASCII case insensitive; a missing method means GET. A single literal `@method('PUT'|'PATCH'|'DELETE')` must be a direct child of a POST form. The default URL-encoded or multipart encoding is required for this spoofing path. The standard behavior is described in [Laravel's routing documentation](https://laravel.com/docs/13.x/routing#form-method-spoofing). `method=dialog` is counted as non_request and excluded from the request-form rules.

Method values with entities, surrounding whitespace or other tokens such as PATCH remain unknown in this release. The tool deliberately does not infer the HTML invalid-value fallback. See the [HTML form method definition](https://html.spec.whatwg.org/multipage/form-control-infrastructure.html#attr-fs-method).

Ordinary validated input/button/select controls can be inspected. Raw/encoded _method controls, complex/dynamic control names, form= association, formaction/formmethod/formenctype/dirname, disabled fieldsets, event/reactive behavior, duplicate attributes, nested/unbalanced forms and unsupported markup return unknown. Components, includes, conditionals, raw PHP, scripts, comments, textarea/template/foreign markup and dynamic echoes outside the whole action are outside the envelope. The complete tag/attribute and source-position limits are in [SCOPE.md](docs/SCOPE.md).

This strict scope can produce many unknowns in a dynamic template. Unknowns remain visible and cannot be disabled with an allow-unknown switch.

## Results and CI

| Exit | Status | Meaning |
| --- | --- | --- |
| 0 | scoped_clean | No selected-rule finding or unknown within the selected scope. |
| 1 | findings | At least one proven-within-scope finding. |
| 2 | invalid | Input, processing, limit or output error. |
| 3 | incomplete | No definite finding, with unresolved scope. |

Input errors take precedence. Findings plus unknowns return 1 and keep incomplete=true. Reports include relative source paths, original UTF-8 byte offsets and one-based codepoint line/columns, source/inventory hashes, fixed diagnostic codes and explicit not_evaluated areas. Raw source lines, form values, absolute paths and environment variables are not emitted.

The checker has no OS sandbox and does not prove rendered DOM behavior, route reachability or a working application.

## Development and validation

```sh
composer validate --strict
php tests/lint.php
composer test
php tests/benchmark.php
```

The test suite exercises both rules, unknown handling, original UTF-8/CRLF positions, real CLI exits/output behavior, source preservation, target-autoload markers, source link rejection and trusted framework export/import/compiler behavior. CI is configured for Ubuntu PHP 8.3/Laravel 12, Ubuntu PHP 8.4/Laravel 13 and Windows PHP 8.4/Laravel 13. A configured job is not evidence of a passed run; use the actual job results.

The benchmark is a synthetic 100-form/500-route corpus with three measured runs and a 5-second median / 256-MiB peak acceptance target, not a universal speed promise.

## Paid companion

[Route Compare](https://tools.webboss.com.tr/tools/route-compare) is a separate paid product. Compare php artisan route:list between releases. See removed routes, lost auth middleware and newly required fields, then stop the build in CI. Sales are not open yet. This repository stays free under the MIT license.

## License and contribution provenance

MIT; see [LICENSE](LICENSE). Dependencies remain under their own licenses, listed in [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md). Source is original implementation plus synthetic fixtures; private application code/data is not included.

AI assistance was used for implementation and review. Agent review is not human maintainer approval. Changes should retain the narrow scope, add real reproductions and update both language guides.
