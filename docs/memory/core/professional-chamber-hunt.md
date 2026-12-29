---
name: professional-chamber-hunt
description: Bug hunt along a professional chamber of 900 members (2026-12-29): the register from Excel, the application, the yearly certificate, dues, credits, the public register, an objection, an erasure
module: contact_import, application_decisions, application_jurors, privacy_workspace_names
---

## What was walked?
- A surveyors' chamber in six districts on a sandbox (Turkish panel, US/Central, PR #23279), at 1440 and 390 px: 904 rows from Excel into Contacts, a Data table with a key column and a form's list; five applications; the course certificate; one invoice for 14 members; credits; a late entry; two erasures looked at, one run.

## What was fixed?
- Import Contacts: two rows of one file with one member ID wrote over each other and the result said nothing; the later row is now named (`contact-import-member-update.md`).
- Decision e-mails: an accepted entry with no register number got a letter with an empty place; the send drawer names it first (`application-review-decisions.md`).
- "Where the name may still stand" was silent about the register row in a Data table, which keeps name, address and phone after an erasure (`erasure-workspace-names.md`).
- The correction link's last hour was printed in the sender's own time zone (`application-review-correction-link.md`).

## What read clean?
- Register: zeros in front of the number, two members of one name or one address, accents, a key column that updates on the second import. 900 records in a form's list: accents found alike, by district, pages.
- Application: papers opened by an outside juror at 390 px, a refusal with its reason, the applicant's page says the result only after the mail. A form opened in time and sent one minute late: refused, nothing saved.
- Certificate: the same code when printed again, a changed surname at once on paper and check; after an erasure or a reset the check says no certificate has this code.
- A record deleted: its page 404, gone from the list and from `sitemap.xml` at once.
- Dues: 13 full and one half amount on one invoice, one transfer brings the balance to nought, half of one line returned leaves the credit; a line of 0.00 is refused with its name, so the retired are left off.
- Credits: "less than 20" and "status is" in the query bar give the same rows as the database, on the screen and in the CSV file; the file goes back in through Import Contacts with a group, for the mailing.

## What is missing, and no fault?
- A decision asks for no number of finished reviews: "two people approve" is the office's own rule. A correction link is offered only for a not eligible entry. The reason of a refusal is in the mail, not on the applicant's page.
- A course certificate has no last day and no word "withdrawn": expired, withdrawn and never issued read alike in the public check. A payment opens a course only through a product's folder access.
- No rollup in a condition or a sort (`workspace/workflow-tables-rollup.md`), so members short of credits are found by a stored number; an empty number is not "less than 20".
- The Data widget has no search box and at most 100 rows: a searchable public register is a form's list. A phone a member hides is left empty there; no switch hides one value of one record.
- An objection has no type of its own: it is a form with an application programme; its closing time is not printed on the form by itself, so the text names the time and the zone.

## What did the second walk find? (2026-12-29, no fault)
- Late fee: the offer was the own reckoning, not made twice.
- Mailing to a group: the opted-out got none; a notice about an account reaches all.
- Public list with the page cache on: fresh at once after an edit and a delete.

## What was left?
- A card paid with a live key. A paid course opening: `commerce/course-seller-hunt.md`. Instalments of one invoice: two invoices do it.

Related: docs/memory/core/alumni-association-hunt.md, docs/memory/commerce/association-dues-hunt.md, docs/memory/erp/allotment-society-hunt.md
