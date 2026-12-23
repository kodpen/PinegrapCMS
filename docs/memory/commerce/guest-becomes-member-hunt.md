---
name: guest-becomes-member-hunt
description: Bug hunt of a guest who later becomes a member with the same e-mail address (2026-12-23): what the new account takes over, what stays with the contact, what read clean, what was left
---

## What does an account opened later take over from the person's time as a guest?
- The cart and the wish list of the session it is opened in, when that order has no account yet (`sign-in-half-way-hunt.md`); capitals in the address make no difference.
- Not the orders completed before: a guest order joins an account only while it completes, and only an account whose address is proven (`order-completion-account.md`). My Account lists the account's own orders, so reviews ("bought it") and tickets of a guest order stay out too.
- Not a guest's bookings: `pg_booking_customer_rows()` reads `bookings.user_id`. The link in the booking's e-mail still opens it (`booking-manage.md`).

## How many contacts does such a person have?
- One for each guest order and one more for the registration: `pg_member_register()` always makes a contact. The figures by address (`customer_values.php`) and campaigns, which skip a repeated address, count one person.
- What reads by contact sees them apart: the ERP account (`erp_account_for_contact()`), the Workspace customer card and an audience rule on orders. A member who bought only as a guest is "has not bought" there.
- An account made in Create User has no contact until My Account Profile is saved or staff link one.

## What of a membership bought as a guest?
- Seen with product M20 and auto-registration off: the order's contact gets the member ID (the order's reference code) and the end date; no account is opened, because the product names no private folder (`order-access-account.md`). The receipt page does not show the member ID.
- The Membership entrance opens an account on that contact with the member ID and the last name. An account registered before with that address stays without the membership: members' pages refuse it, and the entrance refuses the address as in use. Staff link the account to the contact.

## What read clean?
- Registration with other capitals, auto-registration at the checkout, Create User for an address that has guest orders, the first save of My Account Profile (the most careful e-mail answer of the address is kept).
- Deleting the account: its order, contact and form record stay and open in the panel; the address can register again, without the old order.

## What was left, and why?
- Issue #18651: a per-customer usage limit counts a member's own orders or a guest's, never both.
- Issue #18652: a "new customer" offer never looks at a guest's earlier orders. Both are in `includes/fn/ecommerce.php`, which other work held.
- Issue #18653: saving Email Preferences unchanged takes the address off lists joined as a guest. It waits for #18629, which changes the same files.
- Not walked with real rows: a booking, a stock notice, a review and an ERP account of such a person (read in the code), and Import Users.

Related: docs/memory/commerce/sign-in-half-way-hunt.md, docs/memory/commerce/order-completion-account.md, docs/memory/core/member-registration-hunt.md, docs/memory/core/person-records-merge-census.md
