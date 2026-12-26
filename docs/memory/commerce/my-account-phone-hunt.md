---
name: my-account-phone-hunt
description: Bug hunt (2026-12-25) of the customer's own pages on a phone (My Account, View Order, receipt, returns, subscriptions, address book, bookings, tickets, quotes): what was fixed, what read clean
module: widgets_row_fit
---

## What was opened?
- On a sandbox, 320, 390, 768 and 1,440 px, light and dark, in English, Turkish, German and Arabic: the classic pages (built-in and custom layout) and sites made from the Online Store, Gym, Theatre, Hair Salon and Music templates.

## Why does a row of the designed address book or Totals card wrap?
- `pg_sw_fit_rows()` (`includes/fn/widgets_row_fit.php`) adds `flex-wrap`, `text-break` and `ms-auto` while the widget is drawn: a saved page keeps the classes it was made with. A row its designer gave a wrap, nowrap or column class stays. The designer's starters carry the classes themselves; the receipt e-mail is left alone.
- Before (#20562): Edit and Remove of a saved address stood outside the page beside a long street (588 px wide at 390, 638 in German); at 768 px "Gesamtsumme" and a five-digit total ran into each other and out of the card.

## What else was fixed? (#20562)
- The built-in My Account screen cut its order and address tables at the page's edge; each table scrolls in its own box now.
- A subscription's or an event's name without a space widened My Account and the tickets page (`.text-break`). Bootstrap's right to left sheet has no `.text-break`; `pg_rtl.css` adds it.
- Classic order pages, one line on a phone: "1 -$499.95" (the dash meant nothing was shipped), "Monthly1", "2 (2)$299.95", the amount before the price. The dash is hidden there, the cells have a gap, the price comes first.
- Recurring Charges on View Order had a "(Shipped)" heading with no cell under it, so the price stood under it and the amount under "Price".
- "Monthly" and "[no limit]" of a payment schedule stood in English in every language.
- The hairlines of the totals rows were as short as their texts: `livesite.src.css` lays the row out as flex up to 768 px, where the shipped themes begin to float.
- In a right to left language the classic lines began on the left (`pg_rtl.css`, up to 767 px).

## What read clean?
- No order at all and 300 orders; an order of 100 lines; several recipients, a gift card, a pre-order, returns in three states, a cancelled, an unpaid and an open order, tax inside the price, JPY and KWD, an amount of nine digits.
- The receipt page, My Profile, e-mail preferences, favourites and inbox without entries, the printed order, a cart quote's page, a booking's page (confirmed, requested, cancelled, past), store credit.
- The address form: a refused save keeps what was typed and says what is missing, a double press saves once, Back shows the form, the keyboard reaches every button.

## What was left?
- The custom receipt layout names Price and Amount on a phone but not the quantity.
- `livesite.min.css`, kept by hand, has no rule for the totals' hairlines; the shipped classic styles link the `.src.css`.
- At exactly 768 px a right to left classic order still starts on the left.
- Not tried: a bundle's parts, a real card payment refused, volunteering, requests to review a product, invoices of the ERP.

Tests: `tests/my_account_phone_hunt_test.php`.

Related: docs/memory/commerce/my-account-hunt.md, docs/memory/designer/order-view-forms-hunt.md, docs/memory/commerce/classic-order-page-kept-facts.md
