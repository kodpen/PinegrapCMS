---
name: email-answers-own-contacts
description: Marketing answers are written to the contacts the account speaks for: E-mail Preferences, registration and membership, how a member's own contact is told apart, source account_unproven
module: email_preference_lists
---

## Which contacts does E-mail Preferences speak for?
- Architect (2026-12-26): marketing answers are written to the contacts the account speaks for. `pg_email_answers_where()` (`includes/fn/email_preference_lists.php`) is the one answer; the boxes (page, designed widget) and the save both ask it.
- Confirmed address ([[account-email-proven]]), or a signed link of a mail (for that visit): every contact of the address, and the own one.
- Not confirmed: the own contact alone. When that contact is not known to be the account's own, none ('' as the condition): the save writes no opt-in, list, SMS answer or consent row; a new address is still written.

## How is a contact known to be the account's own?
- `pg_email_contact_own()`: its `create` line in `audit_log` has source `site` and the account's id, or no id and a time within 10 seconds of `user.user_created` (a sign-up writes both in one request).
- No line counts as not known: made by staff, an import or an application, merged, older than the log, or aged out of it. Confirming the address opens the page either way.
- A place where the site makes a contact for a signed-in member writes that line (`pg_audit_site_record('create', …)`), or the member's own contact counts as somebody else's. The name form of the address book was missing it.

## What do a registration and a membership write?
- `pg_member_register()`: the new contact only. `pg_member_activate_write()`: the member's contact, and the others of the address only when the link mailed to it or the provider confirmed it.

## What does the consent log say?
- Source `account_unproven`: a save by an account whose address is not confirmed, a new address given in that save included. It is not in `pg_consent_log_proving_sources()`, so it lifts no bounce or complaint block.

## What about answers written before?
They cannot be told apart from honest ones: nothing is mended backwards.

Tests: `tests/email_answers_contacts_test.php`, `tests/member_moves_shared_address_test.php`. Related: [[account-speaks-for-proven-address]], [[consent-log-writers]], [[member-moves-shared-address]], docs/memory/commerce/guest-becomes-member-hunt.md
