---
name: bug-hunt-areas-screen-order-shipment
description: The screen hunt of View Order's shipment card and the "Mark Shipped Selected" confirmation (2026-11-29, bug-hunt-areas-11): what was opened, the issue opened, what was read clean
---

## Which area was it?
- `screen-order-shipment` of `bug-hunt-areas-11.md`: View Order's shipment card with "Mark as shipped" and the line about the shipping e-mail, and the confirmation of "Mark Shipped Selected" on All Orders, held against `ui/daily-work-drawing.md`, board B. Code: `view_order.php`, `view_orders.php`, `edit_orders.php`, `includes/fn/order_ship_mark.php`.
- Held and not touched: `assets/css/backend.src.css` (open PR #12386), `assets/js/backend.src.js` (open PR #12376).

## What was found?
- Issue #12405: at 1,440 px the Ship Date and Delivery Date boxes start 15 px below the Tracking Numbers box; `.pg-shipment-fields-row` stretches its grid items, and the date fields' label rows take the extra height. Left to the issue because an open PR held `backend.src.css`; fixed by #12418 (`align-items: start`).
- Nothing fixed in product code.

## What was opened and read clean?
- On a sandbox, 1,440 and 390 px, light and dark: a two-address order with the longest names (a 50-character ship-to name, company, street and city; a long SKU), one card with one line, an order shipped in full (no button), an order with no address ("Products" card only). No overflow, no page or console error, no PHP warning in the HTML.
- The e-mail line: none ("No shipping e-mail is set up…" with "Set it up"), ready ("The customer gets the shipping e-mail." with the contact's address).
- "Mark as shipped" with two typed numbers: today's ship date, the line shipped, both numbers saved as parcels, the order stays open with "The shipment has been marked shipped.".
- Failed save: the order cancelled after the screen opened shows "This shipment can no longer be marked shipped." and nothing is written.
- Return in a field saves with or without the mark drawn. A guided tour left open swallows the key, which looks like Return doing nothing; a check script must turn the tours off.
- Once one card is marked with tracking numbers, the other card's button goes: by the plan's rule "never offer where the bulk action would skip" (`commerce/order-mark-shipped.md`), not a fault.
- The bulk confirmation in both states at both widths, and pressing it with a mixed selection: "2 order(s) were marked shipped" with the warnings for an order with a tracking number and one shipped in full.

Related: docs/memory/workflow/bug-hunt-areas-11.md, docs/memory/commerce/order-mark-shipped.md, docs/memory/commerce/order-screen-shipment-card.md
