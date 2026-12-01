---
name: designer-start-place-form
description: The start value place=form of the design chooser's link: the editor's new page tab starts with a Custom Form widget placed (the Forms screen's New form)
---

## What does `place=form` do?
- The design chooser (`pg_designer_target_modal()`, `pgDesignTarget.open({ mode: 'add', place: 'form' })` or a `data-place="form"` button) adds `&place=form` to `edit_system_style.php?id=…&new_page=1` and to `add_system_style.php` for a new design.
- `pg_designer_start_action()` reads it with `pg_designer_start_place($_GET)` (only the value `form`) and returns it as `place` on the kinds `new_page` and `folder`; a new design with `place` and no folder still gets a `folder` action (folder 0).
- The editor's `_pgStartAction()` removes `place` from the address with the other start parameters, then `_pgStartPlaceForm()` places a Custom Form widget on the new page tab as a double-click on the palette item does (`_sdInsertSpot()`, `_createSystemWidgetNode()`): the widget row is made, its notification address seeded (`custom-form-settings-shortcut.md`).
- Only for a design-level operator (`pg_designer_is_full()`) who may edit (`_collab.mayEdit`); nothing for a content-level one.
- The chooser's title and intro read "New form" and "Choose the design the form's page joins…" while `place` is `form`.

## Why?
- The Forms screen had no way to start a new form (plan create-screens-first-use, FD1); its "New form" opens this (`ui/forms-screen-create-menu.md`).

Related: docs/memory/ui/forms-screen-create-menu.md, docs/memory/designer/custom-form-settings-shortcut.md
