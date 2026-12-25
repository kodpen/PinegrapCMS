---
name: subscriptions-said-before-buying
description: Where a buyer reads that a product is charged again, how much and how often - the product page, the cart, the checkout, the distance contract (#20974, #20996)
module: renewal_words, widgets_cart, widgets_catalog, legal_documents
---

## Where does the buyer read that a subscription renews?
- Symptom (#20974): with the first payment today (Start 0 days, the default) no page said that the amount is charged again; only a later start drew "Recurring Charges", without its period.
- Product page: a sentence above Add to Cart (`__renewal_words`), also for the variant picked. Cart and express order: a box above every checkout / Complete Order button (`__renewal_notice`), a line for each subscription. Distance contract and pre-information form: under the item's name in `^^order_lines^^`, whatever the template's text.
- Example: "After today's payment, AED 39.90 is charged again every month until it is cancelled." / "AED 81.90 is charged every month from 30/12/2026, 12 payments in all."

## How does it reach a saved layout?
- `pg_renewal_place()` and `pg_renewal_place_product()` (`includes/fn/renewal_words.php`) put the element into the tree being drawn when the token is placed nowhere; the saved tree is not written. A design that places the token keeps its place.
- The classic cart, express order and order preview already list each recurring line's frequency and the totals by period: nothing was added there.

## Which amount and how many payments are said?
- The amount is the first renewal's, tax included, a price change on the way counted; the cart uses its estimated tax. A changed address on the checkout redraws the box from `eo_tax_totals` (`renewals`).
- "12 payments in all" counts today's payment. A legacy gateway that keeps its own profile charges the number after today's.
- A line whose only payment is today says nothing. The notice names the schedule even where no gateway that renews is set up.

## What does has_recurring_items mean?
- It is on when something in the cart is first charged on a later day, not for every subscription: designs lean on it, so it stayed and its label in the designer was corrected. `has_recurring_products` is the flag for any subscription in the cart.

Related: docs/memory/commerce/subscriptions-overview.md, docs/memory/commerce/subscriptions-later-start.md
