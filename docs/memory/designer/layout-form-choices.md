---
name: layout-form-choices
description: What the choices of a classic form keep when it becomes design elements: e-mail address, upload folder, shortened pick list, starting choice; what is named before the first save (#19137)
module: layout_convert, custom_form
---

## Does a converted form still reach the branch that was chosen?
- Yes. The widget's controls keep the row ids, and the first save keeps each choice's addresses, folder and target by `custom-form-choice-settings.md`. They stand in "Send the answer by choice" (`custom-form-choice-mail.md`) right after the conversion.

## Why were the addresses lost with some layouts?
- The classic page fills a pick list from its row and drops whatever options the layout file has typed (`liveform`). The converter kept the typed ones, so a typed "Choose" or an old list replaced the choices, and the first save deleted them with their addresses. Now the row's choices are the list.
- The field's default value picks the starting choice before the choices' own mark (`_pg_lfc_chosen()`), as on the classic page. It was ignored: an office use only list stored nothing for a visitor and its branch got no answer.

## What does the conversion name as lost?
- `pg_layout_form_choice_losses()` reads the converted tree with the save's own functions; `layout_code` / `convert` answers it as `choices`, the editor shows it in a message that stays until it is closed.
- Addresses and folder of a choice the widget lacks: a list the layout draws as a text or hidden box, a second radio button or check box of one value, a choice with no value.
- The pick list a choice shortens. The classic page does that by the default of an office use only list alone; a designed form offers every list whole. The target stays stored.

## Which paths convert a form?
- Only "Convert to design elements". "Move to the Page Design Studio" leaves a custom form page's System region, which this button then converts. No API or MCP call converts one.

Tests: `tests/custom_form_choice_settings_test.php`.

Related: docs/memory/designer/layout-form-converter.md, docs/memory/designer/custom-form-choice-mail.md
