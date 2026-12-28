---
name: choir-orchestra-hunt
description: Bug hunt of a choir and orchestra's season (2026-12-25, #20571): scores by voice, a concert moved after the sale, passport data deleted; one fault fixed, what read clean, what was left
module: stock_web
---

## Do an amateur choir and orchestra's members, committee and listeners each see the right thing through a season?
- Walked on a sandbox (Charity template, English, United Kingdom): 104 members in four voices and an orchestra, one who sings and plays, a couple with one e-mail address, members whose access or membership had ended, three forms, four calendars, a concert with 200 places.

## What was fixed?
- A signed-in person refused a file of a private folder got an empty page with status 500 on a site with the shop on. The refusal looks for a product that opens the folder (`pg_order_access_sales()`), and that began to ask the stock a web order can take (`pg_stock_web_sql()`), which a file request had not loaded. It is the "You need access to open this file" or "Your access … ended" sentence with 403 again.
- `includes/file_access_ended.php` loads `stock_locations.php` and `stock_web.php` itself; `pg_stock_web_asked()` answers as for a signed-out visitor where the shop's shipping filter is not loaded.
- `tests/file_access_ended_test.php` had a stub of the missing function, which hid the fault. It now runs the real one, with stock at one and at two locations.

## What is the rule behind it?
- `get_file.php` never loads `functions.php`. A function called from `file_access_ended.php`, `file_open.php` or `order_access_sale.php` must be loaded by the file that calls it, and the test must run the real one, never a stub.

## What read clean?
- Folders by voice: each voice, the player, a signed-out visitor, a member whose access ended; a score and a whole voice folder in the Recycle Bin and restored. Rights go down to subfolders, so voice folders stand beside the members' folder, not in it.
- The concert: tickets sold to members and a guest, paid by Offline Payment, moved to another church three times with "Notify the people who reserved" on. Every buyer is told the old and the new place; the tickets page and its calendar file show the new one.
- The tour form: a passport number corrected and a scan attached in the panel, the answer deleted. Neither the number nor the file is left in the database or on the disk; the Site Log keeps the form's name, the reference code and the file's name.
- A campaign's recipients: the couple once, an excluded group left out, a contact who did not agree left out of a commercial one only.
- Attendance by voice in the form's Summary; the closed contact groups are not shown to members; 66 site pages, about 450 panel addresses and the 27 scheduled jobs gave no error.

## What was left?
- Not in the product: numbered seats, a block of tickets a member sells on trust, one address for a whole calendar, an invoice run for a group, one answer a member on a form, a report for a funder.
- A guest's receipt and order page name the concert's day, not its place; the tickets page names it.
- Not walked: auditions as bookings, the four payments of the tour, the dues, the Workspace's tasks and polls, the meeting's papers, a change of conductor.
- Walked since: Campaigns sent into a mail sink: `core/site-walks-left-untried-hunt.md`.

Related: docs/memory/designer/sports-club-season-hunt.md, docs/memory/commerce/association-dues-hunt.md, docs/memory/commerce/order-access-sale.md, docs/memory/commerce/stock-web-order-figure.md
