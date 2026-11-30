# Gutenberg Blocks

Intercessor provides three Gutenberg blocks. All three are found in the block inserter under the **Intercessor** category.

## Prayer Form

**Block name:** `intercessor/prayer-form`

The public submission form for prayer requests. Visitors fill in their name, email, and prayer request text, choose how the request may be shared, then submit. Depending on your settings, the form may also show:

- A terms and conditions checkbox and link
- A privacy policy checkbox and link
- Account registration fields (username/password) for new users
- A Google reCAPTCHA challenge

**Block settings (sidebar):**
- **Show Anonymous Option** — offer "Share on the Prayer Wall without my name" (also needs "Allow Anonymous Requests" and "Show Requester Name" in the settings)
- **Show as dropdown** *(since 1.2.0)* — show the sharing choice as a dropdown starting at "Please choose…" instead of radio buttons. Off by default. Either way nothing is chosen in advance and the form can't be sent without a choice (attribute `shareAsDropdown`)
- **Submit Button Label** and **Success Message**

**How it works:** On submission, the request enters the moderation queue (status: `pending`) unless auto-approve is enabled. The requester receives a confirmation email if notifications are turned on. If registration is enabled, a new WordPress user account is created and a confirmation email is sent.

## Prayer Wall

**Block name:** `intercessor/prayer-wall`

Displays approved prayer requests in a paginated wall. Each request card shows the prayer text and (optionally) the requester's name and submission date. Logged-in users see an "I prayed for this" button that increments a live counter via AJAX.

**Block settings (sidebar):**
- Requests per page
- Show submission date
- Show requester name

**CSS classes:**
- `.intercessor-prayer-wall` — outer container
- `.wp-block-intercessor-prayer-wall` — WordPress block wrapper
- `.intercessor-pray-btn` — the "I prayed" button
- `.intercessor-pray-count` — the prayer counter display
- `.intercessor-request-item--answered`, `.intercessor-answered-badge`, `.intercessor-answered` — an answered request, its badge and its praise report box *(since 1.2.0)*

Answered requests stay on the wall with an "Answered" badge and their approved praise report, or "This prayer request has been answered! Thanks for praying." (filter `intercessor_answered_prayer_message`) *(since 1.2.0)*.

## Prayer History

**Block name:** `intercessor/prayer-history`

A logged-in user's personal dashboard showing all prayer requests they've submitted.

**Guest view:** A centred card with a praying hands icon, a welcoming title and message, and a fully styled login form. If user registration is enabled on the site, a "Register here" link appears below the form.

**Authenticated view:** Each prayer request is displayed as a card with a coloured left accent bar keyed to status, the subject and status badge in the header, a meta row showing the submission date and how many people have prayed, a content excerpt, and Edit / Delete action buttons. Clicking Edit opens an inline form inside the card where the user can update the subject and prayer text — the request is re-submitted for moderation on save. Deleted requests fade out and are removed without a page reload.

Users can:

- See the status of each request (pending, approved, rejected, archived, private)
- Edit pending requests (content is re-submitted for moderation)
- Delete their own requests
- Mark a request as answered and write a praise report, or mark it not answered again *(since 1.2.0)*. The report is shown on the Prayer Wall once a moderator approves it (at once with Auto-Approve on, unless the profanity filter flags it); a changed report is reviewed again

**How it works:** Uses AJAX calls to the Intercessor REST API (`/wp-json/intercessor/v1/`) for inline editing and deletion without page reloads.

## Manage My Request

**Block name:** `intercessor/manage-request` *(since 1.2.0)*

Lets a guest view, edit or withdraw the prayer request they submitted without logging in, using its receipt code.

**Setting up:** Under **Intercessor → Settings → General → Receipt Codes**, click **Create page** to publish a "Manage My Prayer Request" page with this block and select it, or add the block to a page of your own and pick that page there. The "received" email links to the selected page.

**How it works:** The visitor enters their receipt code (or follows the emailed link, which carries the code after `#` so it never reaches the server's logs; the script clears it from the address bar). The block then shows the request's subject, text, status, submission date and prayer count, with **Edit**, **Mark as answered** (or **Praise report** once answered, *since 1.2.0*) and **Withdraw request** buttons. Edits go back to moderation like a logged-in edit; withdrawing deletes the request permanently. It talks to the `/receipt/*` REST routes.

Logged-in users manage their requests in the Prayer History block instead and are not given receipt codes.
