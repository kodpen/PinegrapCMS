---
name: bug-hunt-areas-designer-compare-live
description: Bug hunt of Compare with the live page in the visual designer (2026-12-04, #13148): the change reader, the Look tab's rules and the window; five faults fixed, what read clean, what is left
---

## Which area was it?
- "Compare with the live page" (plan `designer-compare-live`, CL1-CL4, UR6, NV4): `assets/js/pg_compare_changes.js`, `pg_compare_look.js`, `style_designer_compare.js`, the panel action `designer/compare_render`. PR #13148.

## What was fixed?
- The editor's own marks `_stylesInit`, `_libraryUnbound` and `_sketch` were listed as "Other changes"; a style edit on an element with an old inline style gave two rows (`designer/designer-compare-reader-skips.md`).
- Imported text kept `&rsquo;` or `&#8211;` raw under "Before" / "Now", and the same words re-encoded counted as changed words.
- Choosing a row drew the list again and dropped a keyboard's focus to the page; it goes back to the same row, or to "What changed · N" on a narrow window.
- The open row (chevron up, `designer/designer-compare-row-focus.md`, `aria-expanded="true"`) did not close when chosen again.
- An element at the picture's top lost its outline's tag above the picture's box; the tag goes inside the outline there.
- Turkish said "Başlık metni değişti · Başlık: Top içinde": the place's Header reads "Üst Bilgi" now.

## What was read and found clean?
- The reader's matching by id, place and doubled id, moves (kept order), subtree counts, row grouping and sort; `liveTree()`, `layout()` for `new` / `same` / narrow, the handle's keys and clamp, `loadSide()`, `withBase()`.
- The window's load sequence (one picture after the other, the 12 s failure and "Try again", answers of a closed window dropped), the modal host over the Publish sheet, Escape, Tab trap, the code tab.
- `compare_render`: access check, size cap, empty answer in view mode.
- On a sandbox at 1440 (dark and light theme of the panel) and 390 px: a published page of 16 sections against a draft with a section added, one removed, two texts and two looks changed; Slider, Side by side, Desktop and Phone, the narrow list and its swap, rows chosen by keyboard.

## What is left?
- A revision whose fetch fails (or a live page with no revision) gives the reader no left tree, so the window says "This page is not on the site yet." instead of a failed picture; not seen on a real site, since a new version seeds its live page's revision.
- The page never on the site (`new`) was not opened on the sandbox; its rule is covered by `designer_compare_look_test.php`.
