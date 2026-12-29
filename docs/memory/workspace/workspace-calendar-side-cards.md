---
name: workspace-calendar-side-cards
description: Work calendar side cards at laptop width and beside the open Assistant column (#5189, #23251): when the side stands under the grid, figures in a row
---

## Why does ws_minutes_label() return no-break spaces?
- The side column folds behind the bar's "Figures" (`workspace-calendar-cells.md`).
- In the 228 px side column of `workspace_calendar.php` the person line ("1 done · 0 open · 0 overdue · 1 h") wrapped between number and unit, leaving "h" or "min" alone on a line (#5189). `ws_minutes_label()` (`includes/workspace/people.php`) now turns every space of its label into U+00A0, so "1 h 30 min" never breaks. Every caller shows it as text (task estimate, time figures, scheduled rule values, / command summary), so the change is display-only.

## How is a "who carries the work" row laid out?
- `.ws-extreme` (`workspace.js`, side cards of the calendar): icon, avatar, then one column with the label, the name and the task count (`small.ws-extreme-count`). The count used to sit beside the name and left it 59-69 px, cut with an ellipsis; the name now wraps (`overflow-wrap: anywhere`) and is never cut.

## When does the side column stand beside the grid?
- By the width of the row that holds both, not only by the window: the open Assistant column takes its share of the same window, and the side column was a quarter of what was left. At 1280 px a figure box had 16 px inside and "18" read as "1" above "8" (#23251).
- In a row under 60rem the side column stands under the grid (the `min-width` step of docs/memory/ui/look-field-row-width.md, no container query). "Figures" then scrolls to it; the start folded and the kept choice still go by the window (`STACKED`).

## How many figures stand in a row?
- Three where each has 5rem, two where not (`.ws-figures`): in the 228 px column "1284" and the German "Nachrichten" broke in the middle even with the Assistant column shut. No other screen uses `.ws-figures`.

Test: `tests/workspace_calendar_side_test.php`.
