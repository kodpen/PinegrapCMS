---
name: panel-screen-single-ids
description: Ids a panel page already carries (content, footer, header) and no field takes again; a block drawn twice has an id a place; no button of Design examples names a drawer it does not draw (#24221)
module: look_examples, privacy_request_form
---

## Which ids does every panel page already have?
- `content` (the page's `<main>`), `header` (the top bar) and `footer` (the foot every screen prints). A field never takes one of them as its `id`; its `name` may be the same word.
- Symptom (#24220): on Create and Edit Auto Dialog the select "What does it show?" had `id="content"`. `getElementById("content")` gave its script `<main>`, whose value is undefined: with "A designed pop-up" chosen the shared components never appeared and the URL stayed required, so the dialog could not be saved; editing the width of one that shows a component hid the component's row. The label led to no field. Seen only with a visual design on the site, when the form asks that question.
- Now: `dialog_content` (`name="content"`) in `includes/templates/edit_auto_dialog.php`, `template_footer` (`name="footer"`) in `whatsapp_template.php` and `assets/js/whatsapp_template.js`.

## What when a block is drawn twice on one page?
- Each place gives it an id. `pg_edoc_card_connection_html()` takes one as its fourth argument: the E-Invoice card draws Paraşüt in the ERP's provider list (`pgsub-edoc-parasut-connection`) and under "Use Paraşüt" (`pgsub-parasut-connection`).
- A script that draws a card counts its rows: `filesRow()` in `assets/js/pg_assistant_chain.js` (`pg_chain_files_<chain>_<n>`), since a page may show one chain twice.

## Why do some buttons on Design examples open nothing?
- The patterns are drawn by the screens' own functions, whose buttons name drawers of those screens. Bootstrap throws an error on a press that names a drawer the page does not hold. `pg_look_examples_no_drawer()` takes the three attributes off; the button looks the same.

## How does an address in a card row fit 390 px?
- The text column is `flex-grow-1 min-w-0` and the address `text-break`. Without `min-w-0` the row is as wide as the address and pushes the switch off the screen (the card "Public request form": 28 px of sideways scroll).

## How is a page checked?
- `tests/panel_screen_single_ids_test.php` reads the root screens, the templates and the settings for a field with one of the three ids, and Design examples for a drawer that is not drawn.
- In the browser: count `[id]`, and `documentElement.scrollWidth - clientWidth` at 390 px. `add_auto_dialog.php` shows its question only when a `style` row has the layout `visual_designer`.
- On the message template screen the label of the message names `body_editor`, a `div` put in the textarea's place by `pg_var_chips.js`: not a fault.

Related: docs/memory/ui/auto-dialog-shared-form.md, docs/memory/ui/look-design-examples-patterns.md, docs/memory/core/privacy-request-form.md
