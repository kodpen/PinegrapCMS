---
name: panel-ask-drawer
description: Asking an assistant from the panel: the chat module pg_ask_talk.js (window.pgAskTalk, bundle pg_ask.min.js), mount()'s options for the top bar's drawer, and fn/panel_ask.php
module: panel_ask
---

## Where is the chat now?
- Script: `assets/js/pg_ask_talk.js`, its own bundle list `includes/asset_lists/js/pg_ask.txt` (`assets/js/pg_ask.min.js`, then `pg_ask_drawer.js`). It publishes `window.pgAskTalk`: `mount(body, data, hub, opts)` draws the chat box into `body`; `send`, `box`, `messageUrl` are shared with the card's job box; the pure helpers `pack`, `unpack`, `chain`, `ownText` and the numbers `keep`, `lines`, `wait`.
- PHP: `includes/fn/panel_ask.php`, loaded by the card's file `includes/dashboard/v2/cards/ai.php`. It holds `pg_dashboard_v2_ai_channels()`, `_chat_max()`, `_chat_options()`, `_chat()`, `_chat_store()`, `_chat_askable()` and the limit `PG_DASHBOARD_V2_AI_JOB_MAX`. The names kept the card's prefix so no caller or test changed; a rename is not planned.
- Why: PR "The assistant chat as a module of its own" (plan `panel-ask-assistant`, PA1) moved it out of the card so a screen without the dashboard can draw it.

- `mount()`'s `opts` (the drawer's; the card passes none): `id` the ids' prefix (default `pg_dash_ai_chat`, the drawer `pg_ask_chat`: both boxes stand on the dashboard), `head` where "New chat" goes instead of the box's title row, `foot` where the field and its note go, `lines` the kept lines shown (card 5, drawer 20), `look` the look's `pg-input`, `pg-icon-button-fill` and `pg-button-quiet`.
- `mount()` returns `{input, pause, resume}`, or null for no talk: paused, no poll runs and no timer is set; resumed, the lines are cleared and the kept talk is read again (`restore()`).

- The top bar's button, its drawer and the action that fills it: `panel-ask-top-bar.md`.

## Which screens name their record?
- `pg_panel_ask_subject()` before the header (`panel-ask-record.md`): `view_order.php` order, `edit_product.php` product, `edit_product_group.php`, `edit_offer.php`, `view_cart_quotes.php`, `edit_contact.php`, `edit_user.php` user_account,
- Also: `edit_submitted_form.php` form, `edit_calendar_event.php`, `edit_booking.php`, `edit_erp_account.php`, `edit_erp_invoice.php` invoice, `edit_erp_waybill.php` waybill, `erp_receipt.php` receipt, `erp_inbox_document.php` edoc, `edit_erp_quote.php`, `edit_page.php` page.
- The rule of the tag: a line sent while the chip shows is `<assistant tag> <#kind:id> text`, once; the kept talk's `subject` stops it repeating. The card gets no chip.

## Which screens name their list or report?
- `pg_panel_ask_view()` before the header (`panel-ask-view.md`): the orders, products, contacts, forms and ERP lists, the Visitors, Search Console, Order Report and ERP reports. A line then ends with the screen's line in brackets; the kept talk's `view` (a hash) stops it repeating.

## What must the module keep?
- No `pgDash`: it builds its elements with its own `el()`, so it runs on any panel screen (`tests/panel_ask_test.php`).
- The classes and ids the card's styles in `pg_dash.src.css` read: `pg-dash-ai-talk`, `pg-dash-ai-talk-head`, `pg-dash-ai-chat-form`, `pg-dash-ai-status`, `pg-dash-ai-new`, `#pg_dash_ai_chat`, `#pg_dash_ai_chat_title` (the card's default prefix).
- The browser key `pg_dashboard_v2_ai_chat_store()` and the shape `pack()` keeps: a talk begun before an update is still shown after it (`dashboard-v2-ai-chat-keep.md`).

## How is it loaded?
- The dashboard (`includes/dashboard/v2/page.php`) prints `pg_ask.min.js` (`pg_js_bundle_tags_once()`: nothing when the top bar already did) before `pg_dash.min.js`. The card's file sets `pgDash.aiTalk` to the module's helpers only when `window.pgAskTalk` is there: the order and visitor report screens load `pg_dash.min.js` without it and draw no Assistant card.
- The card's Node tests (`tests/dashboard_v2_ai_test.php`) read `pg_ask_talk.js`, then `pg_dash_cards_assistant.js`, in bundle order.
