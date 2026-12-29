---
name: design-base-version
description: Publish in the Page Design Studio keeps design settings (stylesheets, scripts, fonts, theme) and shared components another window saved meanwhile: the base, what merges, the question (#21263)
module: design_base_version
---

## What was lost before?
- Every Publish of a designer posts the design's settings, touched or not, and the save wrote them as they came. A window opened earlier put its old stylesheets back over ones saved since, without a word; tried with two windows on two pages. A shared component changed in two windows went the same way: the last one won.

## What does a Publish do now?
- A setting the window did not change keeps the stored value, and the window shows it from then on; a line says "The design was changed elsewhere after you opened it. What was changed there stays and is shown here now: …".
- Stylesheets, Scripts and Fonts are compared entry by entry (a file by its fixed role or id, a font by its family): different entries changed on the two sides both stay, a removal too. Nothing is merged inside one file, User Styles included.
- The same setting or entry changed on both sides, both orders changed, or a list whose entries cannot be told apart: nothing is written and the window "The design was changed meanwhile" names them with who saved last. "Replace it with mine", "Use the saved version" (the window's own changes go to History first, "Not saved: …") or Cancel. The same value on both sides is not asked about.
- An answer counts for the version it was given on (`design_seen`); one saved in between is asked about again.

## How is it told what changed?
- The form carries `style_base` (a digest of each stored setting, `pg_design_base_text()`) and `style_was` (the settings changed here, each with its value before). Both are needed; a save without them is written as it comes: a new design, an editor loaded before, the API, templates, the import and the assistant's proposals, which have their own roads into `save_system_style()`.
- The rows the editor adds when a design opens (the framework's, User Styles) are no change: `_pgStyleStart()`.
- The save's answer has `design` (`base`, `values`, `variables`); `_pgStyleAdopt()` takes it in. Undo steps do not bring back an older list. A new setting of the design goes into `pg_design_base_fields()` and `_pgStyleJSON()`.

## And a shared component?
- `prefetch`, `create`, `update` and `content_update` answer `base_hash` (SHA1 of the stored tree); a push sends it back and a component written since is refused with `component_changed`. The window "A shared component was changed meanwhile" asks the same three ways, for the whole component.
- A push that carries the very tree already stored is not refused, whatever its base (`pg_shared_component_tree_same()`, #23060). Making a template the site's design relinks the shared header and footer on the server while the window pushes its own, equally relinked copy: Publish stopped at the question though nobody else had edited anything.
- A page save may write into component trees itself (a form's field ids, a new page's id): its answer `shared_bases` names their new versions, or the window would be refused its own next push. A content editor is answered only for versions the window already held.
- When the stored tree replaces the cached one, undo steps forget the older tree.

## What is not covered?
- `update_config` (a widget's settings, saved as they are changed) has no base and asks nothing: each row changes its own value or entry in what is stored (`widget-settings-two-windows.md`).
- Two saves in the same instant: the check and the write are not one step, as for a page.

Tests: `tests/design_base_version_test.php`.

Related: docs/memory/designer/designer-collab-base-version.md, docs/memory/designer/designer-autosave.md, docs/memory/designer/shared-component-editor-cache.md
