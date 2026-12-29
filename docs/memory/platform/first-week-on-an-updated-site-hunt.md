---
name: first-week-on-an-updated-site-hunt
description: Bug hunt (2026-12): a shop filled on 2026.4.10, updated to 2026.11.0 and used for a week: half-done orders, old records on new screens, rights, own layouts, personal data, backup and restore
module: returns
---

## How was it walked?
- 2026.4.10 with the ERP, about 250 orders of a year, among them ones with gift cards, yearly plans, tickets, returns and part payments, nine users of several roles, own page layouts and an own receipt e-mail; updated through the update screen. The old version stayed beside it on a dump, so both answered the same address. Chromium at 1440 and 390 px, in a network of its own.
- Not walked again: what [[mysql-updated-site-trial]], [[shop-opened-on-old-site-hunt]], [[signed-update-hunt]] and [[updated-shop-old-data-hunt]] name.

## What was wrong?
- An old parcel's ship day was a day early when the site's zone lies west of the server's: its own PR notes it beside the memory of shipments.
- A return closed with 0.00 on an order paid in part said that the payment "had not arrived": it now says "had not arrived in full" ([[order-return-on-account]]).

## Which half-done things were finished without a fault?
- An order being picked (packed on `pack.php` at 390 px, shipped), a return on its way (received, refund 0.00, return invoice), the cart left open in a browser, a guest's ticket order, the signed-in customer's My Account, the scheduled campaign (24 mails to the right people), a delivery note for an invoice a year old.
- A weekly Workspace task keeps its rule and its next day; dated tasks keep their lateness.
- The first run of every cron job sent and booked nothing for the past.

## Do the money figures say the same?
- Yes: orders, order report, ERP aging, VAT report and profit and loss of a month and of the year before, on both versions side by side.
- Meant differences: an order with a refund on the order screen counts net of it in "not invoiced yet"; an order marked "Invoiced outside Pinegrap" has a line of its own.
- An amount shown in a second currency is right on My Account, an old order's page and the old receipt layout.

## What do low-right users see after the update?
- The menu of nine users is the one they had. Start page at 390 px: only their own cards.
- The panel search finds none of the ERP screens for an accountant: #23327, another PR's.

## What about tickets sold before the update?
- The check-in page says how many places were reserved without a ticket and where their orders are; such an order offers "Move to another date".

## Personal data, backup and restore?
- The copy of one of three contacts who share an e-mail address holds that person's records alone; erasing them left the other two's orders untouched. An order erased this way still opens and gets a delivery note, for "Deleted customer".
- A backup taken after the update restored through the installer: 504 tables, 861 files, the same rows but for what a backup leaves out (settings' own keys, logs, hourly visitor counts).

## What was looked at and left?
- A make says its goods "left the stock" also for products whose stock is not tracked: only the wording, on a new site too.
- Two steps of the update fill `order_items.access_from` with the order's day in the server's zone. They touch pre-ordered lines alone, which 2026.4.10 cannot have.
- `flexslider is not a function` on the starter's pages stands on the old version too.

## What could not be tried?
- A real mail server, payment service, carrier or e-document service; two time zones other than one site west of its server.
