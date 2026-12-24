---
name: checkout-billing-email-opt-out
description: Checkout writes the billing e-mail to the buyer's contact: an address that had unsubscribed stays unsubscribed when the e-mail box was not drawn, and waiting campaign e-mails follow (#18244)
module: email_address_moved
---

## Does a billing e-mail that had unsubscribed stay unsubscribed after an order?
- Yes. Where the e-mail box was not drawn, the contact UPDATE of the checkout is followed by `pg_email_keep_opt_out()` when `pg_email_given()` says the contact got another address: with one contact of the address opted out, all are.
- Three doors: `billing_information.php`, `submit_order.php` (express block), `express_order.php` (update-cart post; the Express Order page and widget).
- Before, the buyer's contact took the address and kept its own yes, so a campaign was sent to a person who had unsubscribed.

## When is the opt-out not looked at?
- The box was drawn: its answer is written and stands (`pg_consent_contact_opt_in()` is not null). A yes stays with the buyer's own contact; a no goes to every contact of the address (#19035): before, another opted-in contact kept the address on the campaigns.
- The contact was made by this order: it starts at 0 and the other contacts of the address are not written ([[opt-in-not-asked]]).
- The same address in another letter case, or "update my contact" left off: the contact has no new address.

## Whose own 0 counts?
- A signed-in buyer's: a person who unsubscribed under the old address stays unsubscribed under the new one, as on E-mail Preferences.
- Not a guest's, nor that of an order staff place while ghosting (`$own_counts` false): the contact found through the order began at 0 because nobody was asked, and a second post with a corrected address would otherwise unsubscribe a subscriber who has it.
- A contact marked as never asked does not count, a member's neither ([[new-contact-keeps-opt-out]]).

## Which address do waiting campaign e-mails go to?
- The new one: `pg_email_move_waiting_mail()` runs after the UPDATE, whether or not the box was drawn. Before, they were dropped or went to the earlier address.

Test: `tests/checkout_billing_email_opt_out_test.php`.

Related: docs/memory/core/email-address-moved.md, docs/memory/core/opt-in-not-asked.md, docs/memory/core/consent-log-checkout-writer.md
