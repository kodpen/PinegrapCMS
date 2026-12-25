---
name: cart-link-order-owner
description: Whose account an order belongs to when a saved-cart link (?r=) is opened by someone else: whoever completes it (pg_cart_link_take_over(), PR #11463, #11435)
module: cart_link_owner
---

## Whose order is a cart opened through its link?
- Whoever completes it. Owner (2026-11-24): a signed-in opener takes it over, a guest opener leaves it with no account; the builder no longer lists it or sees the buyer's billing details (decisions part 109).
- `pg_cart_link_take_over()` (`includes/fn/cart_link_owner.php`) writes `orders.user_id` / `contact_id`; `pg_cart_link_owner()` is the pure rule. It runs in `pg_cart_link_open()`, called by `retrieve_order()` (classic pages) and by a cart that comes back (`cart-comes-back.md`), and in `_eo_restore_cart_from_reference_code()` (designer cart and express order widgets), only when the order was not already in the session.

## What else does opening a link reset?
- The billing details on the row (`pg_cart_link_reset_columns()`, written by `pg_cart_link_reset_billing()`): name, company, address, phone, fax, e-mail, verified flag, billing step, opt-in back to 1, referral source, PO number, `custom_field_1` / `custom_field_2`, `tax_exempt` back to 0, and, once the VAT columns exist (`pg_vat_order_ready()`), `vat_id`, `vat_checked_at`, `vat_request_id`. Both entry points call it.
- The custom billing form's answers: `form_data` rows of the order with `ship_to_id = 0` and `order_item_id = 0`, deleted only while the order is incomplete.
- The applied gift cards and store credit (`applied_gift_cards` rows), only while the order is incomplete and only when the opener is not the account the cart already belonged to (`pg_cart_link_take_over()` answers that first). A guest opener never counts as that account, so somebody following their own reminder e-mail signed out types the gift card again, as they type their billing details.
- Kept until #17592: the gift cards, which the opener spent. Kept until PR #16194: the tax-exempt flag, the VAT id and the custom billing answers; `update_order_item_taxes()` priced the opener's cart on the builder's exemption or reverse charge, and the billing page prefilled the builder's VAT id, ticked box and custom answers (a national ID or tax number).

## What does the opening visit write?
- `pg_cart_link_record_visit()` (`includes/fn/cart_link_owner.php`), from both entry points: the order's `ip_address`, its `tracking_code` when the visit has one and the five `utm_*` fields when it carries a source (`pg_cart_link_visit_columns()`), and the visit's `order_id` / `order_retrieved = 1` when it has neither created nor retrieved an order (Visitor report "Order Retrieved").

## What does a link say when it opens no cart?
- `pg_cart_link_note_add()`, on the designed cart and express order pages: the cart was ordered already, or is no longer kept. The classic pages show `retrieve_order()`'s own refusal.

## What stays unchanged?
- The same account, signed in, opening the link on another device: the order is not moved and keeps its gift cards and store credit; the billing details are still cleared.
- `offline_payment_allowed`, which staff set for the order before sending the link, and the recipients' addresses, so the opener need not fill the shipping in.
- A ghosting staff member: the order is not moved, as `initialize_order()` does not rebind it either.
- A builder who completes their own cart after someone else opened the link: the checkout's `initialize_order()` rebinds a session order to the signed-in visitor, so it lands on the builder's account.
- A guest order is bound at a later sign-in by `connect_user_to_order()` as before.

## What was wrong before?
- `retrieve_order()` cleared the billing fields but kept `user_id` / `contact_id`, so the order stayed in the builder's history (#11435); the designer widgets did the same for a guest opener.

Test: `tests/cart_link_owner_test.php`, `tests/cart_link_note_test.php`. Related: commerce/order-reference-code-link.md, commerce/cart-order-creation.md, plans/storefront-api-cart-token.md
