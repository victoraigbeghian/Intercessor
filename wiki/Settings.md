# Settings

All settings are stored under a single WordPress option: `intercessor_settings`. Access them at **Intercessor → Settings** in the admin sidebar.

## General Tab

### Approval Rules
| Setting | Description | Default |
|---------|-------------|---------|
| Auto-Approve Requests | Skip moderation and publish requests immediately | Off |
| Require Login to Submit | Only logged-in users can submit requests | Off |
| Enable User Registration | Allow new users to create an account during submission. The user confirms their email address and then chooses a password on the WordPress set-password screen | Off |
| Generate Username for New Users | Auto-generate a username from the email address | Off |
| Allow Anonymous Requests | Offer "Share on the Prayer Wall without my name" as a sharing choice. The name is hidden on the Prayer Wall, in the prayer team's list and in exports. Moderators (`edit_prayers`) still see who sent it on the request screen. Needs "Show Requester Name" | On |
| Allow Private Requests | Offer "Prayer team only" as a sharing choice on the form *(a checkbox before 1.2.0)*. A private request waits as pending like any other (marked "Keep private" in the list); approving it makes it private, seen only by admins and prayer warriors and never on the Prayer Wall. With Auto-Approve on, it is private straight away unless the profanity filter flags it | Off |
| Max Requests Per Email / Day | Rate limit per email address (0 = unlimited) | 0 |

### Receipt Codes

| Setting | Description | Default |
|---------|-------------|---------|
| Manage My Request Page | The page holding the Manage My Request block. Guests' confirmation emails link to it with their receipt code. While no page is set, a **Create page** button publishes one and selects it; without a page, the email gives the code without a link | None |

### Site Terms
| Setting | Description |
|---------|-------------|
| Show Site Terms | Display a terms link on the submission form |
| Terms Label | The link text displayed to users |
| Terms URL | URL to your terms page |
| Show Privacy Policy | Display a privacy policy link |
| Privacy Policy Label | The link text displayed |
| Privacy Policy URL | URL to your privacy policy page |
| Require Acceptance of Terms | Users must tick the boxes to submit. Since 1.2.0 the server checks it too, and the wording agreed to is stored as a consent record |

Since 1.2.0 the form always asks how a request may be shared (with name, without name, prayer team only — whichever the settings allow), with nothing preselected.

### Moderation Options
| Setting | Description |
|---------|-------------|
| Enable Profanity Filter | Automatically reject requests containing prohibited words |
| Prohibited Words | Comma-separated list of words to filter |
| Moderator Role | Which WordPress role can moderate requests |

## Notifications Tab

### Email Notifications
| Setting | Description | Default |
|---------|-------------|---------|
| Notify Admin on New Request | Send an email when a new request is submitted | Off |
| Notify Requester on Receipt | Send a confirmation email to the submitter | Off |
| Notify Requester on Status Change | Email the requester when their request is approved/rejected | Off |
| Admin Notification Email | The email address that receives admin notifications | Site admin email |
| From Name | The sender name on outgoing emails | Site name |
| From Email Address | The sender address on outgoing emails | Site admin email |

### Prayer-Count Notifications (Scheduled)
| Setting | Description | Default |
|---------|-------------|---------|
| Enable Prayer-Count Notifications | Send digest emails to requesters with their prayer counts | On |
| Send Frequency | How often to send (daily, weekly, monthly) | Daily |
| Send Hour | Hour of day to send (0–23), in the site timezone set under **Settings → General**. Before 1.2.0 this was UTC; updating converts the saved value so emails keep going out at the same moment | 8 |
| Send Minute | Minute of hour (0–59) | 0 |

The send time stays on the same local time across daylight-saving changes.

## Display Tab

| Setting | Description | Default |
|---------|-------------|---------|
| Requests Per Page | Default number of requests shown in the Prayer Wall block | 10 |
| Show Submission Date | Display the date each request was submitted | On |
| Show Requester Name | Display the requester's name alongside their request | On |
| Date Format | PHP date format string for displayed dates | WordPress default |

## reCAPTCHA Tab

| Setting | Description |
|---------|-------------|
| Site Key (public) | Your Google reCAPTCHA site key |
| Secret Key (private) | Your Google reCAPTCHA secret key |
| reCAPTCHA Version | Choose between v2 (checkbox) or v3 (invisible score-based) |
| v3 Score Threshold | Minimum score to accept (0.0–1.0, v3 only) |
| Prayer Request Form | Enable reCAPTCHA on the submission form |
| Prayer History Page | Enable reCAPTCHA on the user history page |

To obtain reCAPTCHA keys, visit the [Google reCAPTCHA admin console](https://www.google.com/recaptcha/admin).

## Export Tab

| Setting | Description |
|---------|-------------|
| Include Prayer Content in Requests Export | Include the full prayer text in CSV exports |
| Filter Requests Export by Status | Export only requests matching a specific status |
| Prayed Counts Export Mode | Export raw counts or aggregated totals |

## Advanced Tab

### Data Retention

Off by default. When turned on, a daily job (03:00 site time) permanently deletes prayer requests that have not been changed for the retention period, together with their notes, history and prayer counts. Pending requests are never deleted. Work is done in batches of 200, up to 10 batches a night; a larger backlog is cleared over several nights. The setting shows when the job last ran and what it deleted.

| Setting | Description | Default |
|---------|-------------|---------|
| Delete Old Prayer Requests | Turn the daily cleanup on | Off |
| Retention Period (months) | Requests not changed for this many months are deleted (1–120) | 12 |
| Requests to Delete | Rejected only; Rejected and archived; or All except pending | Rejected and archived |
| Delete Requesters Without Requests | Also delete requesters without a WordPress account who have no requests left and have not been changed for the retention period | On |

Age is measured from when a request was last changed (its `date_modified`), so moderating or editing a request restarts its clock.

### Data Management

| Setting | Description | Default |
|---------|-------------|---------|
| Delete All Data on Uninstall | Remove all Intercessor tables, options, roles, and capabilities when the plugin is deleted | Off |
