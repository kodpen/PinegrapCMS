---
name: record-write-hunt
description: Bug hunt of writing a record on its page (Content tab, New post, fields panel, Publish, warnings, the site's link), 2026-12-11: what was fixed, what read clean, what was left
module: record_edit, record_new, record_content
---

## What was looked at?
- On a sandbox with the bookshop template (its blog has a record page) and nine field kinds added to the blog form: the Content tab, "New post", the Preview's side panel, Publish, "Warnings for this post", `?record=`; 1,440 and 390 px; an administrator and a Manager.
- States: a record with every kind, an empty record, a 239-character title, a publish refused for an empty required field, a save with the connection cut, a search with no match, "N more".

## What was fixed?
- A picture kept as an address in `form_data.data` (every template's sample posts, imports) read as no picture: "Choose a picture…" over a shown picture, no "Remove the picture". `pg_rec_edit_stored()` gives that address as the value, the read names it, and `pictureUrl()` draws an address as it is. It is never sent back unchanged, so it never meets the files row check.
- The side panel drew a formatted text's paragraphs in its muted hint grey (`#pg-re-side p`), and the date field's calendar icon dark on dark: `#pg-re-side .pg-re-rt p` keeps the box's colour, the panel has `color-scheme:dark`.
- The first click on the foot bar after typing in a panel field or a frame did nothing: the field's change event and the frame's focus-out, on the click's mousedown, rewrote the bar, and the new button got no click. `foot()` rewrites the bar only when its markup changes.
- An empty address field made the warnings read "Catalog name is empty" for a record whose address the title made: `pg_rec_edit_warn_address()` takes the field only when it holds a value.
- The bar's "Discard" read "Sil" (Delete) in Turkish beside a record: it uses "Discard the changes" ("Değişikliklerden vazgeç"); the shared "Discard" stays "Sil" for the mail draft.

## What read clean?
- New post: refusals (empty title, empty required choice), the address line and "Change" with pretty URLs, the longest title, the window at 390 px.
- The Content tab: groups, "N more", search and "No record matches.", the open row, a Manager's view.
- The foot bar's conflict, refusal and approval paths; Publish refused with "<Label> is required."; `?record=` with its toast.

## What was left?
- A design's own Edit button (`^^__edit_url^^`, placed by every template) always opens the panel screen; the Studio link reaches only the "not live" strip and the chip a design without that button gets (`widgets.php`, `_render_system_widget_form_item_view()`). Whether `__edit_url` should give the Studio link is a behaviour question, put to the architect in PR #15046.
- "Warnings for this post" judges the whole page, so a template's header and footer `#` links count as "links with an empty address" (by design, `record-write-warnings.md`).
- The Content tab's search matches as the database collation does: "ISLAK" does not find "ıslak", as in every panel search.

Related: docs/memory/designer/record-write-fields-panel.md, docs/memory/designer/record-write-warnings.md, docs/memory/designer/record-edit-in-place-server.md
