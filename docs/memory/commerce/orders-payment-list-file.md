---
name: orders-payment-list-file
description: Import Payments (Orders list): a carrier's or payment service's list of collected money read from a CSV or Excel file: columns, order or tracking number, decimal mark, what is left alone, totals
---

## How is a carrier's list of collected payments recorded from a file?
- Orders list, toolbar: Import Payments (`import_payments.php`, #19402). The file is read, matched to orders and shown; nothing is recorded before the confirm. The recording is the bulk action's own (`commerce/orders-bulk-payment-received.md`).

Related: docs/memory/commerce/orders-bulk-payment-received.md, docs/memory/commerce/orders-bulk-payment-fee.md
