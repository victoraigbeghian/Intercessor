# Changelog

## v1.3.0 (2026)

### Revision 1

* Updated the plugin listing and the WordPress integration test matrix for WordPress 7.2. The minimum supported version remains 6.3.
* Prepared transaction savepoints and prayer history queries explicitly. Each table now defines its own schema upgrades and verifies its unique index.
* Hardened Ministry Setup input handling and added regression tests for missing nonces, nested transactions and CSV streaming.
* Excluded translation editor backups from the distribution ZIP.


### Added

* Ministry Setup creates or reuses the prayer form, Prayer Wall, and Prayer Dashboard. It can also create the optional Prayer Team page. Gutenberg patterns provide a starting point for each ministry page.
* The frontend Prayer Team page gives authorized volunteers a paginated queue and a way to record prayers. Request categories and plain-text notification templates can be configured in settings.

### Changed

* Prayer Dashboard places account sign-in and guest receipt lookup side by side on larger screens and stacks them on mobile. Setup reuses existing prayer history pages. Published receipt pages and issued receipt codes continue to work.
* Answered requests remain on the Prayer Wall. The prayer action gives way to an answered status, and approved praise reports open from an expandable panel.
* Prayer form text fields and dropdowns share responsive styling, keyboard focus indicators, and high-contrast support.
* Personal prayer history is paginated, and bulk CSV exports stream records in batches.

### Privacy and data integrity

* Applied private-audience restrictions consistently across request views and actions. Updated privacy exports and erasure to handle recorded consent and reviewed notes.
* Added database constraints and migration checks for requester identities and prayer totals. Existing duplicate rows are reconciled during schema upgrades.

## v1.2.0 (2026)

### Security
* Accounts created through the prayer form no longer take a password from the form. Anyone could register someone else's email address with a password of their choosing; once the owner clicked the confirmation link, that password opened the owner's prayer history, private requests included. The account is now created with a random password nobody knows, and the confirmation link leads to WordPress's own set-password screen, so the password is chosen by whoever controls the inbox. The "Generate Password for New Users" setting is removed because there is no longer a password to generate. On upgrade, accounts still awaiting confirmation get a random password (their confirmation link still works and leads to the set-password screen). (`Registration_Handler`, `Upgrader`, `templates/blocks/prayer-form.php`)
* "Confirm manually" on the requester screen now also sends WordPress's standard set-password email, since the account's password is unknown. (`Admin_Loader::handle_manual_confirm_account()`)
* New capability `export_private_prayers`. CSV exports used to include private requests for anyone with `export_prayer_reports`, which prayer managers have. Without the new capability, the prayer requests export now leaves private requests out and the prayed-counts export shows `[Private]` in place of their subject; the Export screen says so. Only administrators have it by default; grant it to other roles with the `intercessor_export_private_prayers_roles` filter (role-editor grants are removed by the capability re-sync on each update). (`Roles`, `Abstract_Exporter::can_export_private()`, `Prayer_Requests_Exporter`, `Prayed_Counts_Exporter`, `templates/admin/tools/exports.php`, `uninstall.php`)
* Private requests are moderated like every other request. Until now a request submitted with "Keep my prayer request private" was saved straight as `private`, so it skipped moderation and reached prayer warriors unread, and the private status overwrote the profanity filter's `pending` flag, so a flagged private request went to the prayer team as well. It is now saved as `pending` with `is_public = 0` and goes through the profanity filter; approving it makes it `private` (`Prayer_Request_Query::resolve_status()`), on every approval path: single, bulk, REST and auto-approve (with auto-approve on and nothing flagged it is private at once, as before). (`Submission_Pipeline`, `Prayer_Request_Query::update_status()`)
* The prayed-for email was sent again to requesters whose prayer count had not changed (for example the same "prayed for 8 times" email a week apart). The record of which counts had already been emailed (`intercessor_cron_notified`) was saved only once, after the last email of a run. Sending many emails through SMTP takes long enough for the host to stop the run first, or one mail error ended it; either way nothing was saved, and the next run emailed everyone who had ever been prayed for again. The record is now saved after every email, a run sends at most 25 emails and continues a minute later (filter `intercessor_pray_notification_batch_size`, event `intercessor_pray_notification_continue`), a lock stops two runs overlapping, and an email that throws an error is skipped without stopping the others. (`Cron_Handler`, `Deactivator`)
* `POST /intercessor/v1/requests` failed with a fatal error on every call: `Rest_Api` used `Recaptcha` without importing it. Also, the email argument's `validate_callback` was `is_email`, which WordPress called with the request object as its deprecated second argument. (`Rest_Api`)
* "I prayed" clicks by visitors who are not logged in were stored under `wp_hash( IP | user agent )`, a permanent key that tied every click by one visitor together and could be matched against a known IP address. The key is now an HMAC with a salt that is replaced every day (site time) and not kept (`intercessor_prayed_key_salt` option), so stored keys can't be traced to an address or linked across days. On upgrade, existing guest keys are replaced with random ones; counts are kept. (`Util\Privacy::visitor_key()`, `Privacy::randomise_legacy_visitor_keys()`, `Public_Loader::handle_record_prayer()`, `Upgrader`)
* Notification emails about private requests (status `private` or `is_public = 0`) no longer include the request's subject. The admin new-request email, the requester's received and status-change emails, and the prayed-for notification refer to the request by ID instead. Filterable with `intercessor_redact_email_content`. (`Notifier::should_redact()`, `Cron_Handler`)

### Added
* Answered prayers and praise reports (back from 1.1.0). Requesters mark a request as answered and write a praise report — logged in from the Prayer History block (new AJAX action `intercessor_answer_own_request`), or as a guest with their receipt code from the Manage My Request block (new route `POST /receipt/answer`) — and can mark it not answered again. Moderators do the same from a new "Answered Prayer" box on the request screen. Answered requests stay on the Prayer Wall with an "Answered" badge and their praise report, or "This prayer request has been answered! Thanks for praying." A requester's report is free text shown publicly, so it waits for a moderator like everything else in 1.2.0 (Approve / Reject on the request screen, a "Praise to review" view in the list, and an admin email using the new-request setting), unless Auto-Approve is on and the profanity filter passes it; a changed report is reviewed again; a moderator's own report is approved at once. Rejected requests can't be marked answered by the requester. Every change is written to the status history. Stored in new columns `answered_at`, `praise_report` and `praise_status` (table version 1.0.3) instead of 1.1.0's `answered_prayer` / `praise_report` meta. Template functions `intercessor_is_answered_prayer()` (1.1.0's name) and `intercessor_get_praise_report()` in new `src/functions.php`; action `intercessor_prayer_answered`, `intercessor_praise_report_submitted`; filter `intercessor_answered_prayer_message`. Included in the CSV export, the personal data export, the REST responses (`is_answered`, `praise_report`; public callers see only an approved report) and the suggested privacy policy text. (`Util\Answered_Prayer`, `Admin\Answered_Admin_Handler`, `Request_Self_Service::answer()`, `Notifier::notify_admin_praise_report()`, `Prayer_Request::is_answered()` / `published_praise()`, `templates/blocks/prayer-wall.php`, `user-prayer-history.php`, `templates/admin/request-detail.php`, `Prayer_Request_List_Table`, `prayer-history.js`, `manage-request.js`, `public.css`)
* Sharing choice with no default. The form's "anonymous" and "private" checkboxes are replaced by a required choice — share publicly with my name, share without my name, or prayer team only — listing only what the settings allow ("Show Requester Name", "Allow Anonymous Requests", "Allow Private Requests"; filter `intercessor_share_options`). Shown as radio buttons, or as a dropdown starting at "Please choose…" with the Prayer Form block's new "Show as dropdown" setting (attribute `shareAsDropdown`, off by default). Unticked checkboxes meant a request was published with the person's name unless they opted out; under GDPR Art. 9 publishing a prayer request needs an explicit choice. The server refuses a submission without a valid choice. (`Util\Consent`, `templates/blocks/prayer-form.php`, `Public_Loader::handle_form_submission()`, `public.css`)
* Terms and privacy agreements are checked on the server. When "Show Site Terms" / "Show Privacy Policy" are on and "Require Acceptance of Terms" is on, a submission without the box ticked is refused with 422; until now only the browser's `required` attribute enforced it. (`Consent::collect()`)
* Consent records (restores the requester meta table from 1.1.0). New table `intercessor_requester_meta` (version 1.0.0; created on update). Each submission stores, per requester and request, the sharing choice and each agreement accepted: type, the exact wording and link shown, a SHA-256 fingerprint of them, source (`form` or `rest`) and UTC time, so the site can show what a person agreed to (GDPR Art. 7(1)). Shown in a new "Consent Records" box on the requester's Overview tab. Deleted with the requester (admin delete, retention cleanup, erasure) and dropped on uninstall with data removal. (`Database\Table\Requester_Meta_Table`, `Requester_Meta_Query`, `Consent::record()`, `Consent::history()`, `Submission_Pipeline::run()` new `$consent_records` parameter, `Requester_View`, `Retention_Cleaner`, `Admin_Loader`, `uninstall.php`)
* WordPress privacy tools. Tools → Export Personal Data now includes the requester record, consent records, notes about the requester, every prayer request in every status with its full text, sharing choice, prayer count, moderator note and notes, and an account holder's "I prayed" records. Tools → Erase Personal Data deletes the person's prayer requests (all statuses, with notes, history and counts), then their notes, consent records and requester row, and detaches their account's "I prayed" records (totals stay). A request can be kept with the `intercessor_privacy_erase_request` filter; it is reported as retained and its requester is kept. People are matched only by the email address and the account that has it — nothing else is ever matched. (`Util\Privacy`)
* Suggested privacy policy text under Settings → Privacy, built from the current settings: what is collected, the special-category nature of prayer requests and explicit consent, who can see each sharing choice, consent records, the emails sent, the "I prayed" key, Google reCAPTCHA (only when enabled) and the retention period. (`Privacy::policy_text()`)
* Deleting a WordPress user unlinks their requester row (`wp_user_id = 0`, so a reused ID never inherits it) and detaches their "I prayed" records. Their requests stay and can be erased with the privacy tools. (`Privacy::on_deleted_user()`)
* Receipt codes for guests. A visitor who submits a prayer request without logging in gets a receipt code (`IR-<id>-<22 random characters>`), shown once after submitting with a Copy button and included in the "received" email with a link to the new **Manage My Request** block. With the code they can view the request's status and prayer count, edit it (back to moderation, as for logged-in edits) or withdraw it, without an account. Only an HMAC-SHA256 of the code is stored (new columns `receipt_hash`, `receipt_failures`, `receipt_locked_until`; table version 1.0.2), keyed with a site secret in the `intercessor_receipt_key` option. Ten wrong codes lock a request for an hour; thirty from one IP address in an hour block that address; every failure answers the same 404. Codes never expire; moderators can revoke a code or email the requester a new one from the request screen, without ever seeing it. A **Create page** button under Settings → General → Receipt Codes publishes the management page. Emails link to the selected page when it is published; otherwise to the first published page containing the block, so a link is not silently lost. The setting shows the link emails will use, and says why when there is none (no page selected, page not published or deleted, or page without the block). (`Receipt_Code::manage_page_id()`, `Receipt_Code::manage_page_problem()`) Logged-in edit and withdraw now share their rules with the receipt routes. (`Util\Receipt_Code`, `Util\Request_Self_Service`, `Block\Manage_Request_Block`, `Admin\Receipt_Admin_Handler`, `Rest_Api::handle_receipt()`, `Submission_Pipeline`, `Notifier`, `Public_Loader`, `prayer-form.js`, `manage-request.js`)
* Data retention. A new "Data Retention" section on the Advanced settings tab, off by default. When on, a daily cron event (`intercessor_retention_cleanup`, 03:00 site time) deletes prayer requests in the chosen statuses (rejected; rejected and archived; or all except pending) that have not been changed for the retention period (default 12 months), with their notes, history and prayer counts. Guest requesters left with no requests can be deleted too. Pending requests are never deleted. Runs in batches (200 rows, 10 batches per night, both filterable) and records a summary shown on the settings screen. The event schedules itself on `init`, so sites that update without reactivating get it too, and is removed on deactivation. (`Util\Retention_Cleaner`, `Prayer_Request_Query::get_expired_ids()`, `Requester_Query::get_orphaned_guest_ids()`, `Display_Page`, `Plugin`, `Deactivator`, `uninstall.php`)
* Filters `intercessor_share_options` and `intercessor_privacy_erase_request`.
* Filters `intercessor_redact_email_content`, `intercessor_set_password_url`, `intercessor_export_private_prayers_roles`, `intercessor_retention_statuses`, `intercessor_retention_batch_size` and `intercessor_retention_max_batches`; actions `intercessor_before_retention_delete`, `intercessor_after_retention_cleanup` and `intercessor_before_request_withdrawn`.
* `POST /requests` takes `share` (`public`, `anonymous` or `private`), `accept_terms` and `accept_privacy`. Callers without `edit_prayers` must send a sharing choice and the agreements the site requires, or get 422; `is_anonymous` / `is_private` are still read as the choice when `share` is absent. Moderators entering a request for someone are exempt and no consent is recorded. **Breaking for REST clients that send neither.**
* REST routes `POST /intercessor/v1/receipt/view`, `/receipt/update` and `/receipt/withdraw`; `POST /requests` returns `receipt_code` for guest submissions.
* `Prayer_Request::is_private()` — true for status `private` or `is_public = 0`; shared by the email and export checks.

### Changed
* Anonymous requests: the request screen shows the requester's name to every moderator, marked "Anonymous to the public and prayer team". It was shown only to users with `manage_prayer_settings`, although every moderator could already see the email address and the requester's page. The admin list still shows "[Anonymous]". The "Allow Anonymous Requests" setting description and the suggested privacy policy text say that moderators can still see the name. (`templates/admin/request-detail.php`, `templates/blocks/prayer-form.php`, `Display_Page`)
* `is_public = 0` now records that a request is to be kept private and survives moderation: moving a private request to pending, rejected or archived keeps it, and only a moderator's explicit move from private to approved publishes the request (sets `is_public = 1`). Bulk approve never publishes a private request. In the admin, pending requests to be kept private show a "Keep private" badge and an "Approve as private" button; private requests show "Make public" instead of "Approve". (`Prayer_Request_Query`, `Prayer_Request_List_Table`, `templates/admin/request-detail.php`)
* Editing a private request from the Prayer History block or with a receipt code returns it to pending for review, like any other edit; approval makes it private again. In 1.1.3 an edited private request stayed private without review. (`Request_Self_Service::edit()`)
* The status-change email and `PATCH /requests/{id}/status` report the stored status, which is `private` when a request to be kept private is approved; the REST response now includes `status`. (`Moderation_Handler`, `Bulk_Action_Handler`, `Rest_Api::update_status()`)
* The prayer-count email "Send Hour" and "Send Minute" are now in the site's timezone (Settings → General) instead of UTC, and the run stays on that local time across daylight-saving changes: each run moves the next one back onto the send time if WP-Cron's fixed 24-hour interval has shifted it. On upgrade the saved UTC time is converted using the site's current UTC offset, so the email keeps going out at the same moment, and the event is rescheduled. (`Cron_Handler::next_run_timestamp()`, `Cron_Handler::realign_next_run()`, `Upgrader::convert_send_time_to_site_time()`, `Display_Page`)

### Fixed
* The prayed-for notification email ended with a literal `\n` instead of a line break before the site name. (`Cron_Handler::email_body()`)

### Translations
* German, Spanish, French, Italian and Brazilian Portuguese are complete: 725 of 728 strings in each (the plugin URI, author name and author URI are left as they are). This covers the 229 strings new in 1.2.0, the 150 older strings that had no translation, and the 119 older drafts marked fuzzy, which were translated again rather than approved as they were. Forms of address follow the existing translations: formal in German and French, informal in Spanish, Italian and Brazilian Portuguese. "Praise report" is translated as Zeugnis, testimonio, témoignage, testimonianza and testemunho; the "Manage My Request" block name stays in English because block titles are not translated.
* The requester note placeholder showed a literal `\xe2\x80\xa6` instead of "…" (an escape inside single quotes). (`Requester_View`)

### Development
* Integration tests run in CI. New `.github/workflows/tests.yml`: `php -l` on PHP 8.0 to 8.4, the unit suite on PHP 8.1 to 8.4, and the integration suite against MySQL 8.0 on WordPress 6.3 with PHP 8.0 (oldest supported) and WordPress 7.1 with PHP 8.3. New `composer.json` (development tools only: PHPUnit 9.6, PHPUnit Polyfills, `wp-phpunit/wp-phpunit`, `roots/wordpress-no-content`), `phpunit-integration.xml.dist` and `tests/wp-tests-config.php` (database settings from the environment). The 1.1.3 changelog listed a workflow and `composer.json` that were not in the v1.1.3 tag.
* Neither suite could run: `tests/bootstrap-integration.php` began with `defined( 'ABSPATH' ) || exit;` and `tests/bootstrap-unit.php` loaded plugin files before defining `ABSPATH`, so PHPUnit exited silently; `phpunit.xml.dist` was invalid XML (a comment contained `--`); and a stale starter-kit `phpunit.xml`, which PHPUnit reads first, pointed at a missing bootstrap. All fixed, `phpunit.xml` removed. Unit: 193 tests pass; integration: 123 tests pass on WordPress 6.3 and 7.1, 63 of them new for 1.2.0 (receipt codes and routes, private moderation, submission pipeline, retention, consent, REST submissions, privacy tools, answered prayers, the Prayer Form sharing choice, prayed-for emails).
* Fixed test stubs (`sanitize_key()` dropped capitals, `sanitize_text_field()` kept script contents, `esc_attr()` missing) and three tests that no longer matched the code (`bulk_update_status()` returns IDs; an unticked checkbox is stored as `'0'`; `get_array()` splits a comma-separated string).
* `Query::add_item()` (bundled BerlinDB) refuses a row with no columns instead of inserting an empty record.
* `vendor/`, `phpunit-integration.xml.dist` and other development files are excluded from the release zip and the WordPress.org upload.

## v1.1.3 (2026)

### Security
* `GET /intercessor/v1/requests/{id}` and `GET /intercessor/v1/requests/{id}/history` were returning pending, rejected and archived prayer requests to unauthenticated visitors. Callers without the `edit_prayers` capability now receive only approved, public requests; anything else answers 404. Serves the same rule to both endpoints via a shared `can_view_request()` helper. (`Rest_Api`)
* The public history response no longer leaks the moderator's WordPress user ID. The previous `unset()` named a `moderator_id` key that does not exist, so `actor_user_id` was exposed; public responses are now built from the `PUBLIC_HISTORY_FIELDS` allow-list. (`Rest_Api`)
* Accounts created through the prayer form can no longer log in until the email address is confirmed. `Registration_Handler` hooks `wp_authenticate_user` and refuses a pending account — the password is verified first so the message is only shown to someone who knows it. Completing a password reset also confirms the address, so an expired confirmation link is not a lock-out. On upgrade from before 1.1.3, existing sessions of pending accounts are ended. (`Registration_Handler`, `Upgrader`)
* Logged-in users can no longer submit a prayer request under a different email address. `Submission_Pipeline::run()` substitutes the account email; moderators (`edit_prayers`) are exempt so they can still file a request on someone else's behalf over REST. (`Submission_Pipeline`)
* Added an hourly per-IP submission limit. The per-email limit alone could be bypassed by changing the address on each request, which left the moderation queue and admin inbox open to a script. Default 20 per hour, filterable with `intercessor_max_requests_per_ip_per_hour`; setting "Max Requests Per Email / Day" to 0 disables both limits. REMOTE_ADDR only — forwarded-for headers are not consulted. (`Rate_Limiter`, `Submission_Pipeline`)
* CSV exports now neutralise cells that a spreadsheet would run as a formula (strings starting with `=`, `+`, `-`, `@`, tab or carriage return get an apostrophe prefix). (`Abstract_Exporter::neutralise_formula()`)

### Fixed
* Bulk status changes were still emailing requesters whose request was already in the target status. The 1.1.2 fix had no effect because `Query::update_item()` reports a no-op write as a successful update; `bulk_update_status()` now reads each row and skips it when the status would not change, so no email and no history entry is written for unchanged requests. (`Prayer_Request_Query::bulk_update_status()`, `Bulk_Action_Handler`)
* The single-request status form was emailing the requester when the same status was saved again (for example to record a moderator note). `Moderation_Handler` now compares the current status before notifying. (`Moderation_Handler`)
* "Prevent Duplicate Requests" was comparing every submitter against the first requester in the database. `has_duplicate_subject()` passed a `fields` argument the query class does not implement and cast the returned row object to int, which always produced 1. Fixed by reading the ID off the row. (`Requester_Query::has_duplicate_subject()`)
* Notes added through the admin were always saved as private. Both handlers read the "Private (admin only)" checkbox with a default of `true`, but a browser does not submit an unticked checkbox, so the default was always returned. Both handlers now test for the key's presence. (`Note_Handler::handle_add()`, `Requester_Note_Handler::handle_add()`)
* Accounts created through the prayer form were never linked to their requester record. The Prayer History block, which looks requesters up by `wp_user_id`, always showed an empty history for these users, and the admin "resend confirmation" / "confirm manually" actions never appeared for them. New accounts are now linked when created; an existing guest row is linked when its owner submits while logged in with that email; and existing rows are repaired once on upgrade. (`Requester_Query::link_to_user()`, `Registration_Handler`, `Upgrader`)
* Dates and times were shown in UTC on the Prayer Wall, Prayer History and admin screens, and report periods (`today`, `this week`, `this month`) and the daily and weekly charts bucketed stored UTC values as if they were local calendar days. Storage stays UTC; conversion happens at the edges through a new `Local_Time` helper (`format()`, `to_utc()`, `utc_offset_seconds()`), and `Date::period_boundaries_utc()` gives report WHERE clauses boundaries in the same zone as the column. Daily and weekly grouping shifts the column by the site's current UTC offset before `DATE()`, `WEEK()` and `YEAR()`. (`Util\Local_Time`, `Database\Queries\Date`, `Prayer_Request_Stats`)
* Editing your own private prayer request was turning it into a pending request. Private requests now stay private; other requests return to pending through `update_status()` so the change is written to the history; edited text runs through the profanity filter. The JSON response reports the resulting status so the Prayer History block badge updates correctly. (`Public_Loader::handle_update_own_request()`)
* `Rest_Api::update_status()` did not notify the requester — the admin screens did, which meant the same moderation action sent an email or not depending on which path was used. The endpoint now calls `Notifier::notify_status_change()` when the status actually changed, and returns 404 instead of 500 for an unknown request. (`Rest_Api::update_status()`)
* `uninstall.php` was deleting options named `db_version_intercessor_<table>`, but the table layer stores them as `intercessor_<table>_db_version`. The six options were never removed on uninstall. (`uninstall.php`)

### Added
* `Request::get_signed_int()` was already shipped in 1.1.2. This release adds `Util\Local_Time` (UTC↔site-timezone conversion and offset helpers) and `Util\Rate_Limiter::is_client_allowed()` / `record_client_submission()` for per-client limiting. (`Util\Local_Time`, `Util\Rate_Limiter`)
* `Database\Queries\Date::period_boundaries_utc()` — UTC counterpart of `period_boundaries()`, for WHERE clauses against UTC date columns.
* Unit and integration test coverage for the behaviour changed in this release: `tests/Unit/Tools/Abstract_ExporterTest.php`, `tests/Integration/Http/Rest_ApiTest.php`, `tests/Integration/Util/Registration_HandlerTest.php`, plus new cases in `Rate_LimiterTest`, `Requester_QueryTest` and `Prayer_Request_QueryTest`.
* `composer.json` for development and test tooling, plus `.github/workflows/tests.yml` running `php -l` on every file for PHP 8.0–8.4 and the unit suite on 8.2–8.4.

### Changed
* The custom-table data layer is now described accurately as a BerlinDB-style implementation written for Intercessor, not as bundled BerlinDB. File headers under `src/includes/berlindb/`, `readme.txt`, `README.md`, `wiki/Architecture.md` and `wiki/Database-Schema.md` updated; the Architecture page lists the differences from upstream BerlinDB that matter when writing queries. The namespace, directory and translatable "Bundled BerlinDB library" error string are left as they are.
* The `.gitignore` now excludes `/dist` and `/phpunit.xml`; the packaging script excludes `vendor`. The committed `dist/intercessor-1.1.1.zip` is no longer tracked.

### Removed
* The stale `phpunit.xml` (left over from another project, pointing at `tests/bootstrap.php` and `src/` paths that do not exist here) that was overriding `phpunit.xml.dist`.

---

## v1.1.2 (2026)

### Fixed
* Bulk status-change action was sending notification emails to all selected requesters even when their request was already in the target status. Notifications now go only to requesters whose status was actually changed. (`Bulk_Action_Handler`, `Prayer_Request_Query::bulk_update_status()`)
* `Request::input()` was returning an empty string instead of the caller's `$default` when a POST or GET key was present but submitted with a blank value. Because all input is pre-sanitized to strings in the constructor, the previous null-coalescing logic never reached `$default` for blank fields.
* `Rest_Api::create_request()` was allocating a redundant `Request` object solely to read the visitor's IP address for reCAPTCHA verification. `REMOTE_ADDR` is now read directly from `$_SERVER`.
* The `intercessor-prayer-form` script was registered with a hardcoded date suffix appended to the version string (`INTERCESSOR_VERSION . '-20260514-form'`), making its browser cache key inconsistent with every other plugin asset. Corrected to use `INTERCESSOR_VERSION` alone.

### Added
* `Request::get_signed_int()` — a signed-integer accessor using `intval()` for input fields that may legitimately carry a negative value. `get_int()` continues to use `absint()` for primary keys and page numbers; its docblock now explicitly states the unsigned-only behaviour.

### Changed
* Docblocks in `Public_Loader::handle_form_submission()` and `Rest_Api::create_request()` updated to reference `Submission_Pipeline::run()` — the actual delegation target since 1.0.1 — and to include the duplicate-subject check in the list of pipeline steps performed.
* Inline comment in `Upgrader` corrected to remove a forward reference to the then-unreleased version `1.1.2`.

### Removed
* `src/Http/Submission_Service.php` — dead class with zero call sites. Both `Public_Loader` and `Rest_Api` have always called `Submission_Pipeline::run()` directly. `Submission_Service` was also missing the duplicate-subject check, making it a silent regression risk if ever wired in.
* `src/Loader.php` — legacy bootstrap singleton superseded by `Plugin.php` in 1.1.0 and no longer referenced anywhere. `Loader` also lacked the `Upgrader::maybe_upgrade()` call introduced in 1.1.1, so accidentally restoring it would have silently broken capability re-sync on in-place upgrades.

---

## v1.1.1 (2026)

### Added
* Redesigned Prayer Requests page for prayer warriors: a read-only list of approved and private requests showing the full message (messages over 100 words collapse behind a "Read full request" dropdown), with "I prayed for this" as the only action.
* Prayer warriors can now record prayers from the admin list.
* Screen Options (items per page and column toggles) on the Prayer Requests and Requesters admin lists.
* "I prayed for this" on the admin Prayer Requests list and request detail view, including private requests; the prayed-for notification email now covers private requests too.
* Content preview beneath each subject in the admin Prayer Requests list, and status buttons that match each request's current status.
* Contextual Help tabs on the Prayer Requests page, with separate content for prayer managers and prayer warriors.
* Upgrade routine that re-syncs roles and capabilities on in-place updates — no deactivate/reactivate needed.

### Changed
* Narrowed the Prayer Warrior role: it no longer has `edit_prayers`, report viewing, or CSV export. Warriors use the new read-only Prayer Requests list instead.
* Prayer warriors no longer see requester email addresses, the names of anonymous requesters, moderation controls, or links to the request and requester detail screens.
* Enforced the `read_private_prayers` capability (previously defined but unused).

### Fixed
* Duplicate "Prayer Requests" menu entry appearing for users who can both moderate and read private requests.
* `Admin_Loader::intercessor_is_admin_page()` returning an undefined variable.
* `Admin_Loader::get_admin_current_screen()` calling a method that does not exist.

---

## v1.1.0 (2026)

### Added
* Single prayer request detail page in admin with notes panel and live prayer count.
* Prayer-level notes with optional private flag — notes are visible only to administrators when marked private.
* Anonymous prayer recording — non-logged-in visitors can now use the Prayer Wall "I prayed for this" button.
* Admins can now add a prayer request from the prayer list page on behalf of themselves or others.

### Changed
* Prayed-count tracking — repeat interactions by the same user or visitor increment a running counter rather than inserting duplicate rows.
* Notification cron job reschedules automatically when the frequency or send time is changed in Settings, without requiring plugin reactivation.
* Internal: centralised settings schema into a dedicated Registry class for consistency across Renderer, Sanitizer, and Settings Exporter.

### Fixed
* Missing class imports in `Admin_Loader` that caused fatal errors when moderating, performing bulk actions, or managing prayer notes.

---

## v1.0.1 (2026)

### Added
* Private prayer request option on the submission form — private requests are visible only to administrators and never appear on the Prayer Wall.
* Duplicate request prevention — blocks resubmission of the same subject line by the same requester.
* Status filter bar on the admin Prayer Requests list (All / Pending / Approved / Rejected / Archived / Private).

### Changed
* Redesigned the Prayer History block — guest login prompt is now a styled card with icon; authenticated view uses a card-per-request layout showing status, date, prayer count, and inline edit/delete actions.

### Fixed
* "Settings saved." notice not appearing after saving settings.
* Double blank lines throughout PHP source files.

---

## v1.0.0 (2026)

* Initial release.
