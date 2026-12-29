# Changelog

All the notable changes of the module are listed here, one section for each version tag.
The format follows [Keep a Changelog](https://keepachangelog.com), and the versions follow [Semantic Versioning](https://semver.org).

## [Unreleased]

### Added

- `App\Classes\Number`: exact decimals with `brick/math`, to read, parse, sum and format amounts, also of a column of an array or a collection.

### Fixed

- `deletion_user` is filled also for the models that inherit `SoftDeletes` from a parent class.

### Security

- The log does not contain the values of the queries anymore: of a database error it has the codes and the query with its placeholders. The stack trace has no arguments.

## [3.2.0] - 2026-12-27

### Changed

- The project does not start if `APP_URL` is not set in the `.env` file, because the links in the emails would be built with the Host header chosen by the client. The CLI commands are not affected.

## [3.1.0] - 2026-12-22

### Added

- Default config of the app (`config/app.php`).
- `Str::escape_js_value` to print PHP values in scripts.
- `whereWord` and `orWhereWord` in the query builder.
- Column filters and the `filterRow` function for the local MontiTable.
- Groups of checkboxes in the MontiTable filters.
- Security policy (`SECURITY.md`).

### Changed

- MontiTable columns are ordered in three states.
- The first script added with an id wins, as the styles, so a child view can replace a script of its parent.
- The table search ignores the case and works with MySQL, MariaDB, PostgreSQL and SQLite.
- `Database::tableExists` uses the schema builder. It adds the prefix of the connection and does not consider the views.
- The `Auth` class is optional in the models.
- The select2 element does not need sjs.
- The docblocks are added and the comments are translated.

### Removed

- The broken `/sitemap` route (`sitemap.generate`).

### Fixed

- Route handlers receive the parameters decoded, and the language change doesn't encode them twice.
- A union type in a route handler doesn't fail.
- A placeholder of `__()` doesn't alter a longer one.
- `Language::set` sets the locale declared for the language.
- `TESTING="false"` turns the testing mode off.
- External scripts with `opt-group` are all printed.
- Styles and links of the views are printed from the parent to the child.
- The `preload` option prints the preload tags.
- Unknown view namespaces and modules raise "view not found".
- No empty canonical tag.
- MontiTable keeps an empty list of rows, and accepts quotes in the translations.
- All the connections of `config/connections.php` are loaded, not only `default`.
- More script tags in the same script section are not duplicated.
- MontiTable counts the rows on the connection of the model.
- PHP sources are not served from the core assets.
- The method override is read only from the body of POST requests.
- Nested route groups apply the middlewares of every parent and keep the nearest namespace.
- CSRF exceptions are compared with the path only, without query string and trailing slash.
- The `before` and `after` rules fail on an invalid date instead of throwing.
- The database no longer swallows the errors of the forwarded calls.
- The `result` of `Database::transaction` is `false` when the transaction is rolled back, also if the closure returned a truthy value.
- Emails are sent in UTF-8.
- The addresses and the locales of the sitemap are encoded for XML, and an empty `lastmod` uses the current date.
- HTML element views, and the table script runs before the other scripts.
- String lowercasing, the exception of the module view and `array_to_object` with scalar values.
- A failed nested `Database::transaction` no longer commits the outer one.
- URLs of routes with optional segments containing text, nested segments and regex quantifiers.
- The CSRF exceptions treat only `*` as a wildcard.
- The changes made to the request by the middlewares reach the typed argument of the handler.
- `moveTo` moves the files added with `addFile`.
- Non ASCII characters in the style and script sections.
- Scripts and links added without an id are no longer lost.
- `Str::rand_str` uses a secure random source and does not repeat values.

## [3.0.0] - 2026-12-14

### Added

- MontiTable, with `rows.get`, `rows.getFiltered`, `rows.add` and multiple select filters, and its documentation.
- Light, dark and system theme element shared by frontend and backend.
- Shared select2 and jQuery elements.
- Default message of the 422 error.
- Core translations, with the translations of the project winning over the ones of the modules.

### Changed

- The languages are declared with their locale, and the theme color moves to `app.theme_color`.
- Host and origin are taken from `APP_URL`, and malformed Host headers are rejected.
- The script blocks of a view are printed in the order they are written.
- The first style added with an id is kept, so child views can replace parent styles.
- Requires laminas-cache 4.4.1.

## [2.1.1] - 2026-12-10

### Fixed

- The language changes starting from the referring page, the nested slugs are translated and the error page of the site is shown.

## [2.1.0] - 2026-12-10

### Changed

- The session cookie is protected, the session id can be regenerated and the error details are hidden when testing is off.

## [2.0.2] - 2026-12-06

### Fixed

- `minify_css` is safe on strings, `url()`, escapes and comments, and never minifies styles while testing.
- `rand_letters_string` no longer returns empty ids and includes uppercase letters.

## [2.0.1] - 2026-12-05

### Fixed

- The URL of a route in another language after a language change or without a name.

## [2.0.0] - 2026-12-04

### Added

- URL language prefix, enabled with more than one language.
- `robots.txt` generated from the core.

### Changed

- Requires PHPMailer 7.4 and keeps TLS verification without custom SMTP options.

## [1.2.0] - 2026-12-03

### Changed

- The setup is idempotent and lets you select what to install.
- The missing dependencies are declared, SMTP debug is disabled by default and the copy failures are reported.

## [1.1.0] - 2026-11-07

### Added

- Cache support.
- CLI commands system and module setup for the core, with `afterSetup`.
- Arguments for the middlewares, with variable arguments in the authorization classes.

### Changed

- `Response::parse` accepts any PSR-7 response.
- The comments and the docblocks of the cache, authorization and middleware code are shortened.

## [1.0.0] - 2026-10-05

First version.

[Unreleased]: https://github.com/dariodelogu/monti-framework-core/compare/3.2.0...HEAD
[3.2.0]: https://github.com/dariodelogu/monti-framework-core/compare/3.1.0...3.2.0
[3.1.0]: https://github.com/dariodelogu/monti-framework-core/compare/3.0.0...3.1.0
[3.0.0]: https://github.com/dariodelogu/monti-framework-core/compare/2.1.1...3.0.0
[2.1.1]: https://github.com/dariodelogu/monti-framework-core/compare/2.1.0...2.1.1
[2.1.0]: https://github.com/dariodelogu/monti-framework-core/compare/2.0.2...2.1.0
[2.0.2]: https://github.com/dariodelogu/monti-framework-core/compare/2.0.1...2.0.2
[2.0.1]: https://github.com/dariodelogu/monti-framework-core/compare/2.0.0...2.0.1
[2.0.0]: https://github.com/dariodelogu/monti-framework-core/compare/1.2.0...2.0.0
[1.2.0]: https://github.com/dariodelogu/monti-framework-core/compare/1.1.0...1.2.0
[1.1.0]: https://github.com/dariodelogu/monti-framework-core/compare/1.0.0...1.1.0
[1.0.0]: https://github.com/dariodelogu/monti-framework-core/releases/tag/1.0.0
