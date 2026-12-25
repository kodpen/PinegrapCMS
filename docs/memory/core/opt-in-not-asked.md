---
name: opt-in-not-asked
description: What is written to contacts.opt_in where the e-mail box was not shown: an existing contact keeps its value, a new one starts at 0 with the mark opt_in_unasked (pg_contact_opt_in_columns())
module: privacy, contact_unasked
---

## What is written to contacts.opt_in when the e-mail box was not asked?
- An existing contact: nothing; it keeps the value it holds. A contact made by that sign-up or checkout: `0`, written by the code, never the column's default 1, with `opt_in_unasked` = 1: that 0 is no refusal of the address (`new-contact-keeps-opt-out.md`).
- No consent_log row, as before: nothing was answered.
- Where the box was asked, the answer is written as before ('1' only for a 1) and the mark goes.
- Owner (2026-12-15): `workflow/decisions-made-product-239.md`.

## Which function decides, and who calls it?
- `pg_consent_contact_opt_in($asked, $new_contact, $answer)` in `includes/fn/privacy.php`, pure: '1', '0', or null (write nothing). `pg_contact_opt_in_columns()` and `pg_contact_opt_in_sql()` (`includes/fn/contact_unasked.php`) take the same three and give both columns; the writers call these.
- `pg_member_register()`: the new contact's INSERT takes it with `$opts['opt_in_asked']`; the other contacts with the same address are updated only when something is written.
- `pg_member_activate_write()`: the matched member contact and the same-address contacts take `opt_in` only when something is written.
- `pg_signin_create_member()` (provider sign-up, `includes/fn/signin.php`): the new contact takes `pg_contact_opt_in_sql(false, true, 0)`; no other contact is written.
- Checkout: billing_information.php, express_order.php (update-cart post), submit_order.php (express block) build `$sql_opt_in` from it, asked when the post carries `opt_in_displayed === 'true'`; the new contact is `$new_contact_id` / `$contact_made_here`.
- The INSERT of billing_information.php, express_order.php and submit_order.php takes `pg_contact_opt_in_sql(false, true, 0)` too, so a buyer who leaves "update my contact" off gets a contact at 0; the UPDATE writes an asked answer after it.
- Create Contact on Edit User, `pg_contact_quick_save()` and E-mail Preferences: the new contact's INSERT takes the same call (`new-contact-keeps-opt-out.md`).

## How does a page with a layout of its own say whether it asked?
- Registration and membership entrance (every layout, the default screens too), billing information and express order print a hidden `opt_in_displayed` "true"; `pg_layout_opt_in_marker()` empties it when the rendered layout holds no control named `opt_in` that a visitor can answer.
- A box a layout adds by script is not seen: it counts as not asked and its tick is not written.
- `pg_sign_up_opt_in_asked($_POST)` reads it for an entrance post without `pg_widget_id`. No such field at all (a page opened before the update, a form a site wrote by hand): asked only with a ticked box, so no refusal is written that nobody gave. A hand-written form that wants its unticked box recorded posts the field itself.
- The field only says that the question was there: the yes is still the ticked box, and "true" without a tick is a no.
- Custom form, designed or classic with a layout of its own: `opt_in_not_drawn` (`consent-log-writer-gaps.md`).

## What stays as it was?
- `orders.opt_in` still follows the old rule (no box with 'false' is 1, a designed order without the box is 0).
- A signed-in buyer whose card is not updated: the contact found is not written at all.

## Why?
- Before, a sign-up on a page without the box wrote 0 to every contact with that address, so a newsletter subscriber who signed up was unsubscribed; a designed express order without the box did the same to the contact it updated.

## Tests?
- `tests/opt_in_not_asked_test.php` (the rule, that each path above uses it, the entrances' and the custom form's hidden fields); `tests/checkout_opt_in_consent_test.php` (the log call after the UPDATE).

Related: docs/memory/core/new-contact-keeps-opt-out.md, docs/memory/core/consent-log-writer-gaps.md, docs/memory/core/consent-log-checkout-writer.md
