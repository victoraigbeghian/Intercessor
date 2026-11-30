# Database Schema

Intercessor creates seven custom tables using the [BerlinDB](https://github.com/berlindb/core) library. All tables use the WordPress table prefix (e.g., `wp_intercessor_prayer_requests`). Each table stores its schema version in the `wp_options` table under the key `{table_name}_db_version`.

## Tables

### intercessor_prayer_requests

The primary table storing all submitted prayer requests.

| Column | Type | Description |
|--------|------|-------------|
| `id` | BIGINT UNSIGNED | Primary key |
| `requester_id` | BIGINT UNSIGNED | Foreign key to `intercessor_requesters` |
| `prayer_request` | LONGTEXT | The prayer request content |
| `status` | VARCHAR(20) | Request status: `pending`, `approved`, `rejected`, `spam` |
| `is_anonymous` | TINYINT(1) | Whether the request was submitted anonymously |
| `ip_address` | VARCHAR(45) | Submitter's IP address |
| `receipt_hash` | VARCHAR(64) | HMAC-SHA256 of the request's receipt code, keyed with the `intercessor_receipt_key` option; empty when the request has no code. The code itself is never stored *(since 1.2.0)* |
| `receipt_failures` | SMALLINT UNSIGNED | Wrong receipt codes tried since the last success or lock *(since 1.2.0)* |
| `receipt_locked_until` | BIGINT UNSIGNED | Unix timestamp until which receipt codes are refused after 10 wrong tries; 0 = not locked *(since 1.2.0)* |
| `answered_at` | BIGINT UNSIGNED | Unix timestamp when the request was marked answered; 0 = not answered *(since 1.2.0; replaces 1.1.0's `answered_prayer` meta)* |
| `praise_report` | TEXT | Praise report written by the requester or a moderator *(since 1.2.0; replaces 1.1.0's `praise_report` meta)* |
| `praise_status` | VARCHAR(20) | `''` (no report), `pending` (awaiting a moderator) or `approved` (shown publicly while answered) *(since 1.2.0)* |
| `date_created` | DATETIME | When the request was submitted |
| `date_modified` | DATETIME | When the request was last modified |

### intercessor_requesters

People who have submitted prayer requests, linked to WordPress user accounts where applicable.

| Column | Type | Description |
|--------|------|-------------|
| `id` | BIGINT UNSIGNED | Primary key |
| `wp_user_id` | BIGINT UNSIGNED | WordPress user ID (0 if guest) |
| `name` | VARCHAR(255) | Requester's display name |
| `email` | VARCHAR(255) | Requester's email address |
| `date_created` | DATETIME | When the requester record was created |
| `date_modified` | DATETIME | Last modification date |

### intercessor_prayed_counts

Records each "I prayed for this" action from the Prayer Wall.

| Column | Type | Description |
|--------|------|-------------|
| `id` | BIGINT UNSIGNED | Primary key |
| `prayer_id` | BIGINT UNSIGNED | Foreign key to `intercessor_prayer_requests` |
| `user_id` | BIGINT UNSIGNED | WordPress user ID of the person who prayed |
| `anonymous_key` | VARCHAR(64) | For visitors who are not logged in: HMAC of IP address and browser with a salt replaced daily *(since 1.2.0; before, a permanent hash, replaced with random values on upgrade)* |
| `date_created` | DATETIME | When the prayer was recorded |

### intercessor_prayer_history

Activity log tracking status changes and other events for each prayer request.

| Column | Type | Description |
|--------|------|-------------|
| `id` | BIGINT UNSIGNED | Primary key |
| `prayer_id` | BIGINT UNSIGNED | Foreign key to `intercessor_prayer_requests` |
| `user_id` | BIGINT UNSIGNED | User who performed the action |
| `action` | VARCHAR(50) | The action taken (e.g., `approved`, `rejected`, `edited`) |
| `note` | TEXT | Optional description of the action |
| `date_created` | DATETIME | When the action occurred |

### intercessor_prayer_notes

Moderator notes attached to prayer requests.

| Column | Type | Description |
|--------|------|-------------|
| `id` | BIGINT UNSIGNED | Primary key |
| `prayer_id` | BIGINT UNSIGNED | Foreign key to `intercessor_prayer_requests` |
| `user_id` | BIGINT UNSIGNED | User who wrote the note |
| `note` | TEXT | Note content |
| `date_created` | DATETIME | When the note was created |

### intercessor_requester_notes

Notes attached to requester profiles (separate from prayer-level notes).

| Column | Type | Description |
|--------|------|-------------|
| `id` | BIGINT UNSIGNED | Primary key |
| `requester_id` | BIGINT UNSIGNED | Foreign key to `intercessor_requesters` |
| `user_id` | BIGINT UNSIGNED | User who wrote the note |
| `note` | TEXT | Note content |
| `date_created` | DATETIME | When the note was created |

### intercessor_requester_meta

*Since 1.2.0.* Consent records, one row per item agreed to at submission (`meta_key = 'consent'`). Deleted with the requester.

| Column | Type | Description |
|--------|------|-------------|
| `id` | BIGINT UNSIGNED | Primary key |
| `requester_id` | BIGINT UNSIGNED | Foreign key to `intercessor_requesters` |
| `prayer_request_id` | BIGINT UNSIGNED | Request the record was given with, or 0 |
| `meta_key` | VARCHAR(64) | `consent` |
| `meta_value` | LONGTEXT | JSON: `type` (`share`, `terms`, `privacy`), `choice` (sharing choice), `text` and `url` shown, `text_hash` (SHA-256 of `text|url`), `source` (`form`, `rest`) |
| `date_created` | DATETIME | When it was given (UTC) |

## Querying Data

Each table has a corresponding Query class in `Intercessor\Database\Query\` that extends BerlinDB's base Query. Example:

```php
use Intercessor\Database\Query\Prayer_Request_Query;

$query = new Prayer_Request_Query();

// Get approved requests, newest first
$results = $query->query( [
    'status'  => 'approved',
    'orderby' => 'date_created',
    'order'   => 'DESC',
    'number'  => 10,
] );
```

Row objects are typed instances of classes in `Intercessor\Database\Row\` with property access for each column.
