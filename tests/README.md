# Intercessor — Test Suite

## Structure

```
tests/
├── bootstrap-unit.php          Unit test bootstrap (WP stubs + autoloader, no DB)
├── bootstrap-integration.php   Integration test bootstrap (real WP + DB)
├── wp-tests-config.php         Test DB settings, read from the environment
├── stubs/
│   └── wordpress-stubs.php     Minimal WP function stubs for unit tests
├── Unit/
│   ├── Admin/Settings/
│   │   ├── RegistryTest.php    Settings schema — tab/section/field access
│   │   ├── RepositoryTest.php  Settings persistence (get/update/delete/replace)
│   │   └── SanitizerTest.php   Field-type sanitization (checkbox, number, email…)
│   ├── Database/Row/
│   │   ├── Prayer_RequestTest.php  Status helpers (is_pending, is_approved…)
│   │   ├── Prayer_NoteTest.php     is_private(), type casting
│   │   ├── Prayer_HistoryTest.php  Audit record structure
│   │   ├── Prayed_CountTest.php    is_from_user(), is_anonymous()
│   │   └── RequesterTest.php       is_linked_to_user(), get_display_name()
│   ├── Http/
│   │   └── RequestTest.php     Input access, typed accessors, nonce, unslashing
│   ├── Tools/
│   │   └── Settings_ExporterTest.php  Boolean normalisation (Yes/No logic)
│   └── Util/
│       ├── AutoloaderTest.php       PSR-4 namespace→file mapping
│       ├── Profanity_FilterTest.php Word boundary matching, cache, build_moderator_note
│       └── RecaptchaTest.php        Configuration helpers (version, threshold, html)
└── Integration/
    ├── Database/
    │   ├── Prayer_Request_QueryTest.php  Full CRUD + update_status + bulk ops
    │   ├── Prayer_Note_QueryTest.php     add_note, get_for_request, delete_all
    │   ├── Prayer_History_QueryTest.php  History written by update_status
    │   ├── Prayed_Count_QueryTest.php    record_prayer, get_total, find_by_actor
    │   └── Requester_QueryTest.php       find_or_create deduplication
    ├── Database/Private_ModerationTest.php  Private requests: pending, approve, publish (1.2.0)
    ├── Http/
    │   └── Receipt_RoutesTest.php        /receipt/view, update, withdraw (1.2.0)
    └── Util/
        ├── Rate_LimiterTest.php          is_allowed() against real DB rows
        ├── Receipt_CodeTest.php          Issue, verify, lock, revoke (1.2.0)
        ├── Retention_CleanerTest.php     Expired requests and orphaned requesters (1.2.0)
        └── Submission_PipelineTest.php   Private starts pending; guest receipt codes (1.2.0)
```

---

## Running the unit tests

Unit tests have **no external dependencies** — no WordPress, no database.

```bash
# Install PHPUnit
composer install

# Run all unit tests (default)
vendor/bin/phpunit

# Run a specific test class
vendor/bin/phpunit tests/Unit/Util/Profanity_FilterTest.php

# Run with coverage report
vendor/bin/phpunit --coverage-html coverage/
```

---

## Running the integration tests

Integration tests run against a real WordPress and a dedicated test database.
`composer install` brings in the WordPress test library
(`wp-phpunit/wp-phpunit`), WordPress itself (`roots/wordpress-no-content`) and
the PHPUnit Polyfills. The suite has its own config file.

**The test database is emptied on every run. Never use a real site's database.**

```bash
composer install

export WP_TESTS_DB_NAME=intercessor_tests
export WP_TESTS_DB_USER=root
export WP_TESTS_DB_PASSWORD=
export WP_TESTS_DB_HOST=127.0.0.1

vendor/bin/phpunit -c phpunit-integration.xml.dist
```

To test against another WordPress version, change the versions of
`wp-phpunit/wp-phpunit` and `roots/wordpress-no-content` in `composer.json`
(they should match), or point these variables at your own copies:
`WP_TESTS_DIR` (test library), `WP_CORE_DIR` (WordPress),
`WP_TESTS_PHPUNIT_POLYFILLS_PATH`. Database settings live in
`tests/wp-tests-config.php`, read from the variables above.

The plugin is loaded through `intercessor.php` and its tables are created
before the first test; each test runs in a transaction that is rolled back.

---

## Continuous integration

`.github/workflows/tests.yml` runs on pushes to `master` and `release/**` and
on pull requests:

| Job         | What runs                                   | Matrix                         |
|-------------|---------------------------------------------|--------------------------------|
| lint        | `php -l` on every PHP file                  | PHP 8.0 to 8.4                 |
| unit        | `vendor/bin/phpunit`                        | PHP 8.1 to 8.4                 |
| integration | `phpunit -c phpunit-integration.xml.dist`   | WP 6.3 + PHP 8.0, WP 7.1 + PHP 8.3 (MySQL 8.0) |

The integration rows are the oldest supported WordPress and PHP (plugin
header) and the current WordPress.

---

## Test count summary (1.2.0)

| Suite       | Test methods |
|-------------|--------------|
| Unit        | 193          |
| Integration | 83           |

---

## Adding new tests

- **Pure PHP logic** (no WP functions needed) → `tests/Unit/`
- **Needs `get_option`, database rows, or WP hooks** → `tests/Integration/`
- If a new WP function is called by a unit-tested class, add a stub to `tests/stubs/wordpress-stubs.php`
