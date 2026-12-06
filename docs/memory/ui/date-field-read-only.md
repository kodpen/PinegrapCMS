---
name: date-field-read-only
description: A read-only date, date-and-time or time field keeps a read-only box whose calendar neither opens nor picks, follows the field, and the Site Settings guard mark (#13306)
---

## What does a read-only date field do?
- Its box is read-only and its calendar neither opens (focus, click, keys) nor writes a pick, so the fixed value is posted, as the browser kept a read-only `<input type="date">`. Before #13306 the box took only `disabled`: a visitor could type or pick another day on a site form and the new value was posted.
- The same for every date, date-and-time and time field of `pg_fields.js`, panel included, and a site-text `data-pg-date` field read-only itself (its own input is the box).

## Where is it in the code?
- `isShut(field)`: disabled, or read-only without `data-pgro`. `makeCalendar()` binds a focus, click and keydown stop before the calendar's own listeners and asks `isShut()` on each event; its `onPick` is dropped while shut.
- `followShut(el, box)`: the box takes the hidden store's `disabled` and `readOnly`, called by `drawParts()` and `showParts()`; an open calendar is closed when the field shuts.

## How does a box follow a field turning read-only or back?
- As for `disabled`: set `readOnly` on the store, then `pgFields.refresh(el)` or a change event on the store; the box follows on its next redraw.

## Why is `data-pgro` open?
- The Site Settings guard against password managers shuts every text field read-only until a person reaches it and marks it `data-pgro` (`pgSettingsFill.latch()` in `backend.src.js`). A store with that mark is not read-only by its screen, and a box the guard holds keeps its mark through a redraw, so the guard opens it as before. The chips box stays unlatched for the same reason.

## What was left?
- Chips (`data-pg-chips`) do not follow a read-only input: no screen prints one read-only today. Combobox and the month, day and year selects wrap selects, which have no read-only state.

## Where is it tested?
- `tests/pg_fields_wrapped_readonly_test.php` (Node, the fakes of `tests/pg_fields_test.php`).

Related: docs/memory/ui/site-native-date-inputs.md, docs/memory/ui/pg-field-wrappers.md
