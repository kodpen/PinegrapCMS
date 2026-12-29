---
name: put-back-whole-second-hunt
description: Bug hunt (2026-12-29) of what does not come back whole when it is put back, second half: collection items, content changes, trials, offers, popups, campaigns, stock, users, actions, channels, settings
---

## What was the area?
- What a person takes back with the software's own button and the first half (`put-back-whole-hunt.md`) left: an item's older version, an applied content change, a design trial, and offers, coupons, experiments, popups, adverts, campaigns, products, users, contacts, scheduled actions, channels, projects, boards and settings switched off and on again.

## What did it fix?
- An assistant's page change applied to the saved page and taken back: a title, description or address a person had written since was written over, and the answer was "done". It is refused now, and the button is not offered.
- The same Take back, when the change had kept search engines off the page: the page stayed out of the sitemap for good (`designer/proposal-take-back-details.md`).

## What was read clean?
Read in code; only the two above were tried on a site.
- Pages: a revision, a version and a published set taken back, the Workspace's page Undo, a design import undone, the move to the new Bootstrap and back, a design and its leftovers from the bin.
- Money: a restored order's withdrawals and gift card e-mails; a make undone twice in the ERP; a repeating expense or invoice started again (dates that passed are skipped).
- Mails: SMS campaigns resumed, automatic e-mails that were late, abandoned carts, stock notices, access ending, store credit, an undone send in the mailbox.
- Switched off and on: pop-ups, offers, products, users, webhooks (waiting events go out once), experiments, flows and their versions, scheduled actions.
- Workspace: task, data table, row, canvas, canvas binding, assistant memory record, one run of an assistant, a bulk job, a channel out of the archive. Each compares the record with what the change left, or writes on a condition.
- Files: an earlier version of a picture keeps the present one first. Check-in of an event undone.

## What is meant to be so?
- An import's Undo takes away everything it made for 30 days, changed since or not (`platform/import-decisions.md`).
- An event off the site keeps its reminders (`commerce/event-changed-after-sale-hunt.md`).
- A page back from the bin after its publishing time goes on the site at the next run (`designer/page-revisions-schedule-hunt.md`, left to the owner there).

## What was left?
- A change applied before 2026.11.0 that kept search engines off a page: what the sitemap switch was before is not stored, so Take back leaves it off.
- Not looked at: adverts, coupon codes, the backup of single settings, the customer's rhythm notes.

Test: `tests/designer_ai_details_take_back_test.php`.

Related: docs/memory/core/records-restored-from-bin-hunt.md, docs/memory/ui/older-version-hunt.md
