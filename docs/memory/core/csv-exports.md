---
name: csv-exports
description: Panel CSV exports start with pg_csv_download_start() (UTF-8 charset and byte order mark) and stamp times with pg_csv_export_time() (site clock); pg_csv_open() steps over the mark on import
---

## How does a panel CSV export start?
- `pg_csv_download_start($filename)` (`includes/fn/core.php`) sends `Content-Type: text/csv; charset=utf-8` and the attachment header (`pg_csv_download_headers()`), then writes the UTF-8 byte order mark `EF BB BF`.
- Without the mark Excel on Windows opens the file in the ANSI code page: Turkish letters in names, addresses, notes and answers showed as `Ã¼` / `ÅŸ`. Used by the contacts, gift card, key code and campaign profile exports; submitted forms and orders (single file) echo the mark and send the same headers once the file is whole (`platform/export-file-whole.md`); the visitor report, short link and ERP exports already wrote the mark themselves.
- Orders "Multiple files" zip (`view_orders.php`): each entry (`orders.csv`, `ship_tos.csv`, `order_items.csv`, `shipping_tracking_numbers.csv`) starts with the mark. One file per kind of record, not per order.
- Products CSV (`pg_products_export_csv()` in `export_products_f.php`, behind Products > Export and the File/Catalog Manager): writes the mark itself after its own headers, because `pg_products_export_disposition()` carries the `filename*` UTF-8 file name that `pg_csv_download_start()` would lose. `import_products.php` reads through `pg_csv_open()`; the Workspace table reader strips the mark too.

- Each list's CSV export has an Export to Excel beside it, built from the same CSV: `platform/list-excel-export.md`.

## How is a time written in an export?
- `pg_csv_export_time($timestamp)`: the site's day/month order, the site clock with seconds and the zone (`4/3/2026 17:05:09 +03` on a 24-hour site, `4/3/2026 5:05:09 PM +03` otherwise).

## Which words are translated?
- Words the export writes in place of data follow the panel language like the list screen: the gift card `Anonymous` sender and `Immediate` delivery, the submitted form `Complete` / `Incomplete` status. No importer reads those columns.
- Column headings stay English: the importers read them.

## What does the import side do with the mark?
- `pg_csv_open()` steps over a leading `EF BB BF` in its direct and lone-CR copy paths, so every importer reads the first heading without it. Before, the contacts, campaign profile and submitted form importers misread the first heading of an Excel "CSV UTF-8" file.
- `import_key_codes.php` reads its header line for the separator and seeks back to where that line started (`ftell()`), not to 0, which would land on the mark again.

## What was left as it is?
- The comma separator and money decimals. Which exports guard text cells against formulas (orders included) and the import side: `csv-formula-guard.md`. Orders keep their snake_case headings and point-decimal money; products keep the headings `import_products.php` reads.

## Which separator does the ERP audit trail CSV use?
- `erp_audit_csv()` (`includes/erp/audit.php`) uses `erp_csv_delimiter()` like the other ERP CSVs: `;` where the store uses a decimal comma, `,` elsewhere. It used a fixed `;`, so on a point-decimal store Excel put each line in column A. Dates stay `Y-m-d H:i:s`, amounts point-decimal (as in the ERP export profiles).

## Do the orders CSV figures add up to the order?
- Item `tax` = `pg_order_export_line_taxes()` (`order_export.php`, a portion of orders at a time): the line's own tax (`pg_order_item_line_tax()`: `tax_total`, else unit `tax` x quantity) less its share of the order discount (`pg_order_line_charged_taxes()`, the `pg_order_charged_tax()` rule per line), so lines add up to `orders.tax`; read from all the order's lines (#4171, PR #4221).
- Both orders files have `installment_charges` after `ip_address`, then the custom billing columns, then `payment_provider` and `order_note` (then at times `prices_include_tax`): `orders.total` includes the first. Tests: `tests/order_export_test.php`.
