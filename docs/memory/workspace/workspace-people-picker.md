---
name: workspace-people-picker
description: The Workspace people picker (peoplePicker() in workspace.js): rows with check, face, name and department; a search, count and chips above eight people; Turkish folding; keys; never shrinks in a drawer
---

## Where is it, and who calls it?
- `peoplePicker(selected, allowed, left)` (left: whom the record names, so that one no longer on the team is drawn, marked "Not in the team") in `assets/js/workspace.js`, handed to other scripts as `h.peoplePicker` / `kit.peoplePicker` / `K.peoplePicker`. Callers: a task's people, a new channel's members, "Edit discussion" (Bring people in), Add to the plan, New plan, approvals, group shares, flows and the other forms found by searching `peoplePicker(`.
- What a caller gets is unchanged: a `div.ws-people-select.ws-pp[role=group]` with `value()` (chosen ids as numbers), `set(ids)` (no event) and a `change` event on each toggle. `aria-invalid="true"` on the box turns its line rose. The caller names it (`formParts.field()` gives `aria-labelledby`).

## What does it draw?
- One `button.ws-pp-row[role=checkbox][aria-checked]` a person, 40 px high (44 under 576 px): the check (`.ws-pp-check`, the look's 17 px check), the face at 24 px with the presence dot, the name 14/500 (550 when chosen), the first department of `BOOT.departments` holding the person at the right in 12 px fg3, nothing for none.
- Chosen: the row tinted with the accent at `--pg-tint-select`; a chosen row never moves. People chosen as it opens stand first, then the rest in the team list's order (by name).
- Box: radius 12, the field's line, ground and inner shadow, `flex: none` so a drawer's column never squeezes it to a strip. The list shows six rows (`max-height: 248px`) and scrolls inside.

## When is there a search?
- Only above eight people: a 36 px row on top with the magnifier, "Search people", "{n} selected" while somebody is chosen, and a clear button while text is typed.
- It filters by name as typed; `peopleFold()` lower-cases, reads İ, I, ı and i as one letter and drops marks (ş as s), one letter for one, so the matched letters are marked in the name. No match: "Nobody matches "{text}"."
- Chips under it, one a chosen person (face 16, name, a cross "Take out {name}"), two lines at most, then "+{n} more". The box wears the field's focus ring while the search has focus.

## Which keys?
- With a search: Tab reaches the search; Down and Up walk the rows (a 2 px accent ring inside the row, `aria-activedescendant`); Enter turns the walked row, Space too once the arrows are used (before that it types a space); Esc clears a typed search and does not close the drawer then.
- A chip's cross pressed from the keyboard hands the focus to the cross now in its place, the one before it, or the search (`chipOut()`); the chips are drawn again on each turn, and the focus fell to the page body before.
- Without: one row takes Tab, Down and Up move between rows, Space or Enter turns one.
- A read-only task turns rows and chips off with its fields (`.ws-pp-row, .ws-pp-chip button`).

## What else uses its old look?
- The approval form's agents (`agentPicker()` in `workspace_approvals.js`) keep the pill toggles (`.ws-people-select` with `.ws-person-toggle`).

## Where is the recipe?
- Design examples, pattern "People picker" (`pg_look_examples_people_picker_pattern()` in `includes/fn/look_examples.php`): eight or fewer, and more than eight with two chosen.

Tests: `tests/workspace_people_picker_test.php`.
