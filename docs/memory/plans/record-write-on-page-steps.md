---
name: record-write-on-page-steps
description: Steps RW1 to RW6 of plan record-write-on-page: the Content tab, the New post window, fields not on the page, Publish, the record's warnings, the site's link into the designer
---

## Where is the plan?
- `record-write-on-page.md`. Its holder, the architect, marks lines `free`. The drawing: `designer/record-write-on-page-drawing.md`.

## Which steps?
- RW1 (M, `free`) The Pages window's "Content" tab: board W1, lines 1 to 7.
  - One read for the tab (the groups with their counts and first 8 rows), one for "N more" and for a search; rights as the record's own screen, a form the person may not edit is not listed.
  - A row opens the record page in the Preview with the record chosen and the switch "Edit content here" on. The button of line 2 is drawn and opens nothing until RW2.
  - Test: the read's groups, order, rights and search. Screen check: the tab, a search, a phone.

- RW2 (M, `free`) "New post": board W2, lines 1 to 5. After RW1.
  - The window asks the Title and the required fields the record page has no spot for (`PGRecordEditSpots`); the address is the one the item's writer would give.
  - "Create and write" makes the record not live through the item's own writer, as Add Submitted Form does, with the designer named as the source, then opens it as a row of RW1 does.
  - Test: which fields are asked, the refusals, the record made not live.

- RW3 (M, `free`) "Fields not on this page": board W3, lines 1 to 3 and 6. After RW1.
  - The panel lists every field without a spot on the page, each with its control; `pg_rec_edit_control()` gains the kinds still missing (choice, check box, reference, address).
  - A change there counts in the foot bar and is saved by `record_edit_save` with the rest; the changed-meanwhile check covers it.
  - An empty printed field shows its placeholder frame (line 2).

- RW4 (S, `free`) "Publish" in the foot bar: board W3, line 5. After RW2.
  - Shown for a record that is not live, to who may publish it on its own screen; saves the waiting changes first, then publishes by the record's own rule. The row's and the bar's "Draft" pill go.

- RW5 (M, `free`) "Warnings for this post": board W3, line 4. After RW3 and after RP5 of `record-pages-measured` has landed.
  - The record's SEO issues, checked on the record as it stands with its unsaved values, in the words the page's check uses; rechecked after a save.

- RW6 (S, `free`) The site's link: the "not live" strip's and the edit chip's "Edit record" open the designer on the record with the switch on; "Open the record" (its own screen) stays as the second link. After RW3.

Related: docs/memory/plans/record-write-on-page.md, docs/memory/designer/record-write-on-page-drawing.md
