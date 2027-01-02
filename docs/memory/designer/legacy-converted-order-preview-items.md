---
name: legacy-converted-order-preview-items
description: The converted order preview page keeps classic's tables (today's and recurring items, recipients, gift cards, answers, totals) around the widget's lists; its flags, sections, measured differences
module: widgets_order_preview, widgets_lists_checkout, layout_convert
---

# The tables of a converted order preview page

## Which lists stand in the layout's own tables?

- `checkout.ship_tos` and `checkout.lines`, read in both tables: a row's flags
  say where it stands (`__ship_to_today`, `__ship_to_recurring_only`,
  `__line_today`, `__line_in_recurring`, `__line_recurring_only`), from
  `pg_op_table_recipient()` and `pg_op_table_line()`.
- Three lists only classic's table uses (`pg_op_table_line_lists()`):
  `checkout.line_cards` (every gift card of an item, one without a recipient
  too; `checkout.line_gift_cards` leaves that one out), `checkout.line_forms`
  (its product forms) and `checkout.answers` (the fields of a product form or
  of a recipient's shipping form, by `__answers_key`: a recipient's id ends in
  1, a form's in 2, so the two never meet).
- `checkout.periods` for the recurring totals. The section `order_recipients`
  stays for pages built in the designer.

## What does "split" do in the map?

- Classic says "Applied Gift Card" and prints no list for one card, "Applied
  Gift Cards" and a `<ul>` for more. `_pg_lc_split()` reads the block twice,
  once for each answer to the count, under `has_many_gift_cards` /
  `has_one_gift_card` and `has_many_offers` / `has_one_offer`.
- One card stands in a `<p>` of plain text: a list marker in a line of text
  becomes a list there (`_pg_lc_text_parts()`).

## Which words does the page itself say?

- `__surcharge_message`, `__terms_sentence_html` (the link in the sentence),
  `__gift_card_label` and `__applied_gift_cards_label` (store credit has words
  of its own). On a converted page (`classic_page`) the store credit keeps the
  layout's one line.
- The section `store_credit_box` is classic's "use my store credit" form
  (`pg_op_store_credit_html()`); empty when the member has no credit.

## How was it measured?

- Both starting sites, own layout file and stock layout, 1,440 and 390 wide,
  signed out and in; two recipients, a product form, gift cards, a donation,
  recurring items, an offer, a gift card; then recurring items alone, two
  cards, one offer. Same text, pictures and page height everywhere; 114 to
  2,361 pixels differ, and 3,238 and 4,018 in two shots (Turkish stock layout
  on a phone, two gift cards: their lines stand one pixel higher).
- Sent empty and with the offline payment: the same fields posted, the same
  order stored (`orders`, `order_items`, `ship_tos`, gift cards, answers).

## What still differs?

- A step refused for two reasons or more: classic shows "An error occurred:"
  with an icon over tight lines. The Messages element gives that heading the
  class `description` always (`pg_messages_alert_html()`), which the starting
  sites' theme hides; `output_errors()` gives it only to a single message. The
  box is 48 pixels shorter; every converted page has this.
- A page with the stock layout is converted from it
  (`pg_layout_type_stock_code()`), not from the widget's starter.

Related: docs/memory/designer/layout-type-converter-order-preview.md, docs/memory/designer/legacy-converted-shipping-method-items.md
