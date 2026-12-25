---
name: firm-that-hires-hunt
description: Bug hunt of a firm that hires (2026-12-24, #20220), from the job page as a collection to the answer; what was fixed, what read clean, what was left
module: booking_manage, custom_form, record_live_time
---

## Which path was walked?
- A firm in the Netherlands (English site, Dutch as second language, euro) on the Recruitment template: jobs as records of a collection with hours, pay as numbers, "Publish on", "Closing date" and a rich text; lists and the job page filtered by "current date"; an application in two steps with a CV, sent at 390 px in English and Dutch; Submitted Forms; the interview through a meeting link, moved by the guest.
- An opening run through an application programme is another walk: `core/job-opening-hunt.md`.

## What was fixed (#20220)?
- A form's notification addresses over 100 characters were cut inside an address, so the third colleague was never told (`custom-form-settings-shortcut.md`).
- After a move the booking page promised an e-mail also where none is made, while the earlier link died (`commerce/booking-manage.md`).
- A record page in a second language was shared with a translated title over an untranslated description, and its JSON-LD was not translated (`platform/structured-data-open-graph.md`).
- `sitemap.xml` named a job for up to an hour after its closing day had ended (`platform/record-live-time.md`).

## What read clean (tried)?
- Before, on and after the closing day, with the site in Amsterdam, Auckland and Los Angeles on a UTC server: list, address filters ("full time" in any case, city, pay as 3.500 or 3,500), feed, job page (404 after), site search and, with the next job run, the sitemap.
- The share card with a picture; the feed's enclosure.
- The form: required fields step by step, a rule that shows a field, reload, a wrong type, a file over 2 MB, a request over the server's limit and Back, a second application in the same session.
- The applicant's copy in the language of the page, the office's in the site's, Reply-To the applicant.
- Submitted Forms filtered by the job's title or code; list and record at 390 px.
- The meeting link, hold, confirm, the .ics in UTC, a move, the zone named with every time.

## What was only read, or not walked?
- Read: the retention rules, contact group rules, signature fields.
- Not walked: the bulk status change, the export, a note, task and talk in the Workspace, a guest who does not come, the mail to all who were refused, an offer to sign and its reminder.

## What does the software not do?
- No structured data type for a job, and no closing of a form at a record's date.
- A number typed as 3.000 on an English page is 3 (`collection-number-as-typed.md`), also when the firm writes it for three thousand.

Tests: `tests/firm_that_hires_test.php`, `tests/record_live_time_test.php`.

Related: docs/memory/designer/listing-until-sold-hunt.md, docs/memory/core/job-opening-hunt.md, docs/memory/designer/kindergarten-enrolment-hunt.md
