---
name: volunteer-past-shift
description: Add shift on a volunteer programme with a day that is past: it is saved and a warning says so; a weekly series says how many
module: volunteer_board
---

## What does "Add shift" do with a day that is past?
- It saves the shift and shows a warning beside "Shifts added": "This shift is on a day already past." Of a weekly series it says how many of its shifts are (`pg_volunteer_shifts_past()`, pure).
- It is not refused: hours of a day gone by are entered on such a shift.
- Past is a day before today in the site's time; a shift of today that has started gives no warning.
- "Copy last week" gives none: it fills the week on screen.

## What was the symptom?
- A wrong month or year in the day was saved without a word, and the shift stood in a week nobody opened.

Test: `tests/volunteer_past_shift_test.php`.

Related: docs/memory/core/volunteer-board.md
