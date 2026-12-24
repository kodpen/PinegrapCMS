---
name: assistant-screen-fill-writer
description: How the Assistant column writes values into the open form: keys, each field's own setter, waiting for dependent lists, what is refused, Undo, when nothing is written, the marks
module: assistant_panel
---

## How does a field get its key?
- `scan()` in `assets/js/pg_assistant_fill.js`: the field's name, else `#id`; check boxes named `x[]` add `=value`; a repeat adds `~2`. A radio group is one field, a month/day/year triplet too. With a modal window open, only its fields.

## How is a value written?
- Through the field's own setter and its events: `pgChips`, `pgCombobox`, `pgDatePicker`, `pgDateTimeField`, `pgPicker.set()` (a record its server answer lets be chosen, by id or exact name), the editor's `setData()`; a check box or radio by `click()`, as its script may listen to that alone; the rest by value with `input` and `change`.
- A plain field is asked first on a copy (`takes()`: pattern, range, step, length). Money takes `1234.56` or the box's own way; `1.234` on a box of two decimals is refused, not guessed.
- Site Settings puts back what nobody typed: each write is told to `pgSettingsAdopt()` before its events.
- `still()` holds back what a field's script would start (a form sent, `window.open`, leaving by script where the browser has the Navigation API) until the person's first press or key.

## What about a field that depends on another?
- Fields are written in the screen's order. When the fields have stood still for 0.5 s (1.5 s while a choice is missing) and no request runs, a missing choice is tried again and a value a script took back is written once more.
- What does not hold then is put back whole, also when another field took it off the screen (it is still sent with the form), and listed under "fields were not filled" with its reason. Fields that changed by themselves are named under "Changed with them:".

## When is nothing written?
- The look is not of this page load, or its address, or the record of a filled field's form (its hidden `id`) changed: "Nothing was filled: the screen these values are for is not open, or it was loaded again."
- A field the person changed since the look keeps their value ("you changed it meanwhile").

## What does "Undo" do?
- Every old value comes back in one step, those that followed too. A field the person changed since the fill keeps theirs ("Kept as you changed them:"), and so does the filled field their value needs, a country under the state they chose ("Left as filled, since your change needs them:"). What cannot be put back is named.
- Only until the page is left.

## How is a written field marked?
- The screen's own AI mark where the field has one (`pg_ai_fields.js`, stored with the save), else the same pill beside the label, for this page only; it goes with the value. The watch leaves `.pg-ai-mark` out of a label.

Related: assistant-screen-fill.md, ui/pg-field-wrappers.md, ui/picker-field.md, ui/settings-modal-dirty-tracking.md
