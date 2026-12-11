---
name: tax-zones-hunt
description: Bug hunt of the tax zone screens, the EU rates, the One-Stop Shop Report, the cart's tax estimate and a product's tax class and rate (2026-12-11): four faults fixed, what read clean
module: tax_oss_report
---

## Which area was hunted?
- All Tax Zones and its quick edit, Create / Edit Tax Zone, the EU rate list and its change notice, the One-Stop Shop Report (`oss_report.php`), the cart's tax estimate, a product's tax class and rate in the checkout's tax pass (`update_order_item_taxes()`).
- Opened on a sandbox at 1,440 and 390 px, light and dark: no zones, overlapping zones (two on one state, two on one whole country), a zone of all 240 countries, a 50-character name, a 0 %, a 7.125 % and a states-only zone, a refused save, Delete with an emptied name box; the report empty, with an unreadable period and with EU lines.

## What did the hunt's PR fix? (#15053)
- Edit Tax Zone's Delete named the zone in the Site Log and the `tax_zone.deleted` webhook with what the name box held: Delete is `formnovalidate`, so an emptied box logged "tax zone () was deleted". It now reads the stored name, as the API's delete does.
- An empty report period was a table row spanning six columns: on a phone it scrolled with the table and "No sales to EU buyers in this period." was cut at the screen's edge. It is now a paragraph in the frame, without the table.
- The report's screen wrote money with `number_format()`'s fixed separators ("1,234.56 USD" on a Turkish panel) and a rate as "5.5%". It writes them through `pg_oss_money_text()` (the panel's separators: "1.234,56 USD") and `pg_oss_rate_label()` (as All Tax Zones: "%5,5"); the euro rate line takes the panel's decimal too. The CSV keeps plain decimals (`pg_oss_amount_text()`).
- The report named a member state with the countries table's stored name, English on a Turkish panel ("Germany"). It names it through `pg_geo_country_label()`, as the pickers do: "Almanya", a name the site edited kept.

## What was read clean?
- The overlap notice against the lookup (`pg_zone_address_zones()`): a state named by two zones and a whole country listed by two warn, the older (lower id) charged, as checkout charges; zones on different levels (named state, whole country) do not warn.
- The No country pill and mark, the blank name redraw on both screens, the rate box (`parse_tax_rate()`, `format_tax_rate()`), the Summary's live rate, the quick edit's checks and write, a 0 % zone still taxing products with their own rate (the stored "0.000" string is truthy in `pg_order_line_tax_rate()`).
- `pg_eu_vat_rate()`, the change notice's title and parse, `pg_tax_class_line_rate()`, `pg_cart_estimate_line_taxes()`, `pg_oss_period()`, `pg_oss_line_rate()`, `pg_oss_report_add()`.

## What was seen and left?
- All Tax Zones at 1,440 px cuts a long Countries cell with an ellipsis, so "+237" of a zone of every country is not seen; the phone layout and the Details panel show it. Shared with All Shipping Zones (`pg_zone_list_place_cell()`).
- Order Report and Visitor Report name country groups in English the same way: issue #15057.
- The report's supply column reads "Servisler" for Services on a Turkish panel, the shared translation key's wording.
- Finland's reduced row stays 10 (its lowest band); books and food are at 13.5 since 2026-01-01, so a reduced-class product there needs its own rate (`product-tax-class.md`).

Related: docs/memory/commerce/tax-oss-report.md, docs/memory/ui/tax-zone-shared-form.md, docs/memory/ui/shipping-zones-add-hunt.md
