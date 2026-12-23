---
name: guest-becomes-member-hunt
description: Bug hunt of a guest who later becomes a member with the same e-mail address (2026-12-23): what the new account takes over, what stays with the contact, what read clean, what was left
module: email_preference_lists
---

## What does an account opened later take over from the person's time as a guest?
- The cart and the wish list of the session it is opened in, when that order has no account yet (`sign-in-half-way-hunt.md`); capitals in the address make no difference.
- Not the orders completed before: a guest order joins an account only while it completes, and only an account whose address is proven (`order-completion-account.md`). My Account lists the account's own orders, so reviews ("bought it") and tickets of a guest order stay out too.
- Not a guest's bookings: `pg_booking_customer_rows()` reads `bookings.user_id`. The link in the booking's e-mail still opens it (`booking-manage.md`).

## How many contacts does such a person have?
- One for each guest order and one more for the registration: `pg_member_register()` always makes a contact. The figures by address (`customer_values.php`) and campaigns, which skip a repeated address, count one person.
- What reads by contact sees them apart: the ERP account (`erp_account_for_contact()`), the Workspace customer card and an audience rule on orders. A member who bought only as a guest is "has not bought" there.
- An account made in Create User has no contact until My Account Profile is saved or staff link one.

## What did it fix?
- Saving Email Preferences unchanged took the address off the lists joined as a guest (#18653): the page read the account's own contact, the save wrote every contact of the address.
- Now `pg_email_lists_shown()` (`includes/fn/email_preference_lists.php`) reads the boxes for the page, the designed widget and the save: over every contact of the address when the account's address is proven, else over the own contact only. A signed e-mail link that opens the page counts as proof.
- Another contact of the address takes only an answer that was changed (`pg_email_list_answer_for()`); the own contact keeps its refusal as before.

## What read clean?
- Registration with other capitals, auto-registration at the checkout, Create User for an address that has guest orders, the first save of My Account Profile (the most careful e-mail answer of the address is kept).
- Deleting the account: its order, contact and form record stay and open in the panel; the address can register again, without the old order.

## What was left, and why?
- Issue #18651: a per-customer usage limit counts a member's own orders or a guest's, never both.
- Issue #18652: a "new customer" offer never looks at a guest's earlier orders. Both are in `includes/fn/ecommerce.php`, which other work held.
- Not walked with real rows: a booking, a stock notice, a review and an ERP account of such a person (read in the code), and Import Users.

Related: docs/memory/commerce/sign-in-half-way-hunt.md, docs/memory/commerce/order-completion-account.md, docs/memory/core/member-registration-hunt.md, docs/memory/core/person-records-merge-census.md
