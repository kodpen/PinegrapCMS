---
name: product-access-grants-hunt
description: Bug hunt of what a sold product opens for its buyer (2026-12-22): membership days, private folder access, contact group; the eight faults fixed, what read clean, what was left
module: order_completion
---

## What did the hunt fix?
- A member who bought a renewal signed out got no days: auto-registration gave the order to their account, the days went to the contact made at checkout. Whose membership: `order-access-contact.md`.
- Cancelling or refunding a purchase took folder days another order had paid for, and returning a never-ending line left it never-ending beside a limited one. The rule now: `order-cancel-folder-access.md`.
- A product with only a start page wrote an access row for folder 0; the buyer stood among My Private Users.
- After a recurring profile ended (rights 0, old end date kept) a new purchase counted its days from the old end. `pg_order_folder_access_running_end()`: only a row with rights 1 has an end to add to.
- "9999999" days ended past the year 9999, was stored as `0000-00-00`, and no refund could take it back. `pg_order_extended_until()` stops at `9999-12-30` (`platform/left-folder-at-the-deletion.md`).
- A renewal cut other contacts of the same member id that were lifetime or ended later (`pg_order_membership_others_sql()`).
- An ended PayPal recurring profile took the folder although another order still gave it (`pg_order_folder_access_profile_ended()`).
- Import Products stored "abc" or "-30" days as 0, for an access never ending, and "1.200" as 1 (`product-import-row-refusals.md`).
- Tests: `tests/product_access_grants_test.php`, `tests/order_folder_access_revoke_test.php`.

## What read clean?
- Counter sale and `POST /orders` (rights go to the picked contact's account), subscription renewals (`pg_order_complete()`), the payment message's completion, bundles (a component with private access is refused).
- The product screen, the list's quick edit, duplicating and the export carry the switch, the folder, the days, the start page and the contact group whole; a folder no longer offered stays selected and is named.

## What was left?
- Since fixed: an ended access on a subfolder no longer hides a running one on its parent (#17808, `platform/folder-private-access-walk.md`); an order without an account waits for one (#17809, `order-access-account.md`).
- A cancelled or refunded order keeps the product's contact group and the start page. Its membership days are taken back since #17812: `order-cancel-membership-days.md`.
- An ended profile ends the membership of its own contact only, not of others with the member id.
- What is taken back is read from the product as it is now: days or a folder changed after the sale change what a refund takes (no grants table, #7204).

Related: docs/memory/commerce/order-completion-hunt.md, docs/memory/commerce/memberships-hunt.md
