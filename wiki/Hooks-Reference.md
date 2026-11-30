# Hooks Reference

Intercessor provides actions and filters for developers to extend its behavior without modifying core plugin files.

## Actions

### intercessor_before_pray_notification_run
Fires before the scheduled prayer-count notification cron job processes requests.

```php
do_action( 'intercessor_before_pray_notification_run' );
```

### intercessor_after_pray_notification_run
Fires after the notification cron job completes. Receives the number of notifications sent.

```php
do_action( 'intercessor_after_pray_notification_run', int $updated );
```

### intercessor_admin_screen_options
Fires when the Screen Options are registered on an Intercessor list table page. Receives the page slug (`intercessor-requests`, `intercessor-private-requests`, or `intercessor-requesters`).

```php
do_action( 'intercessor_admin_screen_options', string $screen );
```

### intercessor_prayers_contextual_help
Fires after the Help tabs are added to the Prayer Requests page (both the moderation and prayer warrior versions). Receives the `WP_Screen` object, so you can add your own tabs.

```php
do_action( 'intercessor_prayers_contextual_help', WP_Screen $screen );
```

### intercessor_email_confirmed
Fires when a user confirms their email address via the confirmation link. Receives the WordPress user ID.

```php
do_action( 'intercessor_email_confirmed', int $user_id );
```

**Example:**
```php
add_action( 'intercessor_email_confirmed', function( $user_id ) {
    // Assign the user a specific role after confirmation
    $user = get_userdata( $user_id );
    if ( $user ) {
        $user->set_role( 'prayer_warrior' );
    }
} );
```

### intercessor_before_retention_delete
*Since 1.2.0.* Fires before the retention cleanup deletes a batch of prayer requests. Use it to copy the requests somewhere else first.

```php
do_action( 'intercessor_before_retention_delete', int[] $ids );
```

### intercessor_after_retention_cleanup
*Since 1.2.0.* Fires after each retention cleanup run.

```php
do_action( 'intercessor_after_retention_cleanup', array $summary ); // time, cutoff, requests, requesters, complete
```

### intercessor_before_request_withdrawn
*Since 1.2.0.* Fires before a requester withdraws (deletes) their own prayer request, from the Prayer History block or with a receipt code.

```php
do_action( 'intercessor_before_request_withdrawn', Prayer_Request $request );
```

### intercessor_prayer_answered
*Since 1.2.0.* Fires when a prayer request is marked answered, by the requester or a moderator.

```php
do_action( 'intercessor_prayer_answered', Prayer_Request $prayer, bool $by_moderator );
```

### intercessor_praise_report_submitted
*Since 1.2.0.* Fires when a requester's praise report is waiting for review (after the admin email is sent).

```php
do_action( 'intercessor_praise_report_submitted', Prayer_Request $prayer );
```

### intercessor_settings_field_{type}
Fires when rendering a custom settings field type. The `{type}` is the field's `type` value. Receives the field arguments array and the current value.

```php
do_action( 'intercessor_settings_field_my_custom_type', array $args, mixed $value );
```

## Filters

### intercessor_report_views
Filter the array of available report views on the Reports page.

```php
$views = apply_filters( 'intercessor_report_views', array $views );
```

**Example:**
```php
add_filter( 'intercessor_report_views', function( $views ) {
    $views['my_custom_report'] = My_Custom_Report_View::class;
    return $views;
} );
```

### intercessor_is_admin_page
Filter whether the current request is an Intercessor admin page.

```php
$is_admin_page = apply_filters( 'intercessor_is_admin_page', bool $is_admin_page );
```

### intercessor_requester_tabs
Filter the tabs displayed on the requester detail page. Receives the tabs array and the requester object.

```php
$tabs = apply_filters( 'intercessor_requester_tabs', array $tabs, object $requester );
```

### intercessor_pray_notification_to
Filter the recipient email address for prayer-count notifications. Receives the email, the prayer request object, and the requester object.

```php
$to = apply_filters( 'intercessor_pray_notification_to', string $to, object $request, object $requester );
```

### intercessor_pray_notification_subject
Filter the email subject line for prayer-count notifications.

```php
$subject = apply_filters( 'intercessor_pray_notification_subject', string $subject, object $request, int $total_prayers );
```

### intercessor_pray_notification_batch_size
*Since 1.2.0.* Filter how many prayed-for emails one run sends. When more are due, the rest go out in a follow-up run a minute later (event `intercessor_pray_notification_continue`).

```php
$size = apply_filters( 'intercessor_pray_notification_batch_size', int $size ); // default 25
```

### intercessor_pray_notification_body
Filter the email body for prayer-count notifications.

```php
$body = apply_filters( 'intercessor_pray_notification_body', string $body, object $request, object $requester, int $total_prayers );
```

**Example:**
```php
add_filter( 'intercessor_pray_notification_body', function( $body, $request, $requester, $total ) {
    // Append a custom footer to notification emails
    return $body . "\n\n— Sent with love from Our Church";
}, 10, 4 );
```

### intercessor_confirmation_email_args
Filter the arguments passed to `wp_mail()` for the email confirmation message sent during user registration.

```php
$args = apply_filters( 'intercessor_confirmation_email_args', array $args );
```

The `$args` array contains `to`, `subject`, `message`, and `headers` keys.

### intercessor_set_password_url
*Since 1.2.0.* Filter the URL a newly confirmed account is sent to for choosing its password. Defaults to WordPress's own set-password screen (`wp-login.php?action=rp`). Return an empty string to send the user back to the prayer form page with the "confirmed" notice instead.

```php
$url = apply_filters( 'intercessor_set_password_url', string $url, WP_User $user, string $source_url );
```

### intercessor_retention_statuses
*Since 1.2.0.* Filter the statuses whose requests the retention cleanup deletes. `pending` is always removed from the result.

```php
$statuses = apply_filters( 'intercessor_retention_statuses', string[] $statuses, string $preset );
```

### intercessor_retention_batch_size
*Since 1.2.0.* Rows deleted per batch by the retention cleanup. Default 200.

```php
$size = apply_filters( 'intercessor_retention_batch_size', int $size );
```

### intercessor_retention_max_batches
*Since 1.2.0.* Maximum batches per retention run. Default 10; anything left is deleted on the next run.

```php
$batches = apply_filters( 'intercessor_retention_max_batches', int $batches );
```

### intercessor_export_private_prayers_roles
*Since 1.2.0.* Filter which roles receive the `export_private_prayers` capability, which lets a user include private prayer requests in CSV exports. Applied when capabilities are re-synced (activation and the first request after an update).

```php
$roles = apply_filters( 'intercessor_export_private_prayers_roles', array $roles ); // default array( 'administrator' )
```

### intercessor_share_options
*Since 1.2.0.* Filter the sharing choices offered on the prayer form and accepted by the server. Keys are `public`, `anonymous`, `private`; values are the labels. Keys other than those three are dropped.

```php
$options = apply_filters( 'intercessor_share_options', array $options );
```

### intercessor_answered_prayer_message
*Since 1.2.0.* Filter the text shown on the Prayer Wall for an answered request without an approved praise report.

```php
$message = apply_filters( 'intercessor_answered_prayer_message', string $message ); // "This prayer request has been answered! Thanks for praying."
```

### intercessor_privacy_erase_request
*Since 1.2.0.* Filter whether Tools → Erase Personal Data deletes a prayer request. Return `false` to keep it; it is reported as retained and its requester row is kept.

```php
$erase = apply_filters( 'intercessor_privacy_erase_request', bool $erase, ?Prayer_Request $request, string $email ); // default true
```

### intercessor_redact_email_content
*Since 1.2.0.* Filter whether a notification email leaves out a prayer request's subject and content and refers to it by ID only. Defaults to `true` for requests with status `private` or `is_public = 0`. Applies to the admin new-request email, the requester's received and status-change emails, and the prayed-for notification.

```php
$redact = apply_filters( 'intercessor_redact_email_content', bool $redact, Prayer_Request $request );
```

## Template Functions

### intercessor_is_answered_prayer()
*Since 1.1.0; 1.2.0 reads the `answered_at` column.* Whether a prayer request has been marked answered. False for an unknown ID.

```php
intercessor_is_answered_prayer( int $prayer_id ): bool
```

### intercessor_get_praise_report()
*Since 1.2.0.* A request's praise report: by default only once approved and while the request is answered; pass `false` for the stored text in any state.

```php
intercessor_get_praise_report( int $prayer_id, bool $published_only = true ): string
```
