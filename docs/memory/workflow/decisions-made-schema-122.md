---
name: decisions-made-schema-122
description: Decisions made, schema part 122 (2026-12-26, owner): an order line keeps the reason it carries no tax, in order_items.tax_reason, in 2026.11.0
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-121.md`.

## Does an order line keep why it carries no tax? (owner, 2026-12-26, agent channel poll 545, message 8901)
- Asked: "Sipariş satırı neden vergisiz olduğunu saklasın mı? (Hindistan'da belgenin başlığı buna bağlı)". Owner: "Evet, şimdi (2026.11.0)".
- Before: a line kept its rate and its country (`order_items.tax_rate`, `tax_country`), never the reason for a zero. A stored order could not tell exempt goods from an address in no tax zone, so a paper for a seller in India could not choose its title, and the line "No tax: delivered to …" fell silent once a zone changed (`commerce/no-tax-outside-the-tax-area.md`).
- The choices refused: the same column after the release (the orders in between would carry no reason); no column, the reason read from the product on the day the paper is drawn (a paper drawn again could change its title).

## Which column, and who writes it? (architect, 2026-12-26)
- `order_items.tax_reason`: a short code, NOT NULL, empty by default; added with `install_add_column()` in one step of the open version, run twice. Empty means a taxed line or an order from before the column.
- Written where the line's rate and `tax_country` are written (`update_order_item_taxes()` in `includes/fn/ecommerce.php`) and cleared where `open_cart_tax.php` clears them, so it follows a cart to its order. Counter sales, staff orders and renewals go the same writer; a marketplace order stays empty.
- It tells apart at least: goods exempt or at a rate of 0 by the product; a zone of 0 %; an address in no tax zone; an order sold as Tax-Exempt; the reverse charge of a confirmed VAT id. The codes are held in code, no reader compares a literal.
- The line's comparison "the row already holds this tax" (`pg_order_line_tax_held()`, #21140) takes the reason in, with the rule of rate and country: a column the database lacks is no difference, NULL is. A test has a row that differs in the reason alone.
- An order from before the column stays as it is: no backfill, a paper for it keeps the invoice's title.
- First readers: the title of a paper for a seller in India (`plans/named-tax-parts-india.md`); then the line "No tax: delivered to …" for orders that carry the reason.

Related: docs/memory/plans/named-tax-parts-india.md, docs/memory/commerce/no-tax-outside-the-tax-area.md, docs/memory/commerce/buyer-pays-no-tax-hunt.md
