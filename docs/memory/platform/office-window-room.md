---
name: office-window-room
description: Room the sheet and document editors keep in the file window: heights, phone, sheet tabs, table cells, focus on open (screen hunt 2026-11-29)
module: office
---

## How tall is the editor in the file window?
- `#file_edit_preview .office-view` is 46vh high on a wide screen and 72vh under 576 px, where the window is full screen (`view_folders.php`). The preview box loses its 46vh ceiling when it holds an office view (`#file_edit_preview:has(> .office-view)`).
- `.office-pane` (the grid) and `.office-doc` (the page) keep at least 6.5rem under the bars (`backend.src.css`).
- Why: on a 390 px phone the workbook's tabs, find line and format bar take about 15rem and the help line about 10rem; inside a 46vh box the grid was drawn 0 px high and no cell could be reached, and the document's page was a strip.

## How are many sheet tabs laid out?
- `.office-tabs` wraps on a wide screen up to 5rem and scrolls down past it; under 576 px it is one strip that scrolls sideways. It does not shrink (`flex: 0 0 auto`): a scroll box in a column would otherwise be squeezed and cut its tabs.
- Why: eleven sheets stacked one tab a line on a phone and pushed the bars and the grid out of the box.

## How does a table cell of a typed document break words?
- `.office-doc-edit .office-table .office-typing` breaks a word only when it cannot fit (`overflow-wrap: break-word`); a table wider than the page makes the page scroll sideways.
- Why: the typed paragraph's `overflow-wrap: anywhere` let a twelve-column table shrink to one letter a line on a phone.

## Where is focus when the window opens?
- On the editor's box (`#file_edit_office`, tabindex -1, no ring), set by the window's `shown` listener; Tab then reaches the tabs, the bar and the grid in order.
- Why: left to `pgUI`, focus went to the bar's first field: the find box of a workbook, the Size select of a document, where the first key typed chose a size.

## What checks it?
- `tests/office_window_room_test.php` (the rules are there). Seen on a sandbox at 1440 and 390 px, light and dark: an empty new workbook and document, an 80-column workbook of eleven sheets, a long document with a twelve-column table, a workbook with a password to modify, a failed save (refused and HTTP 500), names of 90 characters.

Related: docs/memory/platform/office-overview.md, docs/memory/platform/office-docx-page.md, docs/memory/ui/document-head.md
