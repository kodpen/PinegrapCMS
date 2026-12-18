---
name: cart-link-order-owner
description: Whose account an order belongs to when a saved-cart link (?r=) is opened by someone else: whoever completes it (pg_cart_link_take_over(), PR #11463, #11435)
module: cart_link_owner
---

## Whose order is a cart opened through its link?
- Whoever completes it. Owner (2026-11-24): a signed-in opener takes it over, a guest opener leaves it with no account; the builder no longer lists it or sees the buyer's billing details. Recorded in decisions part 109.
- `pg_cart_link_take_over()` (`includes/fn/cart_link_owner.php`) writes `orders.user_id` / `contact_id`; `pg_cart_link_owner()` is the pure rule. It runs in `retrieve_order()` (`retrieve_order.php`, cart / quote / express order pages) and in `_eo_restore_cart_from_reference_code()` (designer cart and express order widgets), only when the order was not already in the session.

## What else does opening a link reset?
- The billing details on the row (`pg_cart_link_reset_columns()`, written by `pg_cart_link_reset_billing()`): name, company, address, phone, fax, e-mail, verified flag, billing step, opt-in back to 1, referral source, `tax_exempt` back to 0, and, once the VAT columns exist (`pg_vat_order_ready()`), `vat_id`, `vat_checked_at`, `vat_request_id`. Both entry points call it.
- The custom billing form's answers: `form_data` rows of the order with `ship_to_id = 0` and `order_item_id = 0`, deleted only while the order is incomplete.
- Before PR (#16194) the tax-exempt flag, the VAT id and the custom billing answers stayed: `update_order_item_taxes()` priced the opener's cart on the builder's exemption or reverse charge, and the billing page prefilled the builder's VAT id, ticked box and custom answers (a national ID or tax number).
- Before PR (bug hunt `cart-link-owner`, 2026-12-09) only `retrieve_order()` cleared them: the designer cart and express order widgets prefilled the builder's billing name, address, phone and e-mail for the opener.

## What does the opening visit write?
- `pg_cart_link_record_visit()` (`includes/fn/cart_link_owner.php`), from both entry points: the order's `ip_address`, its `tracking_code` when the visit has one and the five `utm_*` fields when it carries a source (pure `pg_cart_link_visit_columns()`), and the visit's `order_id` / `order_retrieved = 1` when it has neither created nor retrieved an order (Visitor report "Order Retrieved").
- Before (cart recovery e-mails hunt) only `retrieve_order()` wrote them: a cart restored on a designer cart or express order page from the reminder e-mail kept the builder's address and was missing from the report.

## What stays unchanged?
- The same account opening the link on another device: nothing is written.
- A ghosting staff member: the order is not moved, as `initialize_order()` does not rebind it either.
- A builder who completes their own cart after someone else opened the link: the checkout's `initialize_order()` rebinds a session order to the signed-in visitor, so it lands on the builder's account.
- A guest order is bound at a later sign-in by `connect_user_to_order()` as before.

## What was wrong before?
- `retrieve_order()` cleared the billing fields but kept `user_id` / `contact_id`, and `connect_user_to_order()` refuses an order that has an account. The order stayed in the builder's order history, and their View Order showed the opener's billing name, address, phone, e-mail and card type with last digits (#11435). The designer widgets left a guest opener's order on the builder too.

Test: `tests/cart_link_owner_test.php`. Related: commerce/order-reference-code-link.md, commerce/cart-order-creation.md, plans/storefront-api-cart-token.md
