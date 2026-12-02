---
name: offer-editor-start
description: Create Offer's first use (OE1): the empty Offer Code named under its field, the template card folded to "Start from another template", a template over rows asks first, Copy for new key codes
---

## What does the Offer Code field say while it is empty?
- Under the field, in the look's field-error place (`.pg-field-help.pg-field-error`, `#pg-if-code-error`): "Please enter an offer code.", the words `_pg_offer_validate()` refuses with (`L.enterCode`). The field carries `aria-describedby="pg-if-code-error"` and `aria-invalid` while the line shows.
- A server message for `offer.code` shows in the same place and wins; typing drops it (`codeError()`, `renderCodeError()` in `assets/js/offer_editor.js`).
- The button's count is unchanged: the empty code is still one of "Create · 1 to fix" (`hardErrorCount()`).
- Before, nothing under the field said what the one thing to fix was (seen 2026-12-02).

## How is the template choice kept reachable?
- On an offer not saved yet (`isNew`, a duplicate included) the "Template" card shows while the offer holds no row; once a template is chosen or a row added it folds to one quiet row, "Start from another template" (`#pg-if-quick-again`, `renderQuick()`).
- The row opens the card again (`quickOpen`), with a quiet Cancel that folds it back. A saved offer shows neither.
- Focus: opening the card goes to the template chosen last, else the first card; Cancel goes back to the row; a chosen template to the first field it filled; Blank offer to the Offer Code.
- Before, the card was gone for good after one choice: a wrong pick meant a reload and the unsaved-changes question.

## What does a template over rows do?
- While the offer holds a condition or a result, the panel's confirm asks first (`pgConfirm({look: 'a', afterClose: true})`, "Replace the conditions and results?", button "Replace"); with none, it fills at once (`chooseTemplate()`).
- It replaces the conditions and results, Blank offer included (it leaves none), and drops their server messages (`dropListErrors()`). The code, the message and the options (dates, up-sell, best offer, scope) stay. The require-code switch follows the template, as before.

## How are new key codes copied?
- Beside "The codes just created" the look's Copy button: `pg_copy_button('', lang('Copy the codes'), 'pg-if-keycodes-list', true)` copies the box's value at the press; on a refusal the box is focused and selected (`copy-buttons.md`).

## Which confirms moved to the look?
- Delete Offer and Delete all codes ask through `pgConfirm({look: 'a', afterClose: true})` too.

## What was seen and left?
- The rest of the screen still draws Bootstrap's `btn`, `form-control` and `list-group-item` classes, not look A's recipes: a whole-screen pass, past this step's size.
- "Manage key codes" opens All Key Codes whole, not this offer's codes.

Tests: `tests/offer_editor_validation_test.php`, `tests/offer_editor_focus_test.php`.

Related: docs/memory/ui/offer-editor.md, docs/memory/ui/copy-buttons.md, docs/memory/ui/offer-code-key-codes.md
