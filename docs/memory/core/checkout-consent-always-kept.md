---
name: checkout-consent-always-kept
description: A signed-in buyer's marketing answers at a checkout that does not update the contact ("Update my contact info" off or missing): when a yes and a no are written, for whose address and number
module: checkout_opt_in
---

## What is written where the order does not update the contact?
- Owner (2026-12-26): a signed-in buyer's answer in a marketing box is written whether or not the contact is updated and whether or not the page has the "Update my contact info" box, because the box is a question of its own.
- `pg_checkout_opt_in_alone()`, called in the three handlers' "not updated" branch, writes the answers and nothing else of the billing block. A box the page did not draw writes nothing.
- The box counts as it was drawn for that buyer: empty over a refusal, so a yes there lifts it; ticked for somebody never asked, so left alone it is a yes.
- Architect (2026-12-26): a no is written for the contact's own address whatever was typed. A yes only beside the contact's own address (`pg_email_address_matches()`: letter case and spaces do not count), or where the contact has none; beside another address nothing is written, no row either. The mobile number alike (`pg_checkout_opt_in_own()`).
- The number is `contacts.mobile_phone`, read by the card's country, else the order's. One that cannot be read is another number, not none.
- The order form widget only fills the cart and draws no marketing box; its checkout is one of these pages.

## Tried?
- Sandbox (MariaDB): "Update my contact info" off and missing, on both classic and both designed pages: yes, no, left alone, a refusal's empty box ticked, another address and number typed, other letter case.

Tests: `tests/checkout_consent_always_kept_test.php`.

Related: [[checkout-marketing-boxes]], [[consent-log-checkout-writer]], docs/memory/commerce/checkout-contact-card-update.md
