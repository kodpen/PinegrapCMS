---
name: campaign-ease-second-round
description: Ease round ES4 of New Campaign and Edit Campaign: groups table stacked on a phone, Tab order of the body kind, the send-time line, Edit's Recipients as a look alert and value rows
---

## What stopped the job?
- Used first on a sandbox (2026-12-12, 1440 and 390 px, light and dark, keyboard), job as above. At 390 px a 90-character group name stood in a 123 px column, 10 lines and 257 px high; Tab from Subject skipped the body kind and Tab from the body kind went back to Subject.

## What changed?
- Groups table (`.pg-campaign-groups`): under 576 px a group is a block, its name the whole width (312 px, 3 lines) and Ignore / Include / Exclude on one line under it, each radio with its column's name (`data-label`) after it. The header stays for screen readers (the radios' `aria-labelledby`).
- Tab order: `pg_campaign_content_script()` leads Subject → the chosen body kind → that kind's first field (Page, HTML or Body) and back with Shift+Tab. The kind radios stay before the grid, as the CSS showing the chosen kind needs.
- New Campaign's send time says "Nothing goes out before Status is set to Ready to Send on the next screen." (`pg_email_campaign_schedule_card()`'s `$waits`); Edit Campaign does not.
- Edit Campaign's Recipients: the three coloured boxes gave way to one look alert (the recipients were picked at create, so a contact added to an included or excluded group since then changes nothing, #18817) and value rows Include, Exclude and the extra address (`pg_email_campaign_value_row()`, Design examples › Value rows). An automatic campaign's "E-Mail Message To" card: To as a value row, BCC a labelled field.
- Posted names of both screens pinned by `tests/campaign_ease_round_test.php`.

## What is left?
- Fixed by PR #15301: Edit Campaign's content card headed a plain-text campaign "Body" twice; the stored kind is now headed "Format" (Create keeps the "Body" choice).
- Not verified (#15216): no screen-reader run; the radios keep their `aria-labelledby` and the hidden header its ids.

Related: docs/memory/ui/campaign-ease-round.md, docs/memory/ui/email-campaign-shared-form.md, docs/memory/ui/campaign-content-step.md, docs/memory/ui/panel-ease-round-rules.md
