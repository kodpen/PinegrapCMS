---
name: site-forms-sent-hunt
description: How a program sent every form a visitor or a customer meets on the site, nine ways each: what it mended (PR #23524), what read clean, what it did not reach
module: request_lists
---

## How is the walk repeated?
- On a sandbox, each form of a page is read from its HTML and sent nine ways; the stored row comes from the database's row log, beside the PHP log and the SQL warnings. The panel's forms: `core/request-lists-record-forms.md`.
- Wait 3 seconds after a source change (the server keeps compiled files for 2), and run one walker at a time: two mix their rows.

## What did it mend?
- A privacy request stored "Array" for a field sent as a list, and My Account's profile emptied the stored value; both said it went through. `pg_request_take_fields()` (`includes/fn/request_lists.php`) refuses the list in words and keeps the other fields as typed.
- A country, state or address type not offered was saved: `commerce/address-places-not-offered.md`.
- The quick add of an order form read a product id its query did not select, so the piece limit was asked for no product; an unknown product is now "Sorry, the item is not currently available."
- The boxes of the booking link page had no `maxlength`, so a longer name was cut without a word.
- `passkey.php` (`passwordless`) and `order_return.php` (`action`) wrote "Array to string conversion" to the log for a list.
- Nine more panel and address forms refuse a list (#23514): both calendar event forms, cart quote, featured and new items, supplier feed, submitted form, markets, the Workspace calendar feed, the address book.

## What read clean?
- Custom forms, sign-in, registration, member sign-up, forgotten and changed password, e-mail preferences, comments, order forms, add to cart, cart, shipping method and preview, track shipment, queue kiosk, survey answer, event reservation, booking link, order cancellation, return request, contract withdrawal (both steps), site watcher.
- About 65 site endpoints were also sent every field as a list, signed in and not.

## What stays as it is?
- A referral source not offered is stored as sent. An offer code, card data and the recipient's name are not drawn again after a refusal, by design.
- The notification of an order by a buyer with a 50 + 50 letter name is cut to 100 characters.

## What did it not reach?
- Sent only as lists, not walked nine ways: changing a booking from its link, stock notice, volunteer pages, order proof, ERP quote answer, course actions, support request, visitor chat. Not sent: a payment at a real gateway, a waiting list of a full event date.

Related: docs/memory/core/request-parameter-arrays.md, docs/memory/commerce/address-places-not-offered.md
