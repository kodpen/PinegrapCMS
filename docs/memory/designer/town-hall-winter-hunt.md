---
name: town-hall-winter-hunt
description: Bug hunt of a small town hall's winter on the City Hall template in Spanish and Catalan (2026-12-25, #20476): reports, permits with a fee, dated notices, the year's figures; fixed, clean, left
module: form_payments, form_payment_step
---

## What was walked?
- On a sandbox, the City Hall template installed in Spanish with Catalan added, every text marked: a report of a street light from a phone, the desk's answer, a permit in steps with dates, a plan and a fee, its payment at the desk, notices from one date to another, 400 reports of a year, the report form by keyboard and at 200 percent.
- The permit form and the dated notices were made for the walk: the template has neither.

- The same town hall's ordinary week, its notices and its search were walked before: `platform/town-hall-week-hunt.md`.

## What was fixed? (tests/town_hall_winter_hunt_test.php)
- The Spanish panel wrote and read figures the English way: `core/page-language-figures.md`.
- A form whose rules hide the fee's field, or whose own choice is 0, could not be sent: `designer/custom-form-payment-step.md`.
- A fee paid later sent the sender's e-mails in the site's language, not theirs: `commerce/order-completion-mails-language.md`.
- A paid fee read "Paid" on a page and in a mail of any language: `designer/custom-form-fee-ended.md`.
- A screen reader did not hear the hints under the fields of a form: `designer/custom-form-render.md`.

## What read clean?
- The report form, its account, record page, My Requests and both e-mails in two languages; the status and department set in the panel; the reference code by which the desk finds a report.
- A notice before, between and after its two times, in the list, the archive and the search; a tender past its hour leaves the list and stays in the archive.
- Summary, CSV and Excel of 393 reports of a year; two exports within three seconds are the double click guard.
- The calendar and the desk appointment in Catalan up to the choice of a time.
- Twenty reports of one light within half a minute from one address, without an e-mail address: all stored.

## What was left?
- The answer the desk writes under a request is mailed in the site's language: a submission keeps no language (a column).
- The message after a form is sent takes no `^^reference_code^^`; a sender without an e-mail address gets a number only on a next page with the record.
- A list filter "until is after now" leaves out a notice without an end.
- Not walked: a recurring hall booking, moving a council meeting, a banner on every page, a mayor who only reads, handing over a leaver's work; a fee paid online.

Related: docs/memory/platform/town-hall-week-hunt.md, docs/memory/designer/design-template-cityhall.md, docs/memory/designer/school-trip-form-hunt.md, docs/memory/core/translated-site-visit-hunt.md
