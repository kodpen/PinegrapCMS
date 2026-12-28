---
name: assistant-screen-fill-writer
description: How the Assistant column writes values into the open form: keys, each field's own setter, waiting for dependent lists, what is refused, Undo, when nothing is written, the marks
module: assistant_panel
---

## How does a field get its key?
- `scan()` in `assets/js/pg_assistant_fill.js`: the field's name, else `#id`; check boxes named `x[]` add `=value`; a repeat adds `~2`. A radio group is one field with all its choices, a group of the same name in another form a second one (`~2`); a month/day/year triplet is one field too. With a modal window open, only its fields.
- `known()` keeps a look's keys on their elements: a repeated row keeps its key when a row before it is taken away or added (rows a script drew again whole go by place).

## How is a value written?
- Through the field's own setter and its events: `pgChips`, `pgCombobox`, `pgDatePicker`, `pgDateTimeField`, `pgPicker.set()` (a record its server answer lets be chosen, by id or exact name), the editor's `setData()`; a check box or radio by `click()`, as its script may listen to that alone; the rest by value with `input` and `change`.
- A plain field is asked first on a copy (`takes()`: pattern, range, step, length). So is an empty value: a colour and a slider cannot be empty (a browser puts black or the middle), so clearing one is refused and named on the card. Money takes `1234.56` or the box's own way; `1.234` on a box of two decimals is refused, not guessed. A box with a number mask (`integer`, `decimal`) is read the same way and asked for the same number afterwards, as the mask makes 125 of 12,5.
- Site Settings puts back what nobody typed: each write is told to `pgSettingsAdopt()` before its events.
- `still()` holds back what a field's script would start (a form sent, `window.open`, leaving by script where the browser has the Navigation API) until the person's first press or key. Two may hold at once (`pg_record_follow.js` too): the last one frees the page.

## What about a field that depends on another?
- Fields are written in the screen's order. When the fields have stood still for 0.5 s (1.5 s while a choice is missing) and no request runs, a missing choice is tried again and a value a script took back is written once more.
- What does not hold then is put back whole, also when another field took it off the screen (it is still sent with the form), and listed under "fields were not filled" with its reason. Fields that changed by themselves are named under "Changed with them:".

## When is nothing written?
- The look is not of this page load, or its address, or the record of a filled field's form (its hidden `id`) changed: "Nothing was filled: the screen these values are for is not open, or it was loaded again."
- A field the person changed since the look its value was given on (`look` of each row of `screen_fill`) keeps their value ("you changed it meanwhile"). What another fill or its Undo wrote is no such change (`moved()`).

## What if the person types while it writes?
- `hands()` hears their trusted events during a fill and an Undo: a field with their hand in it and another value is theirs, is not written again, not listed under "Changed with them:" and not undone. The focus stays where they went. A box pressed by the writer (`press()`) is left out, since a browser calls its change trusted.

## What does "Undo" do?
- Every old value comes back in one step, those that followed too. A field the person changed since the fill keeps theirs ("Kept as you changed them:"), and so does the filled field their value needs, a country under the state they chose ("Left as filled, since your change needs them:"). What cannot be put back is named; with another record in the form that is every field, and the card stays.
- Also a field on a tab or folded part left since, and however many looks came after. Only until the page is left.

## How is a written field marked?
- The screen's own AI mark where the field has one (`pg_ai_fields.js`, stored with the save), else the same pill beside the label, for this page only; it goes with the value. The watch leaves `.pg-ai-mark` out of a label.

Related: assistant-screen-fill.md, ui/pg-field-wrappers.md, ui/picker-field.md, ui/settings-modal-dirty-tracking.md
