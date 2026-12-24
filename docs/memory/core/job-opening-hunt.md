---
name: job-opening-hunt
description: Bug hunt of a job opening from the notice to the hire (2026-12-23): the notice's closing hour, applications with files, review, interviews, the decision e-mails, export and erasure of the applicants
module: application_programs
---

## Which path was walked?
- A company looks for a colleague through its site: the notice with a closing date, the application form with a CV and a photo, the application programme's review by three colleagues, interviews as bookings, the refusals and the acceptance by e-mail, the closing hour in lists, search and the sitemap, and months later one applicant's export and the others' erasure with their files.

## What was fixed (#19081)?
- The retention rule for form submissions left the applicant's entry and the reviewers' notes behind (`application-review-store.md`).
- Erasure and that rule left the staff comments on a submission, their attachments and the bell rows (`data/submitted-form-delete-thread.md`).
- Ticked rows with Accept or Reject on an older Decisions page overwrote a colleague's decision, and "Send the decision e-mails" also sent decisions recorded after its drawer was drawn (`application-review-decisions.md`).
- The correction link kept the replaced CV on the disk, and called itself invalid when the new one was over the server's limit (`application-review-correction-link.md`).
- A Set-up page left open put back an old closing time (`application-review-programme.md`).

## What read clean?
- The submit path's period check at the closing second, a draft finished late, a second decision e-mail for the same entry, the applicant's export (no reviewer, no note).

## What is left?
- A person who applies twice has two entries, decided and mailed apart; the programme's screen marks them (`application-review-repeats.md`).
- Not walked: moving an interview, and the notice in lists, search and the sitemap (a collection record has no end date: `designer/collections-decisions.md`).

Related: docs/memory/core/application-review-overview.md, docs/memory/core/application-programs-hunt.md, docs/memory/core/application-entries-hunt.md, docs/memory/core/personal-data-erasure.md
