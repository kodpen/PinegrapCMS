---
name: outside-call-double-press
description: The locks that keep a second press of a panel button from sending twice to an outside service: labels, marketplace packages, returns, questions, webhooks, connections, feeds, Cloudflare
module: shipment_labels
---

## What keeps a double press from sending twice?
- Create label: the address's lock, a marketplace label: the package's, "Send" of an account: the account's, a feed's pull: the feed's. They were there.
- Added with this: cancel label (the address's lock), pickup (one a site, the rows read again inside), marketplace invoice link (`mp_invoice_lock_name()`), aligning a card (`erp_edoc_account_align()`), a feed's test and first read (one file a feed), changes at Cloudflare (waits up to 60 s, as a rule is read before it is written).
- Mark invoiced takes the package's label lock, as both accept the package first; approving or rejecting a return and answering a question take one a return or question (`mp_settings_answer_lock()`), while the session is still held, and set their mark in the session before letting it go; the webhook's lock now also covers deleting the account. `connections.php`: one lock a service (`connections_ask()`).
- A read of the returns or questions keeps the marks set while it ran (`mp_settings_read_marks_kept()`); a webhook's key is written into the credentials as they are after the call.
- Two presses counted at a stand-in service (2026-12-27): one call that writes for each of these, for a marketplace's own label and for Pull now; Cloudflare gets both changes, one after the other.
- A second press is told the first is running. Two reads at once write the same rows; an older run never takes a newer one's stamp (`GREATEST()` in `remote_products.php`, `listings.php`).
- The credentials test reads the account again before it writes the choices, and a rates refresh reads the stored rates again, so a rate is announced once.

Related: docs/memory/platform/outside-call-session-release.md, docs/memory/commerce/shipment-label-pickup.md
