---
name: designer-leave-question
description: When Page Design Studio asks about unsaved changes on leaving: _pgLeaveAsks() and its start baseline, why isDirty() is not asked, what an untouched new design, template or link start counts as
---

## When does the editor ask before it is left?
- When `_pgLeaveAsks()` (`assets/js/style_designer.src.js`) says something a person did would be lost. The browser's own question (`beforeunload`), "Exit" (`_pgExit()`) and Ctrl+G without an exit address all ask it.
- `isDirty()` answers another question: is there anything a save has to write. A page never saved always counts there, so an untouched new design stays savable. Never ask `isDirty()` on a way out.

## What is an untouched design compared with?
- `_pgLeaveStart`, taken by `_pgLeaveStartTake()`: every page never saved, the design's fields, the tabs with their groups, the Prototype view's settings and flows, the name and settings of the cached shared components.
- It is taken at the end of the panel set-up in `init()`, not in `_pgTabsInit()`: `initAssetsPanel()` writes the framework rows a design lacks (Bootstrap, icons, jQuery, "User Styles") into the asset fields after `_styleBaseline` is taken. A saved design whose rows are refreshed on opening is covered the same way.
- The editor's later start steps run inside `_pgLeaveFill(fn)`: a template's pages, the folder of a link, `?new_page=1`. It takes the start again only when nothing was changed before the step.
- A layout the editor gives a shared component by itself is noted with `_pgLeaveOwnMark(sid)`: a template's widgets, a stored widget without a layout (`prefetchShared()`; opening the System tab loads every widget of the site), an old Express Order widget. It is still written by the next save, and stops counting once the row's tree changes.
- A save sets the start to null; the saved baselines count from then on.
- New code that fills a value in by itself after `init()` goes through `_pgLeaveFill()`, or an untouched design asks again.

## What asks although nobody typed?
- Work the start brought and a leave would lose: pages of a Figma, Canva, document, ZIP or "Describe it" start, a sketch (`_sdSketchNewHeld()`), a page picked or copied from another design, a form placed by "New form", a classic style being converted.

## Which edits were missed before?
- An edit inside a shared component shown on a saved design's page was left without a question, since `isDirty()` reads only pages and design fields. `_pgLeaveAsks()` compares the shared components too.
- `_pgPageDirty()` answers for a page never saved before it reads the settings fields, so `_pgLeaveAsks()` reads them first, or a switch in Settings goes unnoticed.
- Symptom fixed (#18007, PR #18030): a new design asked about unsaved changes after one click on an empty place.

## How is it tested?
- `tests/designer_leave_question_test.php` runs `_pgLeaveAsks()` under Node; which value the editor fills in by itself shows only in a browser.

Related: docs/memory/designer/multi-page-designer-editor.md, docs/memory/designer/designer-lazy-dirty-checks.md, docs/memory/ui/unsaved-changes-guard.md
