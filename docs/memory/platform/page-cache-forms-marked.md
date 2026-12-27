---
name: page-cache-forms-marked
description: Page cache: every place that marks its form so the page can be kept, with its step, and the forms that stay unmarked (checkout, sign-in, account, a fee, staff) with the reason
---

## Which places mark their form?
- FC2: the Catalog List card button and the Catalog Item View form (`widgets_catalog.php`, to `catalog_detail.php`), its back-in-stock form (`stock_notify.php`), the currency form (`pg_sw_currency_form_html()`).
- FC3: the site form (`_render_system_widget_custom_form()`, to `custom_form.php`); its question FC4.
- FC5: the event's Reserve button (`_render_system_widget_calendar_event_view()`), its kinds of ticket (`event_ticket_form.php`) and its waiting list (`pg_stock_notify_event_line()`), all to `reserve_calendar_event.php`.
- FC8: the classic catalog and product page (`get_catalog.php`, `get_catalog_detail.php`), the classic site form (`get_custom_form_screen_content.php`), the classic event page and currency form, the comment form (`widgets_comments.php`, `get_page_content.php`, to `add_comment.php`).
- On the starter sites: 894 cart forms on 445 pages, 649 site forms on 627, 4 comment forms on 4.

## Which stay out, and why?
- Checkout and cart: the cart, express order, order form, shipping, billing and order preview widgets and screens (the cart's currency form aside), `cart_held.php`.
- Sign-in, sign-up, passwords and the account: the member widgets, `widgets_account.php`, the forms of `auth.php`, My Account and the address book, `widgets_volunteering.php`.
- `widgets_wishlist.php`: the Favourites page is the visitor's own list.
- A site form's payment (`form_payment_step.php`): an open payment is one visitor's.
- "Stop waiting" (`pg_stock_notify_withdraw_form_once()`): drawn from the session.
- Staff and watchers in `get_page_content.php`: the region editor, open or close comments, the watcher list, "Watch this page".
- `get_email_a_friend_screen_content.php` and the edit form of `get_form_item_view.php`: seldom opened.
- Links with a token (order history, logout, the mobile switch): none on a kept page.
- Pages of the software folder (`privacy_request.php`, `track_shipment.php`, `feedback.php`, `queue.php` and the like) never pass the page cache.

## How does the gate know a personal page?
- It does not have to: nothing is marked but the forms above. Sign-in, sign-up, My Account, cart and checkout print their token unmarked, so the gate's `token` rule keeps them out, beside `personal_checkout`, the folder's access and the session rule.
- A new form is out until its renderer is marked. A test lists the renderers that may mark a form and fails on another one.

Related: docs/memory/platform/page-cache-forms.md, docs/memory/platform/page-cache-gate.md
