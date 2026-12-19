---
name: xero-tax-rates
description: Tax rates matched on Xero's Connections page after Ledger accounts: the site rates listed, the Xero rates offered, the match kept as an accounting_sync tax pairing
module: xero, xero_page, accounting_sync
---

## Where are the tax rates matched?
- `connections.php?service=xero`, Connection details, "Tax rates", after Ledger accounts; same gate as the other forms there (Site Settings › Accounting, `connections_accounting_may_manage()`). Action `xero_tax_rates`, saved by `pg_xero_page_save_tax_rates()`.
- Shown once an organisation is chosen and the 11.0.284 step has run (`pg_accounting_sync_target()` not null); otherwise a line says why.

## Which site rates are listed?
- `pg_accounting_sync_site_tax_rates()`: every `tax_zones.tax_rate`, every non-NULL `products.tax_rate`, 0% always (an untaxed or exempt line still carries a rate), and with "Rates by the buyer's country" on each EU state's standard and reduced rate today (`pg_accounting_sync_eu_tax_rates()`; the Zero class's 0% is the always-listed 0).
- Before #12363 the reduced rate was missing, so a Reduced-class line (DE 7%) was held "Not matched to a Xero tax rate" with no way to pair it. Ids from `pg_accounting_sync_tax_local_ids()` (thousandths, unique, smallest first); label `pg_accounting_sync_tax_label()` ("8.875%").
- Also listed (#16199): the rates of the lines the company's `waiting` sale and refund rows carry (`pg_accounting_sync_waiting_tax_rates()`, newest 500 rows): `erp_invoice_items.tax_rate`, and an order's or `order_refunds` row's order lines at the stored `order_items.tax_rate`, else worked back from the amounts as the invoice line is (`pg_accounting_sync_order_line_rates()`).
- Merged once per rate (`pg_accounting_sync_tax_rates_merge()`; 10, 10.00 and 10.000 are one). Same list on QuickBooks' page and on both saves.
- Before #16199 an ERP invoice typed at a rate no zone or product has (10%, 1%), or an old order line, stayed "Waiting to be sent" for good with "Not matched to a Xero tax rate", with no row to match it on. A rate whose sales were all sent drops off the list again; its pairing stays.

## Which Xero rates are offered?
- `GET /api.xro/2.0/TaxRates` (`xero_tax_rates_read()`), read when the page is drawn and again on save. Offered: Status ACTIVE and CanApplyToRevenue (`xero_tax_rates_for_sales()`), label "Name — rate%". Save refuses a TaxType not offered. A kept TaxType no longer offered shows a note under its field.
- No automatic match by rate: the owner of the books picks, as two Xero rates may share a percentage (UK 20% VAT on Income vs. reverse charge).

## How is a match kept?
- One `accounting_sync` row: kind `tax`, local_table `tax_rate`, local_id the rate id, remote_id the Xero TaxType, status sent, through `pg_accounting_sync_pair_save()`. Keyed by organisation, so another organisation starts unmatched.
- A rate whose field was not posted keeps its match, on both saves (`pg_accounting_sync_posted_choice()`; Xero through `pg_xero_page_tax_rate_choices()`): the list is read again on save, and a rate whose sale began waiting after the page was drawn lost its match (QuickBooks fixed in #16694, Xero after it).
- "Not matched" deletes the row (`pg_accounting_sync_pair_drop()`, which drops only pairing kinds customer, item, tax). So a tax row present always has a TaxType; the driver reads it with `pg_accounting_sync_pair()` and answers `wait` when it is missing.

## What was not tried live?
- No real Xero organisation was read; the answer's shape is Xero's OpenAPI (`xero-service-facts.md`). Tests: `tests/xero_test.php` (parse, offered, label), `tests/xero_page_test.php` (posted choices), `tests/accounting_sync_test.php` (ids, label, merge, order line rates).
