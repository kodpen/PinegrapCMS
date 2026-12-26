---
name: email-answers-unproven
description: A marketing answer given before the address is confirmed: which door is proven, what is written, what waits for the proof, locked boxes, source account_unproven, the İYS push
module: email_answers_unproven
---

## What does an unconfirmed address change?
- Architect (2026-12-26): an address nobody has proved changes its own contact only.
- E-mail Preferences: a no goes to the own contact; a yes is never written, it waits. A new address given in the same save counts as unconfirmed for that save.
- Registration and the Site API sign-up: a yes goes to the new contact, but not where another contact of the address refused (`pg_marketing_address_refused()`): then it waits, and the person is not told. A box shown and left empty goes to the new contact, and to the others at the proof; a sign-up without the box carries nothing.
- A refusal the own contact carries to a new address (`pg_email_keep_opt_out()` with `$site`) goes to the address's other contacts at the proof. The other way round, the address's refusal reaches the own contact, it does so at once. Staff, imports and the API are not bound by this.

## Which door is proven?
| Door | Proven |
|---|---|
| E-mail Preferences, signed in | when the account confirmed the address (`pg_email_account_proven()`) |
| Signed link of a mail, one-click unsubscribe | yes, for that visit; a no is the whole address's |
| Membership activation | yes: the link mailed to it, or the provider |
| Registration, Site API sign-up | no; the page behind a sign-up's link: yes ([[sign-up-link-page]]) |
| My Account Profile, affiliate form, change of address | ask nothing; they only carry a refusal |
| Checkout, signed in | when the account confirmed the billing address; a guest never ([[checkout-marketing-boxes]]) |
| Custom forms | own contact only; a double opt-in by its link |

## How does an answer wait, and when is it applied?
- `pg_email_answer_keep()` writes a consent log row with source `account_unproven`: `pending` for a yes, `refused` for a no. A no at a sign-up or a checkout waits by its own `refused` row, which exists only where the box was shown. No column was added.
- `pg_user_email_verified_stamp()`, the one place every proof passes, calls `pg_email_answers_kept_apply()`: the account's last waiting answer is written to every contact of the address with source `account`, unless a newer answer of the address stands. A newer yes of another account's sign-up or a guest's order does not count, a refusal always does. A list is joined only while it is open, and with the first box on.
- Staff signed in as the member leave nothing waiting.

## What does the source account_unproven keep out?
- It is not in `pg_consent_log_proving_sources()`: it lifts no bounce or complaint block. The proof lifts it.
- `pg_iys_push_rows()` and `pg_iys_own_answers()` leave it out, so İYS hears the answer at the proof. A refusal pulled from İYS that is newer than a waiting yes gets its row (`pg_iys_ends_waiting()`), also where the contact holds a no already, so the proof does not apply the yes. A registration's yes that was written goes to İYS as `signup`.
- Read as no consent by the retention rules, form subscriptions and the Workspace's Undo.

## What does E-mail Preferences draw?
- The boxes that could only be switched on are disabled (`pg_email_boxes_locked()`), all of them when the contact is not known to be the account's own. The sentence and the "Confirm my address" button stand above them ([[confirm-my-address]]).
- The designed widget is one form: `pg_email_note_apart()` leaves the button in the card with `form="pg-confirm-address-form"` and puts its form after the widget's; `pg_email_note_place()` finds the place above the opt-in box.

Tests: `tests/email_answers_unproven_test.php`. Related: [[email-answers-own-contacts]], [[consent-log-writers]], [[email-address-moved]]
