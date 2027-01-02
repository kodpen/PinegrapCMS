---
name: layout-type-converter-order-form
description: An order form page's layout file into the Order Form widget's design elements (LE7): what each piece becomes, the map options it brought, the new flags and token, the starting-site texts
module: layout_convert
---

## What does the order form's map do?
- `_pg_lc_order_form_map()` in `includes/fn/layout_convert.php`, read through `pg_layout_piece_map('order form')` ([[layout-type-converter]]). The products loop is the widget's list with the layout's own row (no starter row), so the theme's table and cells stay.
- The layout's `<form>` tags go (`forms: strip`): the widget wraps its tree in its own form to order_form.php and appends the currency form after it ([[checkout-currency-picker]]).

## What does each piece become?
- `$messages`, `$system`, `$attributes`, `$currency_attributes`, `$currency_system`, `$product['edit']`: nothing.
- Row values: `$product['id']` `__id`, `name` `__name`, `short_description` `__short_description`, `image_url` `__image_url` (bound as `src`), `price_info` `__price_formatted`, `full_description` `__description` then `__out_of_stock_message` (the classic page adds the out-of-stock words to the description).
- Row conditions: `selection_type` donation, checkbox, quantity: `order_form_donation`, `_checkbox`, `_quantity`; the donation's "otherwise" (the price) is kept; `$product['available']` is kept (every control under it already sits under a flag that needs it).
- `$product['image_url']` (opens the image's columns in one block, closes them in a later one): the map's `pairs`. The description stands twice in the row: in the columns under `order_form_has_image`, and alone under `order_form_no_image`, full width as the classic page draws it.
- `$product['recurring_schedule']`: the layout's own fields under `has_recurring_schedule`, `$number_of_payments_required` and `$start_date` under `schedule_payments_required` and `schedule_start_shown`, the accepted number `__schedule_payments_help`. `pg_of_schedule_open()` names and fills them ([[order-form-schedule-open]]). A page converted before holds the section `recurring_schedule` and keeps the Bootstrap 5 fields.
- Words with no element of their own (the price heading, a name, a price) get a span with `font:inherit;vertical-align:baseline` (`text_level`, `text_font`): a theme with a weight for every `span` drew them lighter.
- Controls `product_<id>`, `donation_<id>` and the three `recurring_*_<id>` are renamed `product`, `donation` (`controls`): the widget names and fills them per row. Ids keep `^^__id^^`.
- `$product_layout == 'list'` `is_list_layout` (it may cover the list, `flag_list`), its "otherwise" `is_dropdown_layout`; `$recipient` `has_recipient_choice`; `$quantity` `has_quantity`; `$currency` `has_currency_choice`; `$available_products` `has_products`.
- `$skip_button_url`: `has_skip_button`; after "else" (no product can be ordered) `no_products` then `has_skip_button`. A link to `h($skip_button_url)` becomes a submit button named `submit_skip` with the link's classes (`submits`): order_form.php sends the visitor on.
- Column headings: `only_donations` / `not_only_donations`; `selects_by_checkbox_and_quantity`, then after "else" `selects_by_checkbox_only`, `selects_by_quantity_only` (alone, `$checkbox_selections` is dropped). `$currency_code` `has_currency_code`, `h($currency_code)` the token `__currency_code`.

## What did the widget gain?
- `pg_of_flags()`: the five heading flags and `has_currency_code` (its last argument, `VISITOR_CURRENCY_CODE_FOR_OUTPUT`). `pg_of_row_flags()`: `order_form_has_image`, `order_form_no_image`. `pg_of_tokens()`: `__currency_code`. The editor's flag list, token palette and canvas sample (`USD`) carry them ([[order-form-widget]]).
- A donation row's `__price_formatted` is empty, ordered or not, as on the classic page (before, an out-of-stock donation showed its price).

## What did the starting sites give?
- All 20 file pages convert with nothing dropped; how they look: [[legacy-converted-calendar-order-form]].
