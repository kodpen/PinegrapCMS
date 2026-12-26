---
name: consent-log-checkout-writer
description: The checkout writer of consent_log (source checkout): where pg_consent_log_checkout() is called, which posts write a row, which buyers get none
---

## Where is the checkout consent row written?
- `pg_consent_log_checkout()` right after the `UPDATE contacts` that writes `opt_in` (billing_information.php, express_order.php's update-cart post, submit_order()'s express block), with that value, so a submit later refused or never paid keeps its row. SMS: same call.
- Where the order does not update the contact, `pg_checkout_opt_in_alone()` calls it ([[checkout-consent-always-kept]]).
- That UPDATE carries `opt_in` through `$sql_opt_in` (`pg_checkout_opt_in()`): without the box a found contact is not written and a new one gets 0 (`opt-in-not-asked.md`).

## Which posts write one?
- Only for `opt_in_displayed === 'true'` and an answer that was written ([[checkout-marketing-boxes]]), never while ghosting; an address `validate_email_address()` refuses stays out.
- A designed express order posts `opt_in_displayed=true` only when `_eo_tree_asks_opt_in()` finds the box after the visibility and section bindings.

## Who gets none?
- A page that drew no box, a visitor while staff are ghosting, and a yes given beside another address or number than the contact's own, where the order does not update the contact.

Related: docs/memory/core/consent-log-writers.md, docs/memory/commerce/checkout-kvkk-notice.md
