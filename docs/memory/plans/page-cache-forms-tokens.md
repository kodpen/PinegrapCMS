---
name: page-cache-forms-tokens
description: Plan page-cache-forms: every place that prints the form token on a public page (get_token_field() and its twins), the script it posts to and the step that marks it, or why it stays out
---

## Which places are marked, and by which step?

| Place (function or file) | Posts to | Step |
|---|---|---|
| Catalog List card button (`widgets_catalog.php`) | `catalog_detail.php` | FC2 |
| Catalog Item View form (`widgets_catalog.php`) | `catalog_detail.php` | FC2 |
| Its back-in-stock form | `stock_notify.php` | FC2 |
| Currency form (`pg_sw_currency_form_html()`) | `update_currency.php` | FC2 |
| Site form (`_render_system_widget_custom_form()`) | `custom_form.php` | FC3, its question FC4 |
| Event's Reserve button (`_render_system_widget_calendar_event_view()`) | `reserve_calendar_event.php` | FC5 |
| Event's kinds of ticket (`event_ticket_form.php`) | `reserve_calendar_event.php` | FC5 |
| Event's waiting list (`pg_stock_notify_event_line()`) | `reserve_calendar_event.php` | FC5 |
| Classic catalog and product page (`get_catalog.php`, `get_catalog_detail.php`) | `catalog_detail.php` | FC8 |
| Classic site form (`get_custom_form_screen_content.php`) | `custom_form.php` | FC8 |
| Classic event page, currency form (`get_update_currency_form()`) | as above | FC8 |
| Comment form (`widgets_comments.php`, `get_page_content.php`) | `add_comment.php` | FC8 |

- On the starter sites: 894 cart forms on 445 pages, 649 site forms on 627, 4 comment forms on 4.

## Which stay out, and why?
- Checkout and cart: `widgets_cart.php` (its currency form aside), `widgets_express_order.php`, `widgets_lists_cart.php`, `widgets_shipping_method.php`, `widgets_order_form.php`, `cart_held.php`, `get_shopping_cart.php`, `get_express_order.php`, `get_order_form.php`, `get_shipping_*.php`, `get_billing_information.php`, `get_order_preview.php`.
- Sign-in, sign-up, passwords and the account: `_pg_member_form_wrap()` and the member widgets in `widgets.php`, `widgets_account.php`, the forms of `auth.php`, `get_login.php`, `get_registration_entrance.php`, `get_membership_entrance.php`, `get_my_account*.php`, `get_update_address_book.php`, `widgets_volunteering.php`.
- `widgets_wishlist.php`: the Favourites page is the visitor's own list.
- A site form's payment (`form_payment_step.php`): an open payment is one visitor's.
- "Stop waiting" (`pg_stock_notify_withdraw_form_once()`): drawn from the session.
- Staff and watchers in `get_page_content.php`: the region editor, open or close comments, the watcher list, "Watch this page".
- `get_email_a_friend_screen_content.php` and the edit form of `get_form_item_view.php`: seldom opened.
- Links with a token (`get_token_query_string_field()`): order history, logout, the mobile switch; none on a page kept today.
- `software_token` in the page's head: the gate empties it already.
- Pages of the software folder (`privacy_request.php`, `track_shipment.php`, `feedback.php`, `queue.php` and the like) never pass the page cache.
