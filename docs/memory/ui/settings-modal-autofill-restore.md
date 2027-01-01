---
name: settings-modal-autofill-restore
description: Settings defence against password-manager fills, dialog and page screens: hold/sweep restore, the gesture rule pgSettingsFill.owns(), patrol polling, the notice naming fields (#13020).
---

## Why are unchosen values put back instead of only not counted dirty?
- Identity-filling managers (Kaspersky) ignore `autocomplete` and vendor opt-outs. Merely "not counting dirty" leaves the value on screen and it enters the database at the next save.
- The dialog's `hold()` and the page guard's `hold()` keep every non-hidden control of `form.elements` (cards and drawers); `sweep()` writes an ownerless change back. A shut textarea is left out (code editors write it).
- An `<output>` is left out too: `form.elements` lists a slider's bubble. Held, it was put back when the slider had been held longer than 1200 ms or was filled by the assistant (#22756): a false password manager warning, and the bubble stood still, as writing its `value` replaces the elements inside it.
- The page guard holds after the page's ready handlers (`setTimeout` 0), so `pgSettingsRestore`'s typed values after a refused save are kept.

## Who owns a change? (`pgSettingsFill.owns()`)
- The control a trusted `beforeinput` reached (typing, paste, drop, an input method) since it was last held: a fill raises none.
- The control the last trusted key or press landed on, however long ago, while it keeps the focus (a native select browsed for seconds).
- Any other control only within 1200 ms of a gesture that landed on a widget that writes fields: a button ("Generate"), a card, a picker, a select, a box to tick, no control at all. A press or a Tab into a TEXT field makes only that field the operator's.
- A Tab or Shift+Tab on a button, a link or a box to tick only carries the focus on (`passes()`, #21322): it neither starts nor ends those 1200 ms. Before, a fill of the box it led to, and of its neighbours, was kept. Tab on an open widget, any other key, and a manager's own shortcut pressed there still count.
- A focus alone claims nothing. #13020: a password manager filled Hostname and Username of "How should system e-mail leave?" when a field took the focus; the old rule adopted every change within 1200 ms of any gesture.
- A card's script that writes with nobody's hand on the page calls `pgSettingsAdopt(list)` (dialog and page).
- A date or time box (`pg_fields.js`, `drawParts()`) is typed into, not its hidden field: on a trusted change of the box it adopts the field. Before #13136 a typed date (Add a day off) was put back and posted empty; a date picked on the calendar was kept.
- A chips field does the same for a chip a person adds, pastes or removes, never for a fill (Architect (2027-01-01)): `pg-chips.md`.
- Only trusted events count. A manager focused the box with `focus()` and dispatched its own `keydown`, `input` and `change` (#9086).
- When a dialog pane is painted the gesture, the landed control and the typed set are cleared.

## What if the filler fires no event?
- Kaspersky writes the value with no event. `patrol()` polls every 600 ms (dialog while open; the page always), also while a gesture is fresh: a "Generate" that writes a moment after its click with no event is seen only by the poll, and adopted while the gesture covers it.

## What does the operator see?
- One notice per newly put-back field, naming them: `data-pgfilled` + `data-pgfilledlist` ("Put back: {var:1}.") on the dialog and on `#pg_settings_page_form`; the dialog's notice box, a warning toast on the page.

## What if a manager keeps rewriting?
- Every rewrite is put back; a chips box is drawn again with it (`redraw()`). Right before the dialog's save (`harden()`) and the page's submit, a field put back before and changed again returns to its held value, but for the box the person is still in.

When a change is judged: settings-number-typed-fast.md. Related: settings-modal-autofill-lock.md
