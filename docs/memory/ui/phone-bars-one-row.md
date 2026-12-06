---
name: phone-bars-one-row
description: Below 768 px a screen's buttons never pile: back arrow on the name line, a one-row head, one tools row that scrolls sideways, the rest behind ⋯; who walks the screens
---

## What is the rule?
- Owner (2026-12-04): "A: Kural böyle, bütün panel" (agent channel poll 32, message 424, asked with a drawing of the Flows editor today and as proposed). Reason: on a phone the buttons came piled, row under row; in the Flows editor 240 px went before the first box, on the Forms list 554 of 740 px before the first record.
- It came up from the owner's screenshot of the Flows editor at 360 px (message 423): "düğmeler yığılı geliyor kullanıcı deneyimi zayıf böyle çok ekran var".
- Below 768 px, on every panel and Workspace screen:
  1. The back arrow sits on the screen's name line and takes no row of its own. The name line stays (`ui/panel-top-bar-phone.md`).
  2. A head (a record's or a document's name) is one row of 48 px: the name, cut when long; the state as a dot; the main button; ⋯.
  3. The screen's tools are one row that never wraps and scrolls sideways when it does not fit.
  4. What is not needed at once goes behind ⋯.
- Nothing changes from 768 px up.

## Which ways were not chosen?
- The rule for the Workspace screens first and the rest of the panel later.
- Only the screens the owner sends, one issue an example, with no walk.

## What does each row hold?
- The head row's dot carries the state's words as tooltip and accessible name; a state that needs an act (a failed save) is still said in words, never by colour alone. It is the phone shape of the document head (`ui/document-head.md`), also on a screen that keeps a head of its own (the Flows editor).
- A screen toolbar (`pg_screen_toolbar()`, `ui/admin-screen-toolbar.md`) is two rows: the primary action, the search field and ⋯ in the first; secondary tools, sort, filters, the date range and the view switch in the tools row. A fact in the grow slot keeps its own line.
- The tools row draws no scrollbar, keeps Tab in the order drawn (no `order`), and a menu opened from it is not clipped by it.
- A row of tabs or of status filters under a bar is one scrolling line too.

## Who finds the screens?
- The architect walks the panel's and the Workspace's screens at 360 px and opens a `bug` issue for each screen or shared part whose buttons pile; the coordinator gives them out as bug issues; the owner reads the summary and the count left (the same answer of poll 32).
- A shared part gets one issue (the screen toolbar, the list's selection bar); a screen with a bar of its own gets its own.
- The walk of 2026-12-04 and its issues: `ui/phone-walk-2026-12-04.md`.

## What must a new screen do?
- A step that draws a screen opens it at 360 px too and counts the rows before the content: the name line, at most one head row, at most one tools row.
- A new bar takes the shared classes; it never wraps its buttons below 768 px.

Related: docs/memory/ui/panel-top-bar-phone.md, docs/memory/ui/admin-screen-toolbar-rules.md, docs/memory/ui/list-screen-phone.md, docs/memory/ui/document-head.md
