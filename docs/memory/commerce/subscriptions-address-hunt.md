---
name: subscriptions-address-hunt
description: The bug hunt of a subscription's delivery address (2026-12-28), from the choice in My Account, the panel, the API and the assistant to the renewal order: what was fixed, what read clean, what was left
module: subscription_address, subscription_address_account, subscription_address_shop
---

## Which area was hunted?
- The delivery address of a subscription (`subscriptions-delivery-address.md`): the choice in My Account, on the Subscriptions screen and over the Site API, and what each renewal does with it. Read in the code and tried by unit tests over a stand-in database (PR #22569); no page was opened.

## What was fixed?
- A renewal to a PO box chosen later kept the first order's courier although Edit Shipping Method says it takes no PO box (and a box-only method was kept for a street): `pg_subscription_address_method()` asks the tick when the kind of address changed. Send the goods again uses the same function.
- An address book entry removed while the payment service was asked sent the parcel to the first order's address, and an edited one parted the tax's place from the parcel's: `pg_subscription_renewal_first_order()` reads the address once, before the charge.

## What read clean?
- Who may choose what: the owner check of the form, the panel, the API and the assistant's card; the second check inside the lock; a paused, held, past due, cancelled or ended row.
- Tax: another country or state, tax inside the price, a reverse charge or an exemption that ends with the move, another currency, the amount until the notice's date and the preview beside each choice.
- The recipient's copy: name, phone, district in Turkey, the courier's note only for the same place; the account's current e-mail on the order; the last renewal's place as the next one's comparison.
- Several subscriptions on one entry, and the question before it is removed; the events never hold the address; export and erasure.

## What was left as it is?
- `pg_subscription_address_write_recipient()` answers null both for "nothing chosen" and for a failed INSERT, after which the first order's recipient is copied. No input that makes the INSERT fail was found: both tables have the same columns.
- My Account goes on saying that the chosen address is gone while the customer has no other address to choose: the sentence is true, and there is nothing to save.
- My Account shows a current entry that can no longer be chosen as disabled and not ticked; the panel keeps it ticked. Only the look differs.

Related: docs/memory/commerce/subscriptions-delivery-address.md, docs/memory/commerce/subscriptions-address-my-account.md, docs/memory/commerce/subscriptions-address-shop.md
