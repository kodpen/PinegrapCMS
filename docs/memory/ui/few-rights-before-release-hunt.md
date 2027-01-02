---
name: few-rights-before-release-hunt
description: Trial before 2026.11.0 as staff with few rights and as a member (2027-01-02, #24407): nine accounts on a sandbox, the forms sent; what was sent, fixed, read clean and not tried
---

## What was the area?
- Each account's everyday work on a sandbox, with forms sent: a right save, an empty required box, a refused value, the same form twice; then the saved row compared with what was typed.
- Nine accounts, one right each: content of one folder, shop, ERP, contacts and campaigns, forms, Workspace, bookings, a member, and an administrator beside them. 1,440 px, light, Turkish.

## What was fixed?
- A price typed after a click takes the place of the box's zero: `ui/money-box-lone-zero-click.md`.
- A booking made by staff with a phone alone needs a number in it: `ui/booking-edit-form-fields.md`.
- The edit button of an embedded form or list is drawn for the people who may edit it: `pg_region_editable()`.

## What was sent and answered right?
- Content: Create Page, inline text on a page, Edit Page (empty and taken names), Duplicate, and in the file manager a new folder, file, document and uploads (a PHP file refused, same names numbered).
- Shop: key code, product group, gift card, shipping method, product.
- ERP: account, quote, invoice, purchase order, waybill, expense.
- Contacts and forms: a contact, a campaign's creation, adding, editing and answering a submitted form.
- Member: profile, password refusals, address, e-mail preferences. Bookings: new bookings.

## What was opened, not sent?
- Shop: orders, add order, add offer, edit product, import. ERP: edit account, openings, stock counts, makes, account prices, edit invoice.
- Workspace: workspace, notes, tasks, calendar, tables, flows, calendar feed, automatic messages.

## What was not tried?
- The assistant with a stand-in model, Page Design Studio as a content editor, deleting a page, editing a picture, mailboxes, a booking's status, cancelling and sending twice.
- Sending or scheduling a campaign, contact import, export and bulk actions, a member's orders, forms, comments, files and a password change that succeeds.
- 390 px, dark, and English.

## What was left, not judged?
- A waybill accepts a driver's ID number of two digits (`add_erp_waybill.php`).
