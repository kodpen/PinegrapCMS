---
name: workspace-contact-opt-in-undo
description: What Undo of an applied contact change does to the e-mail opt-in: the journal kept on the change, when an opt-in the change switched off comes back, when the opt-out stays, the undo of a new contact
---

## Where is it?
- `includes/workspace/contact_opt_in_undo.php`; `ws_change_apply()` keeps the journal, `ws_agent_change_undo()` reads it. Test: `tests/workspace_contact_opt_in_undo_test.php`.

## What does a change remember?
- A change applied at once that writes a contact's e-mail or opt-in, or makes a contact, can switch the opt-in of that contact and of the others with the address (`core/email-address-moved.md`).
- `ws_contact_opt_in_journal()` puts what it switched on the change itself: `opt_in_was` beside the e-mail (or opt-in) item of `ws_ai_changes.fields`. No column, no address in it.
- It holds `was` (contact id => opt-in before, for the contact itself and each one switched), `stamps` (last-change time of the contact and of each opted-out contact of the old and the new address) and the last ids of `consent_log` and `audit_log`, with the consent rows the change itself wrote (`own`): they are no answer given since.
- More than 500 contacts with the address: no journal.

## When does an opt-in come back?
- Only one `was` holds as on, only while nothing was answered since (`ws_contact_opt_in_plan()`): no e-mail marketing answer in the consent log after the change for the contact or either address, and the last one before it no refusal; no audit line that touched the opt-in or the İYS status; the same opted-out contacts, none edited; no block on the address in the bounce list.
- A one-click unsubscribe repeated on a contact already off writes no line of its own, only the contact's last-change time: that is why the times are kept. Opt-Out Selected on the Contacts list stamps it too (`pg_contact_bulk_set_opt_in()`).
- An edit of the contact by another Workspace change explains a newer time (`ws_ai_changes.decided_at`, `undone_at`; never the row being undone, stamped already), so "Undo this run" still gives it back.

## When does the opt-out stay?
- Whenever the above is not certain: a change applied before the journal existed, a contact edited since, no consent log or audit trail, İYS on for e-mail and an address that moved (a refusal for an address no contact has leaves no trace here).
- With the address back and the contact off, the opt-out holds for the whole old address (`pg_email_keep_opt_out()`). A refusal pressed in an old mail while the contact was away switches off a contact that is on.
- The rest of the change is still undone; the message in the channel says "except what may have been answered since" and names no opt-in. A change of the opt-in alone is then refused as changed since.

## What does Undo tell the consent log?
- `ws_contact_opt_in_logged_back()`: a refusal while a contact of the address is one; a yes only over the no the change itself wrote; with no contact left, the refusal from before the change again.

## What does Undo never do?
- Switch on an opt-in that was off before the change: the other contacts of the address get their own value back, not the contact's. Before, an undone opt-out switched the whole address on.
- An opt-in the change switched on goes off again, unless a yes was answered since.

## And the undo of a new contact?
- The contact is deleted; the others with its address that its creation switched get their value back by the same rules.

## Do contacts made elsewhere keep the opt-out of their address?
- Yes; every place that adds a contact is listed in `core/new-contact-keeps-opt-out.md`.

Related: docs/memory/core/email-address-moved.md, docs/memory/workspace/agent-risk-tiers.md
