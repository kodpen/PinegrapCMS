---
name: school-term-hunt
description: Bug hunt of one term of a small school (2026-12-23), from the application form to the copied next term: what was fixed between the modules, what read clean, what was left
module: application_programs, page_copy_parts
---

## Which story was walked?
- A term of a language school: the application programme and its form, the reserve list, the fee, the class pages and files, a student who leaves, the end of access, and the copy of it all for the next term.

## What was fixed? (#19084)
- Pages copied together led back to last term's: `designer/copied-pages-links.md`.
- An entry kept the category and the "Not eligible" of the answers first sent after an answer was corrected: `application-entry-paths.md`.
- "Add programme" offered forms in the Recycle Bin, which take no entry. A programme already on one stays on the list.
- Applications tab on a phone: the category switch was wider than the screen and pushed the page sideways; its choices now wrap (`pg-seg-wrap`). The empty tables of Applications and Decisions cut their sentence there; it begins at the edge.

## What was tried on the sandbox?
- Three students with accounts: one saved for later and came back, one changed an answer on their record page. Decisions, the waitlist call by itself, the decision e-mails through a local mail server, the result on the record page.
- Folder, subfolder and design copies of a form with its list, record page, calendar and directory; sign-in with class access running, ended and taken away.

## What read clean?
- The waitlist call takes the best waiting entry of the declined one's category once; the counts on Decisions follow. A mail that did not go keeps waiting.
- A removed reviewer's sent scores stay in the means; "Give out applications" passes their open ones on.
- Class access from a form or a product: extended from the later end, given again to a returning student.
- Refund and cancel of access and membership days, tickets and the calendar's moved or removed dates: read in memory only (`commerce/order-cancel-folder-access.md`, `commerce/event-changed-after-sale-hunt.md`).

## What was left?
- A draft from last term is refused while the programme is "Planned": `core/site-walks-left-untried-hunt.md`.
- A class page set as the start page refuses the student at every sign-in once the access ended: issue #19157.
- The form's page does not say that the programme is closed or not open yet: the applicant reads "Text outside the period" only after sending.
- A record turned back to "Incomplete" stays an entry of the programme.
- A programme cannot be copied: the next term's is typed again, but for the criteria kept as a template.
- Not walked: a company's payment, a transfer in two parts, the certificate, the survey; each has its own hunt.

Tests: `tests/application_programs_test.php`, `tests/page_copy_parts_test.php`.

Related: docs/memory/core/application-review-overview.md, docs/memory/core/application-programs-hunt.md
