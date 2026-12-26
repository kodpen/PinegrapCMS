---
name: widget-families-left
description: The widget families still loaded by functions.php: files, functions, MB each frees, who calls them from outside, the functions to move to the helpers first
---

## Which families are left, and what does each free?
Measured 2026-12-26 at CI's path: the family's lines taken out of `functions.php`, a visitor's page read with `tools/load_peaks.php` (80.46 MB on PHP 7.1, 78.01 on 8.6 with all). "Asked from" counts the files outside the family that call it or name it in a string, the core and other families included.

| Family | `fn/widgets_*` files | Functions | MB 7.1 | MB 8.6 | Asked from |
|---|---|---|---|---|---|
| checkout | express_order, order_preview, order_form, shipping_address, shipping_method, billing_information | 231 | 1.81 | 1.66 | 36 |
| catalog | catalog | 177 | 1.28 | 1.14 | 47 |
| comments | comments, comments_recent | 150 | 1.21 | 1.13 | 15 |
| cart | cart | 82 | 0.85 | 0.74 | 25 |
| account | account | 96 | 0.70 | 0.59 | 55 |
| starters | starters | 66 | 0.30 | 0.29 | 3, and 37 design template files |
| booking | booking | 44 | 0.20 | 0.19 | 15 |
| affiliate | affiliate_sign_up | 23 | 0.08 | 0.07 | 6 |
| wishlist | wishlist | 16 | 0.08 | 0.07 | 8 |
| placement, gallery, row_fit | one each | 7, 6, 4 | 0.09 | 0.07 | 1, 2, 2 |

## Which function makes a family look asked for everywhere?
Files that ask it; moved to the helpers (or the core) first, the rest of the family has few callers.
- checkout: `_eo_apply_visibility_bindings()` 18. catalog: `_pg_inject_messages_node()` 23, `_pg_inject_html_after_messages()` 7, `_pg_find_system_widget_on_page()` 6. cart: `pg_sw_cart_url()` 13. account: `_pg_acct_software_path()` 8, `pg_sw_page_is_visual()` and `pg_sw_page_type_widgets()` 7, `pg_sw_return_to()` 6.
- starters: the templates ask `pg_sw_order_event_lines()` (36 files) and `pg_sw_stock_note()` (33); what they ask about comments is in the core (`widgets_parts.php`).

## Who asks them outside a drawn page?
- comments: `add_comment.php`, `api/resources/form_reply.php`, `fn/comments.php`, `comment_likes.php`, `comment_own.php`, `comment_mail_subject.php`, `mail.php`, `product_questions.php`, `get_page_content.php`.
- cart: `cart_action.php`, `cart_quote.php`, `express_order.php`, `reorder.php`, `submit_order.php`, `get_express_order.php`, `get_order_preview.php`, `panel/commerce.php`, `fn/cart_held.php`, `checkout_next_page.php`, `payment_current.php`, `tax_parts_lines.php`, `event_ticket_form.php`.
- checkout: `cart_action.php`, `shopping_cart.php`, `express_order.php`, `order_form.php`, `order_preview.php`, `shipping_address_and_arrival.php`, `panel/commerce.php`, `designer_screen.php`, `fn/cart_saved.php`, `custom_form_steps.php`, `site_legal.php`, `maintenance_mode.php`.
- booking: `book_with.php`, `booking_manage.php`, `booking_slots.php`, `workspace_meeting_link.php`, `workspace/api_meeting_link.php`, `settings/bookings.save.php`, `fn/booking_*.php`.
- account and catalog: about 30 and 20 files each; the test names them once the family is out.

Related: docs/memory/core/widget-files-load.md, docs/memory/core/functions-manifest-load.md
