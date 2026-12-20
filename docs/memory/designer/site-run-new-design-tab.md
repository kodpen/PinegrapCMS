---
name: site-run-new-design-tab
description: A "Describe it" site in the New design window: the blank start tab gives way to the plan's pages, their order, and the design named after the brief (#17154)
module: output
---

## What happens to the new design's blank tab?
- The build host's `addPage` (`_sdSketchBuildHost()`, `style_designer.src.js`), in a design opened with `site_run` (`?start=describe`): the untouched blank start tab (no id, no name, empty canvas) is taken out by `_pgDropBlankStartTab()` when the first page is built, and that page's tab opens, as a template's pages replace it.
- Before (#17154) it stayed, and Save failed with "Page name is required." until the person closed it.

## In which order are the built pages?
- In a `site_run` design each built page goes after the last tab, so the tabs follow the plan. Elsewhere ("Build the page" by hand, the Assistant tab's run) a built page still goes after the active tab.

## What is the design called?
- `_sdSiteRunName()`, called by `_sdSiteRun()` before the part `siterun` takes the plan, fills the empty design name (`sd-style-name`, Settings) with the brief's name from `pg_site_plan` (at most 100 characters, `style.style_name`). A name already typed stays.
- Before, the saved design took the active tab's name ("kargo-ve-iade"). A design name already used gets " [n]" on Save (`pg_design_name_variant()`).

## Tests?
- `tests/site_plan_test.php`: `test_site_plan_editor_start_tab_and_name` (the wiring in the source).

Related: docs/memory/designer/site-run.md, docs/memory/designer/site-plan-site-names.md
