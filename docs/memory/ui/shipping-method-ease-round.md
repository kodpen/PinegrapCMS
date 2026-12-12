---
name: shipping-method-ease-round
description: Ease round ER5 of Create and Edit Shipping Method: what stopped "a courier with a flat price, free over an amount, not on Sundays", the cards now, what is left
---

## What stopped the job (sandbox, 2026-12-11, 1440 and 390 px)?
- "Free over an amount" hid behind "Enable variable base rate": nothing said a rate of 0 there is free shipping.
- Four day sets (Handling on, Ships on, Transit on Sunday, Available on) with no line saying which does what; Available on stood in another card at the bottom.
- Each ticked Available on day opened a Cut-off time box: seven boxes on a new method.
- Code, Carrier Title and the carrier's tax number stood between the name and the price; the zones sat mid-card after the address switches.

## How is the screen laid out now?
- `pg_shipping_method_form_cards()`, form column top down: Name and price (name, message with a help line, Base Rate, the variable switch with "a rate of 0 there is free shipping over that amount", the bands; weight and item rates in a `pg_sub_fold()` "Weight and item rates", open when one is filled).
- When it runs: Available on, Ships on, Handling on (each a group label, a line saying what it means, `aria-labelledby`/`aria-describedby`), Handling Time, Base Transit Time, Transit on Saturday/Sunday with one line.
- Where it goes: Allowed Zones (with the No zone warning), street address, PO box, pickup location.
- Advanced: folds "Carrier and invoice" (Code, Carrier Title, tax number, Service, Carrier Service, Real-Time Rate; state the carrier title, code or Not set) and "Dates and times" (Start/End Time, Excluded Dates, End of Day, the seven cut-off times in a grid, Adjust Transit for Country; state "Offered until …").
- The status column (Enabled, Protected) and the save bar are unchanged.
- A cut-off time posts whether its day is ticked or not, as before (a collapsed box posted too).

## What pins it?
- `tests/shipping_method_screen_field_names_test.php`: the 70 posted names, the loops expanded, the same before and after (#15042). The group label test is in `tests/commerce_form_group_names_test.php`.

## What is left?
- The variable base rate bands still open in a popover box under the switch, three rows with "or" and "if recipient subtotal is at least".
- Architect (2026-12-12): "Primary/Secondary Weight Rate" stay: their Turkish is settled (`commerce/shipping-panel-terms.md`), the keys are shared and the fee help says what they mean.
- A plain "free over" row for the rate bands is a new feature, left out of the second ease round.
- Automation note: typing into a money box after a Tab and moving focus several times once read "50" as 0,50; filling it read right. Not reproduced by hand.
