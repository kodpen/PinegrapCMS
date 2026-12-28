---
name: order-access-account
description: Access an order sells (private folder, membership days): the account it opens (#17809), the checkout's lines, the staff's notice and bell row while it waits
module: order_access_account
---

## When does an order open an account although the page's switch is off?
- When a line's product has Grant Private Access on and a folder chosen (`pg_order_access_folders()`): nobody could open the folder without an account. `pg_order_access_opens_account($switch, $lines)` is asked by the checkout (`submit_order()`) and the payment service's message (`pg_order_complete_from_payment()`). Any other order follows the switch.
- A product that only sets the start page (send-to page, no folder) does not count.

## What does each address get?
- `pg_order_auto_register()` decides, as for the switch (`order-completion-account.md`). No account: one is opened, the access given, the receipt e-mail carries the set password link. A verified account: the order joins it, the access is given.
- An account that is not verified, or a blocked address: a guest order, nothing given. Nothing gives it later by itself; staff do it by hand.
- The link travels in the receipt: a checkout page whose Order Receipt E-mail is off mails none, as with the switch on.

## What does the visitor read before paying?
- `pg_order_access_checkout_line($order_id, $signed_in)`: (what a quantity gives: `order-access-sale.md`) one `alert-info` line, for a visitor not signed in whose cart sells a folder or membership days: an account will be opened (folder), and whoever has one signs in first, with a Login link that comes back to the checkout with the cart (#18612).
- Signed in as a site user (role 3), the line names instead what the account already holds without an end (`pg_order_access_held_lines()`), on the folder or on any folder above it (#19396): buying it again adds nothing. Staff ordering for a customer read neither.
- Drawn by the express order page (system layout, and `$messages` of a custom layout), the Express Order widget (above the form, designed or plain), and Order Preview (page and widget).
- It is printed directly, never added to the form's messages: those stay in the session and a Messages element prints them once, so a line removed from the cart would still be told.

## What does staff read?
- `pg_order_access_waiting($order_id)` works out from the order as it stands which folders and membership days wait and why (`unproven`, else `none`); `pg_order_access_waiting_html()` is the notice View Order draws above the order's head. No column keeps it.
- Membership days wait when the days went to the order's own contact and the account with the billing e-mail ends earlier (`pg_order_access_membership_waits()`). An account whose end is already later than that shows no notice.
- Nothing waits for: an incomplete or cancelled order, a counter sale, a line refunded in full, a folder the account with the billing e-mail opens as long as the order sold it (`pg_order_access_folder_given()`: on it or on a folder above, without an end or to the order's day plus the days bought). A right that ended earlier, a student's last course, does not count (#22977).

## When does the bell tell it?
- Once an order: action `access_waits`, type warning, `title` = order number, `order_id`. `pg_order_complete()` writes it (`pg_order_access_notify()`) behind its lock, so both completions do and a repeated payment message does not.
- Only when `pg_order_access_waits()` holds and the order screen shows its notice: an account not verified that already opens the folder for as long as the order sold it gets no row. A subscription's renewal writes none.
- "Access waits #<number>", text "Give the access by hand; the order says why."; opens View Order. Seen by whoever sees `oversold` (commerce on, `manage_ecommerce`, an API caller `orders:read`); module `shop`, no device push.
- The row stays until deleted in the bell; deleting the order deletes it.

## What else is lost without an account?
- Membership days go to the order's contact, reward points to the account. Neither opens an account: owner decided folder access only.

Tests: `tests/order_access_account_test.php`, `tests/bell_row_test.php`.

Related: commerce/order-access-after-sale.md, commerce/order-completion-account.md, commerce/order-cancel-folder-access.md
