---
name: email-address-proof-hunt
description: Bug hunt of the proof of a new address typed on the e-mail preferences page (confirm_email_address.php): what was fixed, what read clean
module: email_address_proof
---

## What was fixed?
- A link opened after the old address had gone somewhere else (a second new address confirmed first, or the contact deleted) said "This address change is done already." although the change of that link was never made.
- `pg_eap_link_state()` answers `gone` there and the page says "Nothing was changed: … is no longer in use here …", with no preferences link (#16547).
- The same false "done" came back when the new address belonged to another contact (#16605): any contact on the new address counted.
- Now `done` needs this link's own change. The link stores no contact id, so `pg_eap_change_made()` reads the audit line `pg_eap_confirm()` wrote: type `contact`, a contact that holds the new address now, `email_address` old before and new after, since the link's time minus 5 minutes. Otherwise `gone`. No schema.
- Asked only when no contact has the old address and one has the new; without the audit table any contact on the new address counts, as before. Test: `tests/email_preferences_address_test.php`.

## What read clean?
- Signature: own purpose, both addresses normalised, swapped addresses, another key or time, a double opt-in or preferences HMAC never pass; future issue time over 5 minutes refused.
- Parsing: arrays, missing parts, upper-case hex, a leading zero in the time, the same address in another case are no link.
- A scanner's GET never writes; the POST checks the form token and the signature again; a second press (or a reload of the POST) lands on `done`.
- Case and spaces: the field is trimmed by the liveform, `validate_email_address()` refuses spaces, `pg_eap_needed()` folds case; `contacts.email_address` is `utf8mb4_unicode_ci`, so the counts and the UPDATE match any case.
- Consent and lists: the save records under the old address with the contact id; the consent rows are found by `contact_id` too, which the confirmation keeps, so the SMS box and the lists start from the person's answers after the change.
- Limits: refused mails keep the same notice by design; a refused old address does not count the new one.
- Both faces (legacy `get_email_preferences.php`, the `email_preferences` widget) read the field and the notice back from the liveform; the notice's addresses are `h()`'d once.
- Turkish: every sentence of the page and the mail has its value, `{var:1}` repeated in the `taken` sentence is filled twice.

## What was left?
- `contacts.email_address` is VARCHAR(100), the new address is not length-checked beyond the legacy field's `maxlength`; an address over 100 characters fails the confirmation (`failed`). Rare; not changed.
- A member's `user.user_email` is not changed by the confirmation, as the old direct save did not change it either.
