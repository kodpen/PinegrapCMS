---
name: town-job-board-hunt
description: Bug hunt (2026-12-28, #22879) of a town's job board: adverts, approval, end, renewal, applications with a CV, erasure; no fault found, what was tried and left
---

## What was walked?
- The Recruitment template on a Turkish site (US/Central time, English as second language), changed into a board: firms sign up and send adverts through the job form, with office-only `state` ("Yayında" is live) and `reason`, a start day and an end day.
- List and item page both filter by `state`, `start_day` and `end_day` ("current date"); the application form's job field is a reference to the job form. 50 adverts, two firms, an applicant, a role-3 approver.

## What was fixed?
- Nothing: no fault was found, and no product code changed.

## What read clean (tried on a sandbox)?
- Waiting, approved, sent back with a reason, corrected, filled, ended early, renewed after its end: list, search, item page (404 and noindex), feed and `sitemap.xml` agreed at the next request each time.
- An advert that ended while the application form was open is refused; an ended one is no longer a choice.
- Applications: sender and staff open their own, others get a sign-in or 404; a CV name with accents is kept; the same advert twice is stored twice.
- A list of four pages: filters keep the address and canonical, a page past the end is 404 with links back, "nothing found" shows the configured text; "İZMİR" and "izmir" find the same.
- A salary "42.000–48.000" is kept as text; the list's search finds it only when salary is one of its search fields.
- Second language: list, filters, item page, 404 text and the application form with the job preselected; option values stay the stored ones.
- Submitted Forms as the approver: several spam adverts selected, the delete question names the contact that stays (not confirmed).
- Erasure of a firm with 42 adverts: adverts, revisions, contact and account go, every public place follows; an applicant's record stays and shows the dead code (`collection-dead-reference.md`).
- A list ordered by Number of Views; a bare script's request is not counted, a browser's is.
- List, item page and both forms at 390 px: nothing scrolls sideways.

## What looks like a fault and is none?
- An advert approved days after it was sent does not count as new from its approval: a list by sending date keeps its place, and the feed dates it by the later of its sending and its start day (`form-feed-item-dates.md`). The approver moves the start day to make it new.
- A firm's edit of a live advert is public at once: the page's own setting; there is no second approval.
- `^^job^^` prints the reference's code; a `job__title` binding prints the advert's title.
- An end day before the start day is saved; the advert is then shown nowhere.
- A date typed 27.12.2026 is refused while the site's date format is month first (Site Settings).

## What was only read?
- Paid adverts: an unpaid record is saved with a badge, payment gives, a refund takes nothing away by itself (`form-payments-hunt.md`, `custom-form-fee-ended.md`); mails and their Reply-To (`firm-that-hires-hunt.md`).

## What was left?
- Not walked: prepaid adverts through a product, a real payment and refund, the flow that mails new adverts, two alerts on one address and leaving one (`core/newsletter-hunt.md` read the preferences page), the applicant's erasure applied (dry run only), the Summary tab's counts (`ui/form-summary-hunt.md`).
- Known: one invoice for a month's orders is #20545.
- Missing features, not faults: a bulk change of a form's own field, a JobPosting type in the structured data, an application form that closes at a record's date.

Related: docs/memory/designer/firm-that-hires-hunt.md, docs/memory/designer/listing-until-sold-hunt.md, docs/memory/commerce/second-hand-shop-hunt.md
