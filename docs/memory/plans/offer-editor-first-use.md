---
name: offer-editor-first-use
description: Plan (owner 2026-12-02): what a first offer meets on Create Offer: the empty code named under its field, the template choice kept reachable, a Copy button for new key codes; one step, OE1
priority: 6
---

## What was seen? (2026-12-02, 1440 and 375 px, a first offer from the template "Discount with a code", three key codes generated)
- Create Offer opens with its button "Create · 1 to fix" disabled. The one thing to fix is the empty Offer Code (`hardErrorCount()` in `assets/js/offer_editor.js` counts it) and nothing says so: a condition, a result, the dates and the up-sell each show their line, the code field none. The "?" in the summary is its only trace.
- Once a template is chosen the "Template" card is gone for good (`templateChosen`): whoever picked the wrong one reloads the page and answers the unsaved-changes question.
- "Generate codes" puts the new key codes in a read-only box, "The codes just created", with no Copy button, though they are handed to customers from there.
- Seen and left as it is: "Manage key codes" opens All Key Codes whole, not this offer's codes (the list's search does not read the address); the Offers list on a phone is PW1's of `phone-width-fixes.md`.

## Which steps?
- OE1 (S) the offer editor: the three points above. It shares no file with an open step. Opened on a sandbox.

## OE1: what is built?
- `assets/js/offer_editor.js`, `includes/templates/edit_offer.php`, `edit_offer.php` (its texts). The save, the server's checks and the stored rows do not change.
- Code: under the Offer Code field a line in the look's field-error place, shown while the code is empty, in the server's own words "Please enter an offer code." (`_pg_offer_validate()`), so no new text; the field carries `aria-invalid` and `aria-describedby`. A server message for `offer.code` shows in the same place. The button's count is unchanged.
- Templates: on an offer not saved yet the choice stays reachable. After a template is chosen the card folds to one quiet row, "Start from another template", which opens it again. Choosing a template while the offer holds a condition or a result replaces them (never the code, the message or the options) after the panel's confirm; with none, at once. A saved offer shows neither the card nor the row.
- Key codes: beside "The codes just created" the look's Copy button (`pg_copy_button()`, `ui/copy-buttons.md`) copies the box's lines; on a refusal the box is selected.
- Whatever else the step meets on the screen it fixes in the same PR (`workflow/screen-step-fixes-what-it-meets.md`).

## OE1: tests and screen check
- `tests/offer_editor_validation_test.php`: the code's line by state (empty, typed, a server message); a template chosen over another keeps the code, the message and the options. `tests/offer_editor_focus_test.php`: where focus goes when the card opens again.
- Sandbox: Create Offer opened fresh, a template chosen, another chosen over it, its rows removed, key codes generated and copied, keyboard only; 1,440 and 390 px, light and dark.
- Memory: `ui/offer-editor.md` (the code's line, the template row).

## Close-out
- The architect deletes this file once OE1 has landed.

Related: docs/memory/ui/offer-editor.md, docs/memory/ui/offer-code-key-codes.md, docs/memory/ui/copy-buttons.md
