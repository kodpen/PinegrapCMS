---
name: organization-phone
description: The organization's phone number (Site Settings, General, Organization): where it is kept, the one function that reads it, when it is a link that dials, which papers, mails and structured data show it
module: organization_address
---

## Where is the organization's phone kept, and what reads it?
- One `config_text` row, `organization_phone`; no column. Its box "Organization Phone" stands after the country on Site Settings › General › Organization.
- `pg_organization_phone()` (`includes/fn/organization_address.php`) is the only reader. Empty is no row, and shows nothing anywhere: no label, no space.
- It is kept as the site types it, at most 100 characters: only blanks around and inside are drawn together. No form is forced and no country is asked.
- The bookings' contact (`commerce/booking-contact.md`) and a branch's phone stay their own and do not fall back to it.

## Who changes it?
- Whoever changes the name and the address: the General save and a Workspace change proposal of kind `setting` (`workspace/workspace-setting-change.md`). The API and MCP write no setting.

## When is it a link?
- `pg_organization_phone_call()` gives `tel:` with the digits and a leading plus, over `pg_phone_call_address()`; `00` before a country code becomes the plus.
- An extension, a second number after a slash, comma or semicolon and a note in brackets are not dialled. No link, the text alone, where the number to dial is not certain: letters in place of digits (1-800-FLOWERS), under three digits, two numbers with nothing but a blank or a dash between, more digits than a number has.
- "0212 555 12 34-35" (two last figures of a row of lines) reads as one number of a few digits more: write the second number after a slash.

## Where is it shown?
- The ERP invoice and the quote (page and PDF), beside the e-mail address, moving to the next line whole (`pg_organization_phone_unbroken()`): `seller.phone` in the invoice template. A template a shop saved itself prints it once `{{seller.phone}}` is put in.
- The order summary sheet a buyer prints (`order_invoice_print.php`), under the address: the number of the order's day.
- The quote's guest page, in the line on how to reach the shop.
- The payment reminder mail to a customer, under the e-mail address.
- `telephone` of the home page's `Organization` (`home-page-website-jsonld.md`); a branch's or an event's own node takes nothing from it.
- ERP Settings and Site Settings › Accounting show it to read, with the way to its box.
- Not on delivery notes, purchase orders, reconciliation letters, packing slips, Print Order, campaign footers or legal texts: only the places above were settled (architect, 2026-12-25). An ERP receipt's paper, once there is one, takes the number from `pg_organization_phone()`, printed with `pg_organization_phone_html()`; the number of the receipt's day is `pg_company_at($time)['phone']`.

## Which number does an invoice print when it is drawn again?
- The one of its day, as the address: the phone is one of `pg_company_seller_fields()`, so a change keeps the old one in `company_history` (`company-of-the-papers-day.md`). Details kept before the phone existed have none, and print none.

Tests: `tests/organization_phone_test.php`.
