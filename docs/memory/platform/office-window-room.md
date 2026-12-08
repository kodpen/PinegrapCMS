---
name: office-window-room
description: Room the sheet and document editors keep in the file window: heights, the status line, row numbers, phone, sheet tabs, table cells, focus on open in both windows (screen hunts 2026-11-29, 2026-12-08)
module: office
---

## How tall is the editor in the file window?
- `#file_edit_preview .office-view` is `max(46vh, calc(100dvh - 15rem))` high on a wide screen and 72vh under 576 px, where the window is full screen (`view_folders.php`). The preview box loses its 46vh ceiling when it holds an office view (`#file_edit_preview:has(> .office-view)`).
- Folder, File Description / Photo Gallery Caption and Design File sit in the "File details" fold (`pg_sub_fold()`, `#file_edit_details`) under the preview: folded while the window holds a workbook or a document, open for every other kind (`showFileEditor()`).
- Why (#12593): at 1440 × 900 a 46vh grid showed about seven rows and the three fields took half the window; now about sixteen rows.
- `.office-pane` (the grid) and `.office-doc` (the page) keep at least 6.5rem under the bars (`backend.src.css`).
- Why: on a 390 px phone the workbook's tabs, find line and format bar take about 15rem and the help line about 10rem; inside a 46vh box the grid was drawn 0 px high and no cell could be reached, and the document's page was a strip.

## How tall is the line under the grid or the page?
- `.office-status` (the help, the count of changes, a refusal) stops at about four lines (`max-height: 8em`) and scrolls; it shrinks (`flex: 0 .001 auto`) only once the grid or the page stands at its 6.5rem, so on a wide screen the three lines of help stay whole.
- Why (#14396): on a 390 px phone a refused formula listed every function under the help, the line ran past the editor's box and its end was cut, and the workbook's ten lines of help left the grid two rows.

## How wide are the row numbers?
- `.office-sheet tbody th` is `width: 1%`: as wide as its numbers. Before #14396 it took a share of the width the grid is stretched to, half the grid on a sheet of one column.

## How are many sheet tabs laid out?
- `.office-tabs` wraps on a wide screen up to 5rem and scrolls down past it; under 576 px it is one strip that scrolls sideways. It does not shrink (`flex: 0 0 auto`): a scroll box in a column would otherwise be squeezed and cut its tabs.
- Why: eleven sheets stacked one tab a line on a phone and pushed the bars and the grid out of the box.

## How does a table cell of a typed document break words?
- `.office-doc-edit .office-table .office-typing` breaks a word only when it cannot fit (`overflow-wrap: break-word`); a table wider than the page makes the page scroll sideways.
- Why: the typed paragraph's `overflow-wrap: anywhere` let a twelve-column table shrink to one letter a line on a phone.

## Where is focus when the window opens?
- On the editor's box (`#file_edit_office`, tabindex -1, no ring), set by the window's `shown` listener; Tab then reaches the tabs, the bar and the grid in order.
- Why: left to `pgUI`, focus went to the bar's first field: the find box of a workbook, the Size select of a document, where the first key typed chose a size.
- A channel's preview window (`previewFile()` in workspace.js) sets no focus itself: the grid's first cell and the typed page carry `autofocus` (`pg_office_view.js`), which `pgUI`'s dialog focus takes before the first field; on a touch screen the dialog itself (#14396). The page writes `tabindex="0"`, because the helper skips an element whose `tabIndex` reads -1, as an unwritten contenteditable does in Chromium.

## What checks it?
- `tests/office_window_room_test.php` (the rules are there). Seen on a sandbox at 1440 and 390 px, light and dark: an empty new workbook and document, an 80-column workbook of eleven sheets, a long document with a twelve-column table, a workbook with a password to modify, a failed save (refused and HTTP 500), names of 90 characters.

Related: docs/memory/platform/office-overview.md, docs/memory/platform/office-docx-page.md, docs/memory/ui/document-head.md
