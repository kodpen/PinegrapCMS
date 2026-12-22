---
name: canvas-closed-blocks-census-2
description: Second census (2026-12-21) of system widget parts the canvas draws as one piece: what the Data widget still draws whole and the parts no rule keeps closed, with pieces and size guesses
---

## What was measured, and how?
- Every name in `_sectionLabels` and `_sdSectionOptions()` and the 48 kinds in `SW_TYPES` (`style_designer.src.js`), read in code on 2026-12-21; no sandbox. Parts already open or kept by a rule: [[canvas-closed-blocks-census-2-kept]].
- "One piece" is a section node the canvas fills with one inert sample or a label box (`buildNodeEl()`). "Converter" is "Convert to design elements" on its panel (`_sdSectionOpenRow()`). Sizes are guesses.
- Added since 2026-12-01, by the git history of the section names: `data_view` and `comment_reply_place`. `bookings` is a tree since #10002.

## What is still one piece in the Data widget?
- The table is open: "As designed rows" is a tree of caption, head cells, a row loop, "No rows to show." and "%d more rows" (`pg_data_view_rows_default_tree()`, `widgets_data_view.php`); a new widget starts with it and a stored ready table has "Design the rows" ([[data-view-widget-rows]]).
- A stored ready table, until converted (`pg_data_view_table_html()`, `data_view.php`): `caption`, `thead` cells, `tbody` rows, then one line, empty or count.
- The chart, no converter, to open (one step): `figure.pg-data-view` around one `<svg>` (`pg_data_view_html()`, `pg_data_view_svg()`).
- Heading and legend are texts and marks inside that SVG (`pg_image_draw_data_marks()`, `image_draw_data.php`), as are axis labels and the empty words: as elements they leave the drawing, so its layout changes. The legend is drawn for two or more series, never for a donut.
- Staff line (`pg_data_view_staff_line()`) is a `p` the server adds; "On the site: …" (`pg_data_view_audience_line()`) is canvas only. "Only JSON" draws no layout.

## Which My Account parts have no rule keeping them?
No converter; each is a per-member list, as the opened `order_history` is.
- `tickets` (`pg_event_tickets_account_html()`): a list of links, each with event names, a line of order number, date and count, a state badge. The list `account.tickets` exists. Small.
- `requests` (`pg_support_request_account_html()`): a list of links, each with subject, a line of number and last answer, a state badge. No list source. Small to one step.
- `referral` (`pg_referral_account_html()`): the reward sentence, the link box with Copy, share links, a reason line, two totals, the referral rows (friend, date, amount, badge), "No referrals yet.". No list source. One step.
- `volunteering` (`pg_volunteer_page_html()`), a card a programme: name, state note, My next shifts, Shifts for you, hours, My documents, call settings, pause and leave. `account.volunteering` lists only the next shifts; every button is a form with its token, kept by rule. Several steps.

## Which shop parts have no rule keeping them?
- Catalog Detail, no converter: `product_lines` (a `ul` of name and price) and `keywords` (links), small each; `group_tree`, the catalog's nested tree, whose twin in Catalog is kept as request output: open both or neither.
- `recipient_items` (Shipping Method, label box; `_pg_sm_items_html()`): a list of name, quantity, price, and a restriction line with a Remove link that carries the token. One step.
- `verified_addresses` (Shipping Address, label box; `pg_sa_verified_box_html()`): three labelled selects, a message, the picked address, a button; its script finds them by `data-pg-sa-v`. One step.
- `recurring_schedule` (Order Form row, label box; `_pg_of_schedule_html()`): a fieldset with legend, Frequency, Number of Payments with its hint, Start Date; names carry the product id. One step.

Related: docs/memory/designer/canvas-closed-blocks.md, docs/memory/designer/canvas-closed-blocks-widgets.md, docs/memory/designer/data-view-overview.md
