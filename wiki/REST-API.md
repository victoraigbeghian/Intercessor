# REST API

Intercessor exposes a REST API under the namespace `intercessor/v1`. All endpoints require authentication and appropriate capabilities unless noted otherwise.

**Base URL:** `/wp-json/intercessor/v1/`

## Endpoints

### Prayer Requests

#### List Requests
```
GET /requests
```
Returns a paginated list of prayer requests. Requires `edit_prayers` capability.

**Parameters:** Standard WordPress REST pagination (`page`, `per_page`).

#### Get Single Request
```
GET /requests/{id}
```
Returns a single prayer request by ID. Requires `edit_prayers` capability.

#### Create Request
```
POST /requests
```
Creates a new prayer request. (The Prayer Form block submits through admin-ajax, not this route.)

**Parameters:** `first_name`, `email`, `subject`, `content` (required); `last_name`; `g-recaptcha-response` when reCAPTCHA is on for the form.

*Since 1.2.0:*

- `share` — `public`, `anonymous` or `private`; only the choices the site's settings allow are accepted. Required for callers without `edit_prayers`; there is no default. When `share` is absent, `is_anonymous` / `is_private` (if sent) are read as the choice, for clients written before 1.2.0.
- `accept_terms`, `accept_privacy` — booleans. Required when the site shows its terms / privacy policy and "Require Acceptance of Terms" is on.
- A missing or unavailable choice or agreement answers `422` with a `message`. The choice and agreements are stored as consent records with source `rest`.
- Callers with `edit_prayers` (moderators entering a request for someone) are exempt; `share` defaults to `public` for them and no consent is recorded.

#### Update Request Status
```
PATCH /requests/{id}/status
```
Updates the status of a prayer request (approve, reject, mark as spam). Requires `edit_prayers` capability. Approving a request that is to be kept private (`is_public = 0`) makes it `private`; the response's `status` gives the stored status *(since 1.2.0)*.

### Receipt Codes (Guests' Own Requests)

*Since 1.2.0.* A guest who submits a request without logging in gets a receipt code such as `IR-1042-k3J9vQ2xLm8RtA0pZc7NwE`. `POST /requests` returns it once as `receipt_code`, and it is emailed with the "received" notification. These routes let the holder manage that one request; the code is the only credential and always travels in the JSON body, never the URL.

```
POST /receipt/view       { "code": "IR-…" }
POST /receipt/update     { "code": "IR-…", "subject": "…", "content": "…" }
POST /receipt/withdraw   { "code": "IR-…" }
POST /receipt/answer     { "code": "IR-…", "answered": true, "praise_report": "…" }
```

- `view` returns `request`: `id`, `subject`, `content`, `status`, `status_label`, `is_anonymous`, `prayed_count`, `date_created`, and *(since 1.2.0)* `is_answered`, `answered_date`, `praise_report`, `praise_status` (`''`, `pending`, `approved`), `praise_status_label`.
- `answer` marks the request answered (`answered: true`) or not (`false`) and returns `message` and the updated `request`. `praise_report` is optional: omit it to leave the report as it is, send `""` to remove it. A new or changed report waits for review unless Auto-Approve is on and the profanity filter passes it. Rejected requests answer 400.

`GET /requests` and `GET /requests/{id}` include `is_answered` and `praise_report` *(since 1.2.0)*; callers without `edit_prayers` get the report only once it is approved, and `praise_status` only with `edit_prayers`.
- `update` follows the same rules as a logged-in edit (profanity filter; back to pending unless private) and returns `message` and the updated `request`.
- `withdraw` permanently deletes the request with its notes, history and prayer counts.
- Any code problem (malformed, wrong, unknown request, revoked, request locked after 10 wrong tries, or 30 wrong tries from one IP in an hour) answers **404** with the same message, so callers cannot tell which requests exist.

### Prayer History (User's Own Requests)

#### Get User's Request History
```
GET /requests/{id}/history
```
Returns the prayer activity history for a specific request. Requires authentication.

### Notes

#### List Notes
```
GET /requests/{id}/notes
```
Returns moderator and prayer notes for a request. Requires `edit_prayers` capability.

#### Add Note
```
POST /requests/{id}/notes
```
Adds a new note to a request. Requires `edit_prayers` capability.

#### Delete Note
```
DELETE /requests/{id}/notes/{nid}
```
Deletes a specific note. Requires `edit_prayers` capability.

### Requesters

#### List Requesters
```
GET /requesters
```
Returns a list of people who have submitted prayer requests. Requires `edit_prayers` capability.

## Authentication

The API uses WordPress cookie authentication (for logged-in users in the browser) and nonce verification. For external integrations, use WordPress application passwords or a JWT authentication plugin.

## AJAX Endpoints

In addition to the REST API, Intercessor uses WordPress AJAX for certain front-end interactions:

| Action | Description |
|--------|-------------|
| `intercessor_pray` | Record an "I prayed for this" action on the Prayer Wall |
| `intercessor_update_own_request` | Edit a user's own pending request (Prayer History) |
| `intercessor_delete_own_request` | Delete a user's own request (Prayer History) |

These are called from the front-end JavaScript and are nonce-protected.
