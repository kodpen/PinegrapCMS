---
name: tax-row-placed-order
description: "When a placed order's receipt, order page, e-mail, print and the panel's View Order draw the tax row (the order held tax, or the shop charges tax), and why an ERP invoice cannot follow yet (#23234)"
module: widgets, order_view
---

## When does a placed order show a tax row?
- When the order held tax, whatever the Commerce setting Tax says today, or when the shop charges tax (then at 0 too). A shop that charges none, on an order without tax, shows no row, as its cart and checkout. One rule: `pg_order_view_period_tax_shown()`.

## Which views were wrong before #23234?
- The Order View widget's default layout ("Tax (VAT) £0.00"), so the order page of every shipped design template that takes it (36, from `pg_design_template_starter_kinds()`), and the panel's View Order, Payment card.
- Right already, tried with tax on and off: the classic receipt, its HTML and plain text e-mails, the classic account order page, the buyer's Order summary, the staff print, a template's receipt e-mail.

## Which flags does the Order View widget have for it?
- `shows_tax`: the rule above; the default layout's row carries it.
- `has_tax`: the order's own tax is above 0. The templates' e-mail rows use it; its meaning did not change.

## What does a page published before get?
- `pg_ov_stamp_tax_row()` gives its tax row `shows_tax` while drawing; nothing is saved. It takes a line of one label and the tax amount without a condition of its own.
- Left as designed: a table cell, an amount whose label stands beside it and not in one box with it, an amount written into a text. There the owner sets "The shop charges tax, or the order held tax" by hand.

## Why does an ERP invoice still print the VAT column at 0%?
- Nothing stored on it says the shop charges no tax. Tried 2026-12-29: an order placed with Tax off and one of zero-rated goods in a shop with Tax on gave the same rows in `erp_invoices` and `erp_invoice_items` (rate 0, tax 0, no exemption code, no note).
- The order does not tell for sure either: `order_items.tax_rate` is NULL with Tax off, but also on lines older than the column; an empty `tax_reason` says nothing (`order-line-tax-reason.md`). A manual invoice has no order.
- What to do is asked in issue #23224; until it is answered the column stays.

Related: docs/memory/commerce/order-page-stored-figures.md, docs/memory/commerce/order-view-surcharge-row.md
