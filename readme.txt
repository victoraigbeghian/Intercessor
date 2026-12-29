=== Intercessor – Prayer Requests & Prayer Wall for Churches ===
Contributors:      shepherd365
Tags:              prayer, prayer requests, church, ministry, testimony
Requires at least: 6.3
Tested up to:      7.2
Requires PHP:      8.0
Stable tag:        1.3.0
License:           GPL-2.0-or-later
License URI:       https://www.gnu.org/licenses/gpl-2.0.html

Add a prayer request form and prayer wall to your church website. Give volunteers a team dashboard and let guests follow up without an account.

== Description ==

**From prayer requests to answered prayers**

Intercessor is a free WordPress plugin for churches and ministries. Add a prayer request form to your website, review requests before sharing them, and give volunteers a place to pray together.

Visitors can choose to share a request publicly with their name, publicly without their name, or with the prayer team only. Your church decides which choices to offer. Guests can return with a private receipt code to update a request or share a praise report without creating an account.

[Quick Start](https://www.intercessorwp.com/getting-started/quick-start) | [Private requests](https://www.intercessorwp.com/user-guide/private-requests) | [Documentation](https://www.intercessorwp.com/)

**What's new in 1.3.0**

* **Ministry Setup** creates or reuses the request form, Prayer Wall, and Prayer Dashboard. You can also add a Prayer Team page and send a test email.
* **Prayer Team dashboard** gives authorized volunteers a page on your church website where they can filter requests and record that they prayed without opening the WordPress admin area.
* **Prayer Dashboard** brings signed-in request history and guest receipt lookup together. Existing receipt links still work.
* **Answered prayers** now stay on the Prayer Wall for public requests. Visitors can expand an approved praise report to read the update.
* **Request categories and email templates** let your church organize requests and customize notification subjects and messages.

**See Intercessor in use**

[Visit Waymaker Ministry's prayer page](https://www.waymakerministry.org/prayer-request/) to see how a ministry welcomes prayer requests. This is a working ministry. Please use your own test site for sample submissions.

**Receive and review requests**

* Add the Prayer Form block to a page or post. Accept guest requests, require sign-in, or offer automatic account registration.
* Ask visitors to accept your terms and privacy policy. Intercessor records their sharing choice and the wording of the agreements they accept.
* Review requests individually or in bulk. Approve, reject, mark private, archive, or restore them. A team-only request stays off the public Prayer Wall when approved.
* Limit repeated submissions, flag prohibited words for review, or enable optional Google reCAPTCHA protection.
* Keep notes on requests and requesters, review status changes, and link requester records to WordPress accounts.

**Help people follow up**

* Visitors can select "I prayed for this" on the Prayer Wall. Requesters can receive email updates about prayer activity and status changes.
* Signed-in users can review their own requests on the Prayer Dashboard. Guests use a receipt code for one request at a time.
* Requesters can mark a prayer as answered and submit a praise report. Moderators review praise reports before publication unless automatic approval is enabled.

**Choose who can see and manage requests**

* **Prayer Warriors** (`prayer_warrior`) can read approved requests, including team-only requests. They can also record that they prayed. The role does not grant access to moderation, settings, reports, or CSV exports.
* **Prayer Managers** (`prayer_manager`) can review and moderate requests, manage settings, view reports, and export permitted data. Only administrators can include private requests in CSV exports by default.
* **Requesters** (`requester`) can follow up on their own requests without receiving any prayer management permissions.

**Reports and integrations**

Review prayer activity, schedule email summaries, and export requests, requesters, prayer counts, and settings as CSV files. Intercessor stores its records in your WordPress database and includes a REST API for integrations.

== Installation ==

1. In WordPress, open **Plugins → Add New Plugin**, search for **Intercessor**, and select **Install Now**. You can also upload the plugin ZIP or copy the `intercessor` folder to `/wp-content/plugins/`.
2. Activate Intercessor. As a site administrator, open the Intercessor dashboard and select **Ministry setup** if the wizard does not open automatically.
3. Select **Prayer Team** if you want a separate page for volunteers. Choose **Create ministry pages** to publish or reuse the request form, Prayer Wall, and Prayer Dashboard. Setup keeps existing published pages with the matching blocks and preserves their URLs.
4. Review sharing choices, moderation, notifications, and spam protection under **Intercessor → Settings**. Use **Send test email** in the wizard to check email delivery.
5. Assign the **Prayer Warrior** role only to trusted volunteers authorized to read private requests. Ask them to sign in to use the Prayer Team page.
6. On a test site, submit one public request and one team-only request. After approval, check the Prayer Wall while signed out and the Prayer Team page as a volunteer. Only the public request should appear on the wall.

To build pages manually, use the included Gutenberg blocks or page patterns. The Prayer History block provides the Prayer Dashboard. Existing Manage My Request pages and receipt links continue to work.

Enable optional categories under **Settings → General**. Keep the category ID when renaming a label. Under **Settings → Notifications**, leave a template field blank to keep its standard text. Intercessor adds receipt codes and management links automatically.

== Frequently Asked Questions ==

= Who can see a private prayer request? =

Choosing **Prayer team only** keeps a request off the public Prayer Wall. Administrators and Prayer Managers can review it. Once approved, it is also visible to authorized Prayer Warriors. Pending, rejected, and archived requests stay off the Prayer Team dashboard.

= What can a Prayer Warrior do? =

Prayer Warriors can sign in, filter approved public and private requests, and select "I prayed for this". The dashboard hides requester contact fields and anonymous names. Remind visitors that anyone who can read the message can see personal details they type into it.

By default, Prayer Warriors cannot moderate requests, change settings, view reports, or export data. Prayer Managers can perform those tasks. Including private requests in a CSV export also requires `export_private_prayers`, which only administrators receive by default.

= What is the difference between anonymous and private requests? =

An anonymous public request can appear on the Prayer Wall after approval. The requester's name is hidden from the public and prayer volunteers, but moderators can see it. A private request stays off the wall entirely.

= Can guests submit and follow up on a request without an account? =

Yes, by default. Guests can enter their private receipt code on the Prayer Dashboard to check, edit, or withdraw a request, mark it answered, or submit a praise report. New and reissued codes expire after 90 days. Keep the code private.

To require an account, enable **Settings → General → Require Login to Submit**. You can also enable automatic registration for guest submitters.

= Where are prayer requests stored? =

Intercessor stores plugin records in seven dedicated WordPress tables prefixed with `{prefix}intercessor_`. Account registration also uses the standard WordPress user tables. Notifications and confirmations use the site's WordPress mail delivery setup. Depending on the enabled notifications, the mail provider may receive names, email addresses, prayer subjects and receipt codes. The optional reCAPTCHA integration is described below.

= How does the profanity filter work? =

Intercessor holds requests that contain prohibited words for review. A moderator can see which terms matched and decide whether to approve or reject the request.

= What are requester notes? =

Staff can add notes about a person separately from notes about a particular request. Open the requester record and select **Notes** to review them. These notes stay off the public Prayer Wall.

= What can I export before uninstalling? =

Use **Intercessor → Tools** to download the available CSV exports. Settings CSVs contain saved, registered settings, excluding passwords and secret keys. Detailed prayer-count CSVs exclude guest identifiers. Enable **Delete All Data on Uninstall** in **Settings → Advanced** to remove the plugin tables and invalidate all receipt codes.

= How are large reports and prayer histories displayed? =

The Prayer History block shows up to 20 of your requests per page. Use Older requests and Newer requests to move through your history.

Bulk CSV downloads read records in batches. The aggregated prayer-count CSV is ordered by prayer request ID. The detailed prayer-count CSV is ordered by actor record ID. A download has a fixed upper record boundary and can reflect edits or deletions that happen while it runs.

= How are guest receipts and personal data exports handled? =

Codes issued before 1.3.0 continue to work until the code is reissued or revoked, or the request is deleted. Keeping the tables on uninstall preserves the ability to verify existing codes after reinstalling.

WordPress personal-data exports include the subject's submitted request text and consent records. Staff notes may contain information about other people. Review them as part of the site's privacy request process before releasing any applicable material. A site integration can supply reviewed excerpts with the `intercessor_reviewed_privacy_note` filter, scoped to the requester email, note type and record ID.

= Do I need to run a build step for the Gutenberg blocks? =

No. The editor scripts are pre-compiled and included in the plugin. Simply activate and the blocks are ready to use.

= Who can use the REST API? =

Public visitors can read approved public requests and their public history. Submissions follow your site’s sign-in rules. Changing a request’s status, managing notes, and listing requesters require the `edit_prayers` capability.

= What happens to duplicate data during a database upgrade? =

The database must support InnoDB and indexed stored generated columns. Before adding uniqueness constraints, Intercessor reconciles existing duplicates in batches. Equivalent requester rows retain their prayer requests, staff notes and consent records. Equivalent prayer-count rows retain their total and first and last interaction dates.

An address on its own does not establish that different records belong to the same person. Requester groups with conflicting details or ambiguous account links stay separate and appear under **Intercessor → Requesters → Needs identity review**. These rows remain available to authorized staff and are excluded from automatic account matching and personal data disclosure. Review the underlying records before assigning an identity, exporting information, or erasing it.

== Screenshots ==

1.	Prayer Form block on the front end.
2.	Prayer Wall block with "I prayed for this" counters.
3.	Dashboard with an overview of prayer activity and requests awaiting moderation.
4.	Admin prayer requests list with status filters, search, and bulk actions.
5.	Add Prayer Request screen for recording a request on behalf of another person.
6.	Prayer History login.
7.	Requester detail page with profile and stats.
8.	Settings: General tab with submission and approval rules.
9.	Prayer Reports.
10.	Import / Export tools.

== Source Code & Development ==

The full source code for Intercessor is publicly available on GitHub:
[https://github.com/victoraigbeghian/intercessor](https://github.com/victoraigbeghian/intercessor)

The Gutenberg block editor scripts in `assets/js/blocks/` are built from their unminified source files in `src/blocks/` (also included in this plugin) using webpack. To rebuild the blocks from source:

1. Clone the repository or extract the plugin.
2. Run `npm install` to install build dependencies.
3. Run `npm run build` to compile the block scripts.

Other JavaScript files in `assets/js/public/` and `assets/js/admin/` are hand-written and shipped unminified.

== Changelog ==

= 1.3.0 =
* Revision 1 improves setup validation, database queries and CSV streaming and updates compatibility for WordPress 7.2.
* Added Ministry Setup and Gutenberg page patterns. The wizard creates a Prayer Dashboard or reuses the site's existing prayer history page.
* The Prayer Dashboard brings signed-in request history and guest receipt lookup together. Existing Manage My Request pages and receipt links still work.
* Added an optional frontend Prayer Team dashboard, request categories, and editable plain-text notification templates.
* Updated prayer form fields and menus to share the same responsive styling and keyboard focus treatment.
* Answered requests stay on the Prayer Wall and show the answered status in place of the prayer button. Approved praise reports can be expanded.
* Prayer history loads in pages and bulk CSV downloads stream in batches.
* Strengthened private request handling and data integrity, including database uniqueness checks and cleanup of duplicate requester and prayer-count records.

= 1.2.0 =
* New: answered prayers and praise reports are now possible. Requesters can mark a request as answered and share a praise report from Prayer History, or with their receipt code on the Manage My Request page; moderators can too, from the request screen. Answered requests show an "Answered" badge and the praise report on the Prayer Wall. Praise reports are reviewed before they are shown, unless Auto-Approve is on.
* New: people choose how their prayer request may be shared — publicly with their name, without their name, or for the prayer team only — and there is no default. The old "anonymous" and "private" checkboxes are gone. Only the choices your settings allow are listed, as radio buttons or, with the Prayer Form block's "Show as dropdown" setting, as a dropdown.
* New: what each person agreed to (their sharing choice, your terms and your privacy policy, with the exact wording shown) is recorded with their request and shown on the requester's page. Required agreements are now checked by the server, not only the browser.
* New: Tools → Export Personal Data and Erase Personal Data now include Intercessor. Export covers the person's requests in full, their notes and consent records; erasure deletes their requests and records.
* New: suggested privacy policy text for Intercessor under Settings → Privacy.
* Privacy: "I prayed" clicks by visitors who are not logged in are no longer stored under a permanent fingerprint of their IP address; existing fingerprints are replaced when you update. Deleting a WordPress user now unlinks their requester record.
* Fixed: the "your prayer request has been prayed for" email could be sent again and again with the same count. It is now sent only when the count goes up.
* Fixed: submitting a prayer request through the REST API (`POST /intercessor/v1/requests`) failed with an error. REST submissions now need a `share` choice and the agreements your site requires.
* Security: private prayer requests now wait for moderation like any other request. Before, they skipped moderation and went straight to your prayer team, even when the profanity filter had flagged them. Approving a request the person asked to keep private makes it private; pending ones show a "Keep private" badge. With Auto-Approve on, they still become private straight away unless flagged. Editing a private request sends it back for review.
* New: receipt codes. Visitors who submit a prayer request without an account get a private code, on screen and in their confirmation email, that lets them check, change or withdraw their request on a new "Manage My Request" page. Create the page under Settings → General → Receipt Codes. Codes are stored in a form nobody can read back; moderators can revoke a code or send the requester a new one.
* Security: the prayer form no longer asks for a password when creating an account. The person confirms their email address and then chooses a password on the WordPress set-password screen, so nobody can register someone else's address with a password of their own. The "Generate Password for New Users" setting is removed. Accounts still awaiting confirmation when you update get a new random password; their confirmation link still works.
* Security: emails about private prayer requests no longer include the request's subject; they refer to the request by its number instead.
* Security: exporting private prayer requests now needs its own permission, `export_private_prayers`, which only administrators have by default. Other users' exports leave private requests out, and the prayed-counts export shows "[Private]" instead of their subject. Prayer managers lose the ability to export private requests unless you grant it with the `intercessor_export_private_prayers_roles` filter.
* New: data retention (Settings → Advanced → Data Retention, off by default). Deletes rejected and archived requests, or any status except pending, once they have not been changed for a set number of months (default 12), along with their notes, history and prayer counts. Runs once a day.
* "Confirm manually" on the requester screen now emails the user a link to set their password.
* Changed: the anonymous checkbox on the form now says plainly that the name is hidden from the public and the prayer team but not from church staff, and every moderator sees the name on the request screen.
* Changed: the prayer-count email send time is now your site's local time instead of UTC, and stays on that time when the clocks change. Your saved send time is converted when you update, so emails keep arriving when they do now.
* Fixed the prayed-for email showing a literal "\n" before the site name.
* Translations: German, Spanish, French, Italian and Brazilian Portuguese are now complete.

= 1.1.3 =
* Fixed unchecking a checkbox on the Settings screen not saving — Show Site Terms, Show Privacy Policy, Require Acceptance of Terms, and every other checkbox now stay unticked after save. Reported by @nicolvvw on wordpress.org.
* Fixed marking a prayer request `private` from the admin leaving the `is_public` flag on; private rows now also drop the public-visibility flag, and moves out of private restore it.
* Security: `GET /intercessor/v1/requests/{id}` and `GET /intercessor/v1/requests/{id}/history` returned pending, rejected and archived prayer requests to unauthenticated visitors. Callers without the `edit_prayers` capability now receive only approved, public requests; anything else answers 404.
* Security: the public history response no longer includes the moderator's WordPress user ID (`actor_user_id`). Public responses are now built from an allow-list of fields.
* Security: accounts created through the prayer form can no longer log in until the email address is confirmed. The pending flag was previously shown in the admin but never checked at login. Completing a password reset also confirms the address, so an expired confirmation link does not lock anyone out.
* Security: logged-in users can no longer submit a prayer request under a different email address. The server now uses the account email; the form field was only read-only in the browser.
* Security: added an hourly submission limit per IP address (20 by default, filterable with `intercessor_max_requests_per_ip_per_hour`). The existing per-email limit could be bypassed by changing the email address on each submission. Setting "Max Requests Per Email / Day" to 0 disables both limits.
* Security: CSV exports now neutralise cells that a spreadsheet would run as a formula (values starting with `=`, `+`, `-` or `@`).
* Fixed bulk status changes still emailing requesters whose request was already in the target status. The 1.1.2 fix had no effect because the database layer reports a no-op write as a successful update; unchanged requests are now skipped before the update and no history entry is written for them.
* Fixed the single-request status form emailing the requester when the same status was saved again, for example to record a moderator note.
* Fixed "Prevent Duplicate Requests" comparing every submitter against the first requester in the database. Genuine duplicates from other requesters were accepted, and unrelated submitters were blocked from reusing a subject the first requester had used.
* Fixed notes always being saved as private from the admin forms. Unticking "Private (admin only)" now saves a shared note, on both prayer requests and requesters.
* Fixed accounts created through the prayer form never being linked to their requester record. Those users saw an empty Prayer History, could not edit or delete their own requests, and did not show the "resend confirmation" and "confirm manually" actions in the admin. New accounts are now linked when created, an existing guest record is linked when its owner submits while logged in, and existing records are repaired once on upgrade.
* Fixed dates and times being shown in UTC instead of the site timezone on the Prayer Wall, Prayer History, and admin screens.
* Fixed report periods ("today", "this week", "this month") and the daily and weekly charts using UTC days. Requests submitted near midnight were counted in the wrong day, week or month.
* Fixed editing your own private prayer request turning it into a pending request. Private requests now stay private, edits to other requests are recorded in the status history, and edited text is checked by the profanity filter.
* Fixed status changes made through the REST API not notifying the requester, unlike the admin screens. The endpoint also answers 404 instead of 500 for a request that does not exist.
* Fixed uninstall leaving six table-version options behind in `wp_options`.

= 1.1.2 =
* Fixed bulk status-change action sending notification emails to all selected requesters even when their request was already in the target status — notifications now go only to requesters whose status was actually changed.
* Fixed `Request::input()` returning an empty string instead of the caller's `$default` when a key is present in POST or GET but submitted with a blank value.
* Added `Request::get_signed_int()` for fields that may carry a negative integer; `get_int()` continues to use `absint()` and its docblock now makes the unsigned-only behaviour explicit.
* Fixed `Rest_Api::create_request()` allocating a redundant request object solely to read the visitor's IP address for reCAPTCHA verification.
* Fixed the `intercessor-prayer-form` script being registered with a hardcoded date suffix in its version string, making its cache key inconsistent with every other plugin asset.
* Updated docblocks in the AJAX form handler and REST API to reference `Submission_Pipeline::run()` — the actual delegation target since 1.0.1.
* Removed dead code: `src/Http/Submission_Service.php` (never called; `Submission_Pipeline` is the active submission path) and `src/Loader.php` (legacy bootstrap superseded by `Plugin.php` in 1.1.0).

= 1.1.1 =
* Redesigned the Prayer Requests page for prayer warriors: a read-only list of approved and private requests showing the full message (messages over 100 words collapse behind a "Read full request" dropdown), with "I prayed for this" as the only action.
* Prayer warriors no longer see requester email addresses, the names of anonymous requesters, moderation controls, or links to the request and requester detail screens.
* Prayer warriors can now record prayers from the admin list.
* Narrowed the Prayer Warrior role: it no longer has edit_prayers, report viewing or CSV export. Warriors use the new read-only Prayer Requests list instead.
* Added Screen Options (items per page and column toggles) to the Prayer Requests and Requesters admin lists.
* Added "I prayed for this" to the admin Prayer Requests list and request detail view, including private requests; the prayed-for notification email now covers private requests too.
* Added a content preview beneath each subject in the admin Prayer Requests list, and status buttons that now match each request's current status.
* Added contextual Help tabs to the Prayer Requests page, with separate content for prayer managers and prayer warriors.
* Enforced the read_private_prayers capability (previously defined but unused).
* Added an upgrade routine that re-syncs roles and capabilities on in-place updates; no deactivate/reactivate is needed.
* Fixed a duplicate "Prayer Requests" menu entry for users who can both moderate and read private requests.
* Fixed Admin_Loader::intercessor_is_admin_page() returning an undefined variable, and get_admin_current_screen() calling a method that does not exist.

= 1.1.0 =
* Added single prayer request detail page in the admin — moderators can view all request details, add private or public notes, and see the live prayer count in one place.
* Added prayer-level notes with optional private flag — notes are visible only to administrators when marked private.
* Added anonymous prayer recording — visitors who are not logged in can now use the "I prayed for this" button on the Prayer Wall; interactions are tracked by a session fingerprint and counted toward the prayer total.
* Improved "I prayed for this" tracking — repeat interactions by the same user or visitor increment a running count rather than inserting duplicate rows.
* Notification cron job now reschedules automatically when the frequency or send time is changed in Settings, without requiring plugin reactivation.
* Internal: centralised settings schema into a dedicated Registry class for consistency across Renderer, Sanitizer, and Settings Exporter.
* Fixed missing class imports in Admin_Loader that would have caused fatal errors when moderating, performing bulk actions, or managing prayer notes.
* Admins can now add prayer request from the prayer list page for themselves or for others.

= 1.0.1 =
* Added "Keep my prayer request private" option on the submission form. Private requests were kept off the public Prayer Wall.
* Added "Prevent Duplicate Requests" setting to block resubmission of the same subject line by the same requester.
* Added status filter bar (All / Pending / Approved / Rejected / Archived / Private) to the admin Prayer Requests list.
* Fixed "Settings saved." notice not appearing after saving settings.
* Fixed double blank lines throughout PHP source files.
* Redesigned the Prayer History block — guest login prompt is now a styled card with icon; authenticated view replaced the data table with a card-per-request layout showing status, date, prayer count, and inline edit/delete actions.

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.3.0 =
Ministry Setup can create or reuse your Prayer Dashboard. Existing prayer history and receipt URLs continue to work after upgrading.

= 1.2.0 =
Privacy release. The form asks how each request may be shared and records consent; private requests wait for moderation. Guests get a receipt code: create the Manage My Request page under Settings > General. Review the suggested privacy policy text. REST clients must send `share`.

= 1.1.3 =
Security and bug-fix release. Unpublished requests are no longer readable through the REST API. Accounts that never confirmed their email are logged out and must confirm or reset their password. Dates now follow the site timezone. Update recommended.

= 1.1.2 =
Bug fixes: bulk moderation no longer sends spurious notification emails to requesters whose status did not change. Input handling and reCAPTCHA IP detection corrected. Dead code removed. No database changes; no action required on upgrade.

= 1.1.1 =
Prayer Warriors now have read-only access to approved and private Prayer Requests, with no requester contact details. They can no longer moderate, report, or export requests. Capabilities re-sync on update. Adds Screen Options and contextual Help.

== External Services ==

This plugin optionally integrates with Google reCAPTCHA to protect the prayer request submission form from spam and automated submissions. This integration is entirely optional and disabled by default. It can be enabled and configured under Settings → reCAPTCHA.

**What data is sent and when:**
When reCAPTCHA is enabled, the visitor's browser loads Google's script on the enabled prayer form or history page and connects directly to Google. For verification, the WordPress server sends Google's `siteverify` API the response token, the site secret and the visitor's IP address when available. Prayer request text is kept out of the verification payload.

**Service provider:**
Google reCAPTCHA is provided by Google LLC.
- Terms of Service: https://policies.google.com/terms
- Privacy Policy: https://policies.google.com/privacy
- reCAPTCHA Terms: https://cloud.google.com/recaptcha/docs/faq

If reCAPTCHA is not configured or disabled in the plugin settings, no connection to Google's servers is made.
