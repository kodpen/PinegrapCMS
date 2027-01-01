---
name: pg-chips
description: Chips fields (data-pg-chips) on Bootstrap 6 Chips since B9a (#2208): the box drawn after the hidden input, silent fill, change back into the input, the translated Remove label, init timing
---

## How is a chips field drawn?
- `drawChips()` in `assets/js/pg_fields.js` puts a `.chip-input.pg-chips` box after the posted input (class `tagin` keeps that input `display: none`): a `.chip` per stored value and a `.form-ghost` input (placeholder from `data-placeholder`, disabled with the input). Then `pgUI.chips.get(box, {separator})` creates Chips.
- The box takes the input's classes except `tagin` and `form-control(-sm/-lg)`; `form-control-sm` adds `pg-chips-sm` (designer keyword box). Panel look in `backend.src.css` (`.pg-chips`), dark editor dialog in `style_designer.css`.

## How does a long value end in an ellipsis?
- Bootstrap's `.chip` is a flex box, so a bare text value is an anonymous flex item that `text-overflow` never reaches: a long value (a 63-character tracking number on View Order) was cut off mid-character (#12419).
- `dressChips()` moves each chip's text into `<span class="pg-chip-text">` (`min-width: 0`, ellipsis, rule beside `.pg-chips > .chip` in `backend.src.css`) and sets the chip's `title` to the whole value. It runs after drawing and after every change, because Chips writes a typed chip as bare text too. The value is still read from `data-bs-chip-value`, never from the text.

## Why are the chips in the markup before Chips is created?
- Chips posts nothing and announces only through `change.bs.chips`. Filling it with `add()` would fire change for a stored value and mark the settings dialog dirty. Chips reads markup chips silently.
- Every add or remove writes the joined list into the input and fires its native bubbling `change`. `pgChips.set()` writes the input, fires one change, disposes the box and draws it again.

## Where does the remove button's label come from?
- Bootstrap hard-codes `aria-label="Remove"` on `.chip-dismiss`. `pg_fields_script()` prints `data-pg-remove-label="<lang('Remove')>"` on its tag; the engine relabels every button "Remove: <chip value>" after drawing and after each change. A chip reached with Tab becomes the selection, so Delete removes it (`pg-fields-speech.md`).

## How big is the remove button on a touch screen?
- Under `@media (pointer: coarse)` `.chip-dismiss` in a `.pg-chips` box is at least 1.5rem square (Bootstrap: 1rem, no padding); the icon stays 1rem. A missed tap used to select the chip instead of removing it. The designer keyword box (`#styleSettingsModal`) is left out. Same block: System Status `.pg-checks > .pg-check` chips 1.5rem tall, gap 4px. Test: `tests/panel_tap_targets_css_test.php`.

## When is it drawn?
- Chips' data API reads only `[data-bs-chips]` on DOMContentLoaded: never put that attribute on a field. `pgFields.init()` draws on DOMContentLoaded (the bridge module has run by then); a field met before `window.bootstrap` is set waits for `pgUI.ready()`. Injected markup: `pgInitInjected()` calls `pgFields.init(scope)`.
- The ghost input is never disabled for `readOnly`: the settings dialog latches every text field read-only until someone reaches it, the hidden input too.

## Why did a typed chip vanish on Save in Site Settings?
- The key lands in the ghost input, so the guard against password managers took the write into the hidden input for a fill, put it back and warned; the chip stayed in the box. Architect (2027-01-01): `drawChips()` calls `pgSettingsAdopt([el])` for a person's chip, in every chips field.
- A person's: the change comes while a trusted key, paste, click or typed `input` is under way in the box. Leaving the box counts only for typed text, as a script's `blur()` is trusted too. Test: `tests/pg_chips_person_test.php`.

## What went with tagin?
- `tagin()` left `backend.src.js`, its CSS left `backend.src.css`; the add/edit menu's `<ul class="…">` preview uses a plain `.chip`. Tests: `tests/pg_fields_test.php` (`test_pg_fields_chips_on_bootstrap_6`).
