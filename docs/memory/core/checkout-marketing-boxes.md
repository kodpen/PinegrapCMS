---
name: checkout-marketing-boxes
description: What the e-mail and SMS boxes of a checkout start with over a refusal, and what the e-mail box's answer writes for a proven, an unproven and a guest buyer
module: checkout_opt_in
---

## What do the marketing boxes of a checkout start with?
- Architect (2026-12-26), within #2431: a signed-in buyer who holds a refusal finds the box empty. Left alone it writes nothing; ticked it is an answer.
- `pg_marketing_box_start($channel, $contact)` answers for both boxes. E-mail: empty when the contact, another contact of its address or the consent log holds a refusal (`pg_marketing_address_refused()`). SMS: the person's last `sms:marketing` row. Custom forms ask it too (`pg_cf_sms_start_value()`).
- `pg_marketing_box_value()` fills the control on Billing Information and Express Order, classic, custom layout and widget. A guest and a buyer nobody asked keep the ticked box; a stored yes draws no box.
- Answers written before this rule are left as they are.

## What does the e-mail box's answer write?
`pg_checkout_opt_in()` decides, before the contact takes the billing address; `pg_checkout_opt_in_spread()` writes the rest after it. `billing_information.php`, `express_order.php` and `submit_order.php` call both.

| Buyer | Yes | No |
|---|---|---|
| Address proven | own contact; every contact of the address where it had refused | every contact of the address |
| Signed in, not proven | own contact; where the address refused it waits for the proof | own contact; the others at the proof |
| Guest | the order's contact; nothing where the address refused | the order's contact |

- A yes lifts a refusal only where the box was drawn empty. Drawn ticked (no contact yet, another address typed), a yes cannot be told from a box left alone: nothing is written and nothing waits.
- A guest who unticks and later ticks the box of the same order takes back the own answer (`$except`).
- Staff signed in as the buyer count as not proven and leave nothing waiting.
- `orders.opt_in` keeps the box's value whatever the contact takes.
- A checkout's yes lifts no bounce or complaint block.

## Tried?
- Sandbox (MariaDB), orders placed on Billing Information and Express Order, classic and designed, box untouched, ticked and unticked, by a proven, an unproven, a never asked buyer and a guest. The pages opened in Turkish and English.
- The designed Express Order has no visibility flag for the e-mail box, so it draws it over a stored yes too, ticked.
- The SMS box with a Turkish (`0532…`) and a US number (`+1212…`, `212…` with the country US): ticked and unticked are written on both designed pages. A signed-in buyer's answer is not written where the page has no "update my contact" box (asked, poll 570).

Tests: `tests/email_answers_unproven_test.php` (what is written), `tests/checkout_billing_email_opt_out_test.php` (the screens and handlers).

Related: [[email-answers-unproven]], [[sms-consent-box]], [[consent-log-checkout-writer]], [[opt-in-not-asked]]
