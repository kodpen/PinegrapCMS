---
name: wedding-list-hunt
description: Bug hunt of a wedding list (2026-12-25, #20729): guests who buy presents for one couple, gift cards, a return by the receiver, erasure; whose billing address, the recipient's name; fixed, clean, left
module: cart_own_recipient, widgets_express_order
---

## Which story was walked?
- The Online Store template on a sandbox: a couple's account and favourites (a set, one sold out, one on pre-order, one engraved); guests who order for "Ayşe & Tom", two at once for the last pan; two gift card orders, four cards on one machine; payment, parcel, a return; the couple's erasure as a dry run.

## Why did one couple become two recipients?
- `get_recipient_options()` escapes the names for a liveform select, which prints them raw. The designed product page and order form escape again, so "Ayşe & Tom" was offered as "Ayşe &amp; Tom" and posted so: a second recipient, a second address and a second shipping charge. They ask `get_recipient_options(false)` now.

## Whose billing address does the express order start with?
- "My billing address is the same as my shipping address" starts ticked only when the one recipient is the shopper's own ("myself" in any language, or no name): `_eo_same_as_shipping_start()`. Before, it was ticked for a present too, and a guest who left it had the receiver's name and address on the order, the contact and the invoice.

## What read clean?
- The last piece goes to one of two buyers, the other is told. Four gift cards on one order; a card waits for its payment and names its sender. The packing slip has no price, no buyer's name or address.
- The couple's account opens none of the guests' orders; favourites, cart and checkout agree in euro. `&`, `'` and `<` in names, messages and engravings print once on the site, the mails, the order, the slip, the print, the ERP forms and the reports opened.
- An order never paid, cancelled by staff: the buyer gets the mail, no gift card is made. The orders CSV gives who paid, who receives and what; not whom a gift card is for.

## What was left?
- #20735: the buyer is mailed about a return the receiver brought back. #20736: erasure and export do not name other people's orders to the person. Both need a decision.
- No shared favourites, no "already bought" mark, no address or arrival day changed on a placed order, no list of who gave what: wishes, not faults. A pre-order in Favourites has no "ships from" note.
- Not walked: the couple's own page and its answer form (docs/memory/commerce/venue-for-weddings-hunt.md), a card payment, points and review requests, the invoices.

Tests: `tests/wedding_list_hunt_test.php`.

Related: docs/memory/commerce/wishlist.md, docs/memory/commerce/gift-for-another-hunt.md, docs/memory/commerce/cart-own-recipient.md
