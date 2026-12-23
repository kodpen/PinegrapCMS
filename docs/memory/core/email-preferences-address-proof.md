---
name: email-preferences-address-proof
description: A new address typed on the e-mail preferences page by a visitor not signed in: the signed stateless link to it, confirm_email_address.php, its states, the daily mail limits (EP1, poll 30)
module: email_address_proof
---

## What happens on the save?
- Only the branch of `email_preferences.php` for a visitor who is not signed in (signed `id`/`sig` link); a signed-in member still changes the own address at once.
- A posted address other than the link's (`pg_eap_needed()`: a change of case or spaces is no change) is not written. The other preferences (lists, all e-mail) are saved as before, under the old address, consent rows included; the form shows the old address again.
- `pg_eap_request()` mails a link to the new address when the limits allow it. The page adds one notice, the same whether the address is a contact's or a mail went: "A confirmation link was sent to … Until it is confirmed, the e-mails go to …". The "already in use" error left this branch.
- Both faces post here: the legacy layout (`get_email_preferences.php`) and the `email_preferences` widget.

## How is the link made and checked?
- `includes/fn/email_address_proof.php`. HMAC-SHA256 of `email-address-confirm`, issue time, old and new address (normalised, joined by a line break) under `ENCRYPTION_KEY`; query `o`, `n` (as typed), `t`, `s`; nothing stored; 7 days, 5 min clock skew. Its own purpose: a double opt-in or preferences signature never passes.
- `pg_eap_link_state()`: `invalid`, then with no contact left on the old address `done` (this link's change was made) or `gone` (the old address went elsewhere; another contact may hold the new one), then `expired`, `taken` (a contact has the new address by now), `confirm`, in that order. `done` is read from `pg_eap_confirm()`'s audit line (`core/email-address-proof-hunt.md`).

## What does the page do?
- `confirm_email_address.php`, beside `confirm_subscription.php`: GET shows both addresses and "Confirm my new e-mail address", never writes; POST checks `validate_token_field()` and the signature again. Headers `no-store`, `noindex`, `no-referrer`; `output_header_secure()` with `pg_secure_card()`, button `pg-button pg-button-fill`. `waf_credential_params()` masks `s` in the firewall log.
- A sentence per state: confirmed, done already, nothing changed (`gone`: the old address is no longer in use), run out, not valid, taken, and "could not be saved" on a failed write (button again).
- Confirmed, taken and done show "Manage your e-mail preferences"; `gone` never: the new address's own signed link, read only by whoever opened the mail sent to it; signed for the contact moved, in `taken` for the address alone (`unsubscribe-old-link.md`). In `taken` nothing changes.

## What does confirming write?
- `pg_eap_confirm()`: one `UPDATE contacts SET email_address` over every contact of the old address (through `mysqli_query`, so a failure shows the sentence), audit rows (`pg_audit_site_record_many()`), `log_activity()`, and `pg_mail_bounce_clear()` on the new address, as a double opt-in confirmation does.
- No `consent_log` row: the answers were recorded on the save, and the confirmation answers no marketing question.

## How many mails go?
- `pg_eap_mail_allowed()` over `pg_cf_throttle_take()`: `waf_rate` scopes `epo` (old address, 3 a day) then `epn` (new address, 1 a day), both folded to the inbox (`pg_cf_throttle_mailbox()`), both in `waf_rate_long_scopes()`. A refused old address does not count the new one. Fails open like every `waf_rate` counter; fixed UTC-day windows.
- No schema: the limits live in `waf_rate`, not in a pending `consent_log` row, because the new address has given no consent.

## The mail?
- `pg_eap_send()`: plain text, queued, `secret` (out of the failure log), subject "Confirm your new e-mail address"; names the site and both addresses and says to ignore it if the reader asked for nothing.

Related: docs/memory/workflow/decisions-made-product-148.md, docs/memory/core/form-double-opt-in.md, docs/memory/waf/form-submission-limits.md
