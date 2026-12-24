---
name: orders-payment-list-file
description: Import Payments (Orders list): a carrier's or payment service's list of collected money read from a CSV or Excel file: columns, order or tracking number, decimal mark, what is left alone, totals
module: order_payments_file
---

## How is a carrier's list of collected payments recorded from a file?
- Orders list, toolbar: Import Payments (`import_payments.php`, #19811). The file is read, matched to orders and shown; nothing is recorded before Record the Payments. Before, each order of the list was looked up by hand.
- The recording, the till, the date and the fee are the bulk action's own (`orders-bulk-payment-received.md`, `orders-bulk-payment-fee.md`); there is no second one. Its rights too.
- The read table travels packed in the form, so no file with customers' payments stays on the server. At most 2,000 lines and 2 MB; 500 payments a run, the same file again takes the rest.
- The till and fee boxes and their script are shared with the bulk dialog: `pg_order_payments_dialog_body()`, `pg_order_payments_script()`.

## How are the columns found?
- By their headings in the languages of `pg_order_payments_file_names()`, the money collected at the door before a plain "Amount" or "Total"; a title above the headings is stepped over. Which column is which can be changed on the screen.
- No heading known: the column that holds the shop's tracking numbers is found by its cells; the amount column is asked.
- Tracking and order number may both be there: they have to mean one order; one that finds nothing leaves it to the other.

## How is an amount read?
- Under both decimal marks. The file's mark is the one some amount can only be written with (12,50). When none shows it, or two amounts show different ones, a figure such as 1.250 is asked, never guessed, not even from what the order asks for.
- A workbook's number cell has no unclear mark, nor has a currency without decimals.
- More decimals than an amount is kept in (12.345) is "could not be read", not rounded.
- The currency is the column's, the one beside the amount or in the heading's brackets; a sign several countries share ($) fits each of them. None named: the order's.

## Which lines are left alone, with their reason?
- No such order, already paid, cancelled, another currency, an amount that differs, no amount, the order twice in the file (the line that fits is taken), a number the spreadsheet shortened, numbers of two orders.
- So the same file uploaded again records nothing twice: its orders read "already paid".
- Two lines for the parts of one order (two parcels, each with a part of the money) are not added up: both differ and are named.

## Which totals are shown?
- By currency: lines and sum of the file beside count and sum to record. The last line with an amount and no number is the file's written total; a figure that adds up several currencies is no difference.

Tests: `tests/order_payments_file_test.php`.

Related: docs/memory/commerce/orders-bulk-payment-received.md, docs/memory/commerce/orders-bulk-payment-fee.md, docs/memory/commerce/shipping-bulk-import.md
