---
name: visa-consultancy-hunt
description: Bug hunt of a visa consultancy (2027-01-01, #24140): one account that applies for six people, files and dates from abroad, a list of workers, the erasure; fixed, read clean, left
module: privacy_own_forms, form_upload_empty
---

## Which story was walked?
- On a sandbox (Europe/Istanbul, day first): a parent registers and sends the form for five people of the family under one address, saves a sixth one half done and finishes it in another session; staff send it back twice; a firm's list of six workers is imported; one person asks for their data and is erased.

## How is such a firm set up?
- A form for signed-in visitors with "Save for Later", a list page with the viewer filter and a record page its sender may edit. The record page's edit form asks only the questions its layout names: name them all, or a required one cannot be answered there.
- The list page's line names the person (`^^first_name^^ ^^last_name^^`): by the subject alone five applications read the same.
- Site Settings › Accounts and sign-in › Forms and spam: more than 3 submissions an address a day and 10 a visitor address an hour (#24143).
- An end date months away: a Data table row and a daily flow, as in `workspace/insurance-broker-hunt.md`. A flow's wait box waits at most 90 days.

## What was fixed (#24140)?
- A form sent or saved for a relative that has no contact (saved for later, or over the day's limit of its address) counted as the parent's own: erasing the parent deleted the relative's application with its passport scan, and the export gave it out, unsaid. The first name answered decides now (`submission-sent-over-ipv6.md`).
- A file of no bytes answered a required file box, and on the record page it took the place of the good scan, which was deleted (`platform/custom-form-upload-placement.md`).

## What read clean, tried?
- Names with ë, ’ and a hyphen, each person a contact of their own; 29 February 1964, 1968 and 2016, 1905, 1950; a date in Arabic digits on the form; passport numbers with letters, a space or leading zeros, in the record, the CSV and the workbook (as text); foreign phone numbers, searched with and without the country code.
- File names in Arabic (`file.pdf`), Cyrillic (written in Latin letters, 140 letters cut), Japanese, with quotes and `#`; a file over the limit leaves the earlier one; a refused kind is named, the answers stay typed.
- Sent back and finished again twice: one contact, the same reference code, the first finish's date; the e-mails go at each finish. A question added later stands empty on earlier records.
- Import: a date it cannot read (two-digit year, Arabic digits, 30 February) is left empty and named by its line.
- Export and erasure, one person at a time of six: only their own record, files and mails; the others' records keep their answers.

## What was left?
- #24143 (needs a decision): a signed-in person's fourth submission of a day gets no contact and no e-mail.
- Not in the product: "Convert Incomplete" tells the sender nothing, staff write a reply; the reply's subject names the form, not the person, the reference code stands under the text; a form's fee in two parts (an ERP invoice takes part payments).
- The search box of Submitted Forms finds a birth date as 1964-02-29 only.

## What was not tried?
- Appointments moved and seen from another zone, a fee given back in part, one invoice for twelve people, a guest's channel, a colleague on leave, flows and campaigns run over time: read in memory alone (`commerce/airport-transfer-hunt.md`, `commerce/booking-move-hunt.md`, `erp/one-invoice-several-orders-hunt.md`, `workspace/customer-guest-project-hunt.md`, `workspace/employee-leaves-hunt.md`). A sent e-mail, a card payment, SMS.

Tests: `tests/privacy_own_forms_test.php`, `tests/privacy_address_forms_test.php`, `tests/form_upload_empty_test.php`.

Related: docs/memory/core/family-shares-address-hunt.md, docs/memory/waf/form-limit-mail-held.md, docs/memory/core/personal-data-request-one-person.md
