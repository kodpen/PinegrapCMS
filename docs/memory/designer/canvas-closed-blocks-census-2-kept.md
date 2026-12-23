---
name: canvas-closed-blocks-census-2-kept
description: Second census (2026-12-21), the other half: section parts that already open or keep their children, those a rule keeps in one piece, the HTML values, and the widget kinds with no section
---

## Which section parts are elements today?
- Converter on the panel: `comment_pagination`, `pagination`, `month_grid`; `forgot_password_link`, `register_link`, `login_link`, an empty `password_rules`; Order Preview's `applied_offers`, `applied_gift_cards`, `recurring_payments`, `order_recipients`; My Account's `order_history`, `bookings`, `subscriptions`, `store_credit`, `tickets`, `requests`, `referral` (its link box with Copy stays the section `referral_link`). Custom Form's `form_step` has "Design the step buttons".
- Children kept as designed (`_SD_SECTION_KEEPS_CHILDREN`, `_SD_BOOKING_KEEPS_CHILDREN`): `recipient_picker`, `comment_watchers`, `form_step_nav`, `password_rules`, `guest`, the five `booking_step_*` and `booking_form`.
- A saved page keeps the one piece until converted.

## Which are one piece, kept because the output depends on the request?
All drawn true, no converter.
- Shopping Cart: `applied_offers`, `payment_periods`. The rule holds in words, yet Order Preview opened its own offers and periods through `checkout.*` lists, which name no cart kind (`SW_LIST_SOURCES`): the architect may count them as to open (small each).
- Catalog: `group_tree`, `filters_offcanvas`, legacy `attribute_filters`. Catalog Detail: `payment_methods`.
- `google_signin`, `google_signup`, `captcha`, `comment_captcha`, `comment_rating_input`, `comment_publish`, `calendar_picker`, `card_installments`, `installment_table`.
- Booking, filled by `pg_booking.js`: `booking_staff`, `booking_calendar`, `booking_times`, `booking_summary`, `booking_done`, `booking_status`.

## Which are one piece, kept as markup by rule?
- Action forms with their token: `pending_offers`, `quick_add`, `store_credit_convert`, `reserve_form`.
- A form's own answers, label box: `billing_form`, `custom_billing_form`, `custom_shipping_form`.

## Which are only a place or a leftover?
- `comment_reply_place` marks where the reply box goes; its label box holds no output of its own to open.
- `password_hint`: legacy, the site drops it.
- Express Order's `eo_*` names: old blocks drawn as label boxes; the starter uses `eo_field` controls. What the server prints for each was not checked. The panel still names `eo_payment_methods` as required (`_eoRequiredKeys`).

## What about HTML values, drawn whole too?
Read from the canvas previews (`_SD_HTML_PREVIEW_TOKENS`), not from the PHP that prints them.
- Forms, kept: `__cancel_form`, `__return_form`, `__return_actions_html`, `__subscription_actions_html`, `__currency_selector`, `__special_offer_code_form`, `__quick_add_form`, `__pending_offers`. Option lists: `__return_reason_options_html`, `__field_options_html`, `__schedule_period_options_html`.
- Several pieces and no rule beyond the request: `__item_form_data_html` and `__item_gift_card_html` (legend, label and value pairs), `__item_calendar_event`, `__saved_cart_link`, `__applied_offers`, `__cart_payment_periods_html`, `__item_recurring_schedule_html` (fields). Sizes not guessed.
- The rest were not weighed one by one.

## Which kinds have no section part?
- `_sdSectionOptions()` offers a section only to Booking, Catalog, Catalog Detail, Shopping Cart, Custom Form, Login, Registration, Membership, Search Results, Calendar View, Calendar Event View, My Account, Change Password, Set Password, Order Preview, Billing Information, Order Form, Shipping Method, Shipping Address and Comments. The Data widget's `data_view` comes from its starter, not this list.
- Every other kind in `SW_TYPES` (forms, Order View, Express Order, account pages, menus, ads, folder and photo views, Google reviews and the like) has none; whether each one's tree is fully bound was not checked.

Related: docs/memory/designer/canvas-closed-blocks-census-2.md, docs/memory/designer/canvas-closed-blocks-widgets.md
