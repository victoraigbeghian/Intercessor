# Roles and Capabilities

Intercessor registers three custom WordPress roles and seven custom capabilities. The `administrator` role receives all of them except `read_private_prayers` automatically on activation.

## Roles

### Prayer Manager
The primary moderation role. Can review, approve, reject, and manage all prayer requests, view reports, export data, and configure settings.

**Capabilities:** `edit_prayers`, `manage_prayer_settings`, `view_prayer_reports`, `export_prayer_reports`, `view_prayer_sensitive_data`. Exports leave out private requests unless the role is granted `export_private_prayers` (see below).

### Prayer Warrior
A trusted community member who can view all prayer requests including private ones and access reports, but cannot moderate or change settings.

**Capabilities:** `read_private_prayers`

### Requester
A basic role for users who submit prayer requests. Can view and manage only their own requests through the Prayer History block.

**Capabilities:** none of the Intercessor-specific capabilities (they interact through the front-end blocks only)

## Capabilities

| Capability | Description |
|------------|-------------|
| `edit_prayers` | Approve, reject, edit, and delete prayer requests |
| `manage_prayer_settings` | Access and modify Intercessor settings |
| `view_prayer_reports` | View the Reports dashboard |
| `export_prayer_reports` | Export data as CSV from the Tools page. Private requests are left out unless the user also has `export_private_prayers` |
| `export_private_prayers` | Include private requests (status `private` or not public) in CSV exports. Administrators only by default *(since 1.2.0)* |
| `view_prayer_sensitive_data` | View requester email addresses and personal details |
| `read_private_prayers` | View prayer requests marked as private |

## Exporting Private Requests

A private request was shared with the prayer team on the understanding that it stays inside the site, and an export writes it to a file that does not. So exporting private requests is a separate permission. Without `export_private_prayers`, the prayer requests export leaves private requests out and the prayed-counts export shows `[Private]` instead of their subject.

To let prayer managers export them too, add to a small plugin or your theme's `functions.php`:

```php
add_filter( 'intercessor_export_private_prayers_roles', function ( $roles ) {
    $roles[] = 'prayer_manager';
    return $roles;
} );
```

The change is applied the next time capabilities are re-synced: on plugin activation, or the first request after a plugin update. Capabilities are managed by the plugin, so grants of `export_private_prayers` made with a role editor are removed on each update; use the filter instead.

## Assigning Roles

Roles can be assigned to users through the standard WordPress **Users** screen. You can also choose which existing role acts as the moderator under **Intercessor → Settings → General → Moderator Role**.

## Programmatic Access

Roles and capabilities are defined as constants in `Intercessor\Roles`:

```php
use Intercessor\Roles;

// Check capability
if ( current_user_can( Roles::CAP_EDIT_PRAYERS ) ) {
    // user can moderate
}

// Role slug
$role = Roles::ROLE_PRAYER_MANAGER; // 'prayer_manager'
```
