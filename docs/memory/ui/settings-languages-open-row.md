---
name: settings-languages-open-row
description: Site Settings › Languages, Site languages opened and a language's drawer after board B (#12398): edged list, code chip, switch rows, folded sub-row, one link
---

## How is Site languages drawn open?
- Source language, "Currency sign" ([[currency-sign-by-language]]), then "Target languages" as one edged list (`pg-card-inner`, a row a `pg-card-inner-row pg-set-lang-row`, a divider between rows).
- A row: the code as a plain code chip (`.pg-code-chip`, no dot, on the Design examples screen beside the pills), the name, one line (`pg_languages_target_line()`: "/en/ · Claude, then Browser engine · translated on save", the index policy only when not "Reviewed texts only"), the pill "Served" or "Not served", "Edit" with a pencil; under 576 px only the pencil (#12398).
- Five languages in view, then "Show all N" (`ws_assistants_list_cut()`, `ws_assistants_show_all_html('languages', …)`, `settings-assistants-long-lists.md`) opening `pgset-languages-all`, titled "Target languages", with every row; a row's Edit there opens the language's drawer over it. Before the bug hunt of 2026-11-29 every language stood in the pane, past the dialog's foot.
- The rows past the fifth stay in the form, hidden (`data-pg-lang-past`), so their Remove boxes post and `pgConfirmTicked()` asks; the drawer's copies carry no box. Remove and Undo mark a language in the pane and in the copy; a hidden row marked for removal comes into view with its Undo, as the page's drawer closes back to the pane.
- Undo is a plain word, not a `.pg-btn-label`: under 576 px that label is hidden, and Undo, having no icon, stood empty until the same hunt.
- "Edit" opens the drawer `pgset-lang-<code>` (`pg_settings_drawer()` into `$pg_settings_modals`).
- The drawer's head: the code chip, the name, "Served at <host>/en/" (`HOSTNAME_SETTING . PATH . prefix`), or "Not served yet; its address is …".
- The drawer's body: Served and Translate on save as switch rows (`pg-set-fold` + `pg-set-switch-row`: label in the row's name, help quiet under it, switch at the end), "Name and address", "Translation" with `pg-field-label` labels.
- Then number, date and og:locale in the folded sub-row "Number and date format" whose state is "1,234.56 · n/j/Y" (`pg_sub_fold()`, `sub-fold-row.md`). Its boxes carry `form=` and post with the pane's Save (`settings-drawer-card-form.md`); "Done" closes it.
- "Remove language" (the look's soft danger button, `pg-button-danger`) in the drawer's foot ticks the row's hidden `languages[<code>][remove]` box, which stays in the row so `pgConfirmTicked()` (it reads the form's descendants only) still asks before the save. The row then says "Removed when the settings are saved" with "Undo".
- "Add a language": a select of about 240 px (`.pg-set-lang-add`, its label visually hidden) beside the quiet plus button that submits the pane's Save, and one line: "Added when the settings are saved; it starts with the browser engine, which needs no key." A page, file or short link the new directory would shadow is told by the save's refusal, which lists them.
- One door to the Translations screen: the accent link "Open the Translations screen →" at the row's end; the card head has no button (#12398).
- A refused prefix or og:locale opens its language's drawer with the field marked and focused, on the page and in the dialog, though `languages.save.php` names no drawer: the drawer is found from the field; a shut sub-row round it opens (`settings-drawer-card-form.md`).

Related: docs/memory/ui/settings-languages.md, docs/memory/ui/sub-fold-row.md, docs/memory/ui/settings-last-panes-drawing.md, docs/memory/ui/settings-drawer-card-form.md
