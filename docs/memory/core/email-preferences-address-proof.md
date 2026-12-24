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
- `includes/fn/email_address_proof.php`. The link that confirms a new e-mail address is signed for the contact it was made for; when that contact no longer has the old address, nothing changes.
- Query `o`, `n` (as typed), `t`, `s`; `s` is `<contact id>-<mac>`, an HMAC with its own purpose over the contact, the issue time and both normalised addresses under `ENCRYPTION_KEY`. Nothing stored; 7 days, 5 min clock skew.
- `pg_eap_link_state()`: `confirm`, `done` (this link's change was made, read from `pg_eap_confirm()`'s audit line) or `invalid`. `pg_email_link_contact()` says whether the contact is still there, as for the preferences link (`unsubscribe-old-link.md`).
- A link without a contact (bare mac, sent before links carried one) is invalid when `audit_log` shows that a contact left the old address since the link's time.

## What does the page do?
- `confirm_email_address.php`: GET shows both addresses and "Confirm my new e-mail address", never writes; POST checks `validate_token_field()` and the link again. Headers `no-store`, `noindex`, `no-referrer`. `waf_credential_params()` masks `s` in the firewall log.
- Every invalid link, whatever the reason, gets one sentence: "This link cannot be used. …", with no other link. Never tell there whose an address is or that a contact has it.
- Confirmed and done show "Manage your e-mail preferences", signed for the contact moved. A failed write says "could not be saved" and keeps the button.

## What does confirming write?
- `pg_eap_confirm()`: one `UPDATE contacts SET email_address` over the contact the link names and the same person's others on the old address, not somebody else who shares it ([[contact-of-person]]) (through `mysqli_query`, so a failure shows the sentence), audit rows (`pg_audit_site_record_many()`), `log_activity()`, and `pg_mail_bounce_clear()` on the new address, as a double opt-in confirmation does.
- No `consent_log` row: the answers were recorded on the save, and the confirmation answers no marketing question.

## How many mails go?
- `pg_eap_mail_allowed()` over `pg_cf_throttle_take()`: `waf_rate` scopes `epo` (old address, 3 a day) then `epn` (new address, 1 a day), both folded to the inbox (`pg_cf_throttle_mailbox()`), both in `waf_rate_long_scopes()`. A refused old address does not count the new one. Fails open like every `waf_rate` counter; fixed UTC-day windows.
- No schema: the limits live in `waf_rate`, not in a pending `consent_log` row, because the new address has given no consent.

## The mail?
- `pg_eap_send()`: plain text, queued, `secret` (out of the failure log), subject "Confirm your new e-mail address"; names the site and both addresses and says to ignore it if the reader asked for nothing.

Related: docs/memory/workflow/decisions-made-product-148.md, docs/memory/core/form-double-opt-in.md, docs/memory/waf/form-submission-limits.md
