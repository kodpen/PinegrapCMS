---
name: erp-waybill-missing-addresses-offered
description: Where an order partly noted (some of its addresses have a delivery note, some none) is still offered: the order list of Delivery Notes and the issued invoice; how the 300-row list reads it
---

## When does an order leave "Delivery note for an order" on Delivery Notes?
- When the open notes of every address whose goods can go on a note hold all of them (`erp-waybill-in-parts.md`), or an open note stands for the whole order. A cancelled note brings the order back. Before (#18826) the first note of any address took it off the list.
- An order without goods is not on the list: only donations, or no lines. Before (#19217) it was listed and refused when chosen, and an address that only a donation was bound to kept its order there. `erp_waybill_goods_line_sql()` is `erp_waybill_goods()` said in SQL: a line whose product is gone counts as goods.
- An order without shipping addresses leaves with its one note. One of one address stays while part of its goods is on none ("8 of 10 on a note").
- A partly noted order says in its option how many addresses are left ("Addresses left: 2"); an order without any note has its usual label.

## How is the 300-row list read without a query an order?
- The SQL of `erp_waybill_open_orders()` (`includes/erp/waybill_addresses.php`) only narrows: no open note, or no whole order's note and an address with goods without one, or notes that list fewer units than were ordered. `erp_waybill_addresses()` decides, as on the order's documents card.
- `erp_waybill_addresses_read_many()` reads the partly noted orders together: the same few queries whatever their number. `erp_waybill_addresses_read()` is the same reader for one order.
- An order the reader finds fully noted is replaced from the next rows, so the list stays full and its "Only the newest 300" line stays true.

## What does an issued invoice show for an order of several addresses?
- A "Delivery Note" card (`erp_waybill_addresses_invoice_card()`) with the rows, the "n / m" and the button of the order's documents card's step: each open note with its link and PDF, each missing address, and the button opens New Delivery Note filled for the first missing one. No toolbar button then.
- An order that takes one note, and an invoice without an order, keep the toolbar button: the note's number, or "Issue the Delivery Note". An invoice of nothing but donations has no such button (`erp_waybill_data_from_invoice()` answers `no_goods`).
- A read-only accountant sees the notes and no button; a cancelled order lists only what was written.

Related: docs/memory/erp/erp-waybill-per-address-screens.md, docs/memory/erp/erp-waybill-per-address.md
