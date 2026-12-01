---
name: shared-components-panel
description: Deleting shared components and system widgets without opening a design (designs home panel), how usage is counted, and why deleting a design leaves those rows alone (pg_designer_delete_design()).
---

## Where are components deleted without opening a design?
- Designs home (`view_system_styles.php`): the button "Shared components and system widgets" above the list opens an offcanvas built by `pg_designer_components_card($user)` (`includes/designer_screen.php`); designers only, absent before the table exists or when it is empty. It lists and deletes; editing stays in the editor.
- These rows belong to no design: a template's widgets outlive the design that opened them.
- Columns: name; kind (widget label from `pg_sw_type_labels()`, the PHP mirror of `SW_TYPES` in `style_designer.js`, kept in step by `tests/designer_components_test.php`); source (template, from a `template:` category or `template_origin`; import, from `import:<project>`); where it is used; last change.
- Delete goes through `shared_component` sub-action `delete_many`: a row a saved page still places is kept unless the request says `force` and comes back in `kept` with its usage; content editor grants go with the row; one activity log line names every deleted row.

## When are the rows read?
- Only when the panel first opens (#6075: 1117 rows, 1.2 MB of HTML printed into the closed drawer on every visit). The card reads `COUNT(*)` for the button; `designer_home.js` asks `shared_component/home_rows` (full designer, `pg_designer_components_rows()`, page cache clean) on the opener's click and fills `#sd-comp-rows`. A failed load shows its message and asks again on the next open. Rows keep `data-usage` for the confirmation.

## How many rows can one delete take?
- Any number, in one request (#4452). The 500 cap is gone: tested templates leave hundreds of rows, and clearing them in rounds was too hard.
- The panel has no filter and draws every row, so "Select all" ticks them all. The confirmation names the first 20 rows (the used ones lead), each with at most five pages then "+N more" (`usageLine()`), and counts the rest (`and {var:1} more`); its body scrolls (#12602: a footer on 150 pages put "Delete (254)" off the screen).
- The "Used on" cell shows five places; the rest wait behind a "+N more" button that opens them (`pg_designer_components_usage_cell()`).
- Server: `pg_shared_component_delete_ids()` cleans the ids, `pg_shared_component_usage()` is read once for all of them, `pg_shared_component_delete_split()` decides deleted/kept, and every IN list (name lookup, delete, `_sc_delete_grants()`) goes in slices of 500 (`pg_shared_component_id_slices()`). Tests: `tests/designer_components_test.php`.
- The editor's bulk delete (`_bulkDelete()`) uses the same request and answer.

## How is usage counted?
- `pg_shared_component_usage($ids)` (`includes/fn/designer.php`): every page tree referencing the id, through any number of nesting levels, the recycle bin included (`binned`: a page brought back from the bin must find its widget where it left it).
- A binned page shows the name it had before the bin. If its design was deleted, `style_name` is `''`: print the page alone, never "page ()".

## What does deleting a design do?
- One path: `pg_designer_delete_design($style_id, $user, $collab_key)` behind the toolbar and the designs list (`designer/design_delete`). Designers only; refused while another editor tab has the design open.
- Live pages go to the recycle bin; pages already there stay. Folders using the design as default and pages using it as mobile style are set to 0 (`get_style()` then asks the parent folder). Once the bin can hold styles (`pg_recycle_style_ready()`) the design goes there with its pages and comes back with them; before that the style row is deleted.
- It never touches `shared_components`: leftovers are cleared from the panel above.

Related: docs/memory/designer/designer-home-screen.md, docs/memory/designer/shared-component-model.md
