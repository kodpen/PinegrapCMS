---
name: subscriptions-address-my-account
description: The delivery address of a subscription in My Account: which rows show one, how the customer changes it among their address-book entries, what is said of the amount before saving, and a deleted entry
module: subscription_address_account
---

## Which rows show an address?
- A running row (active, past due, paused, held) whose first order's line was sent: "Delivery address: …" and "Change address" (PR #20136). Where a renewal goes is `subscriptions-delivery-address.md`; before, no page showed it (#18856).
- None: a product that is not sent, one collected at a pickup location, and a cancelled row, also while it "Runs until" a day: it is never renewed, so nothing more is sent, and `pg_subscription_address_set()` refuses it as `closed`.
- Written by `pg_order_view_address_lines()` like every order address, on one line; the first order's with its district.
- A chosen entry that is gone: one sentence says the subscription goes to its first order's address again.

## How is it changed?
- "Change address" opens the page with `?change_address=<id>`: a form in that row, so the entries are checked for one subscription only. No script. An id that is not the member's own opens nothing.
- The choices: the first order's address (entry 0), then every address-book entry. One that cannot be chosen is shown with its reason, "Complete the address" for an incomplete one. The save button is there only when another address can be chosen.
- It posts to `subscription_action.php` as `action=address`, `entry_id`. Another customer's subscription and one that does not exist get the same answer, also with no choice sent; so do another's entry and a missing one. A refused choice comes back to the open form.
- History: `address_changed` / `address_cleared` with `customer`. No mail or bell of its own; a new amount sends the price notice's mail.

## What is said of the amount before saving?
- `pg_subscription_address_preview($id, $entry)` runs the price notice's own code (`pg_subscription_price_notice_run_row()`) as if the entry were chosen, with a lock, event and mail that do nothing: amount and date are those the notice gives. The entry stands in `pg_subscription_address_tried()` meanwhile. The panel and the API can ask it for a dry run.
- Paused, held, or due while the charge waits for the shop: the amount without a date, "at least 14 days before it is charged".
- "The amount stays …": a told rise is taken back. A told decrease is charged first, so going back names a later date.
- A subscription in another currency says nothing while the notice tells it nothing.

## How does a customer add an address and come back?
- "Add an address" opens the Address Book with `?send_to=<the open form>`; its widget takes that before its "After saving" page, also after a refused try. The classic page goes to My Account. A site without such a page opens `update_address_book.php`.

## What does the Address Book say?
- Remove names the subscriptions delivered there, in the dialog, on the page without scripts and in the notice (`pg_subscription_address_book_uses()`). A new amount after a removal or an edit is told by the daily run, not at once.

## Where does it stand on a designed page?
- In the "subscriptions" section and so in the design templates that carry it (Florist, Gym, Courses, News, Magazine and others), and where My Account shows that section by itself (`my-account-subscriptions-placed.md`).
- Opened as design elements: `__subscription_address`, `__subscription_address_note`; the button and the form are in `__subscription_actions_html`, so a page opened before has them without the two lines.

Tests: `tests/subscription_address_account_test.php`, `tests/account_closed_blocks_test.php`.

Related: docs/memory/commerce/subscriptions-delivery-address.md, docs/memory/commerce/subscriptions-account.md, docs/memory/core/address-book-remove-asks.md
