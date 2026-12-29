---
name: design-template-replace
description: Publish onto a site that has pages (TF4): when the sheet asks, what "Make this the site's design" does (Recycle Bin, names without -2, home page), "Install beside it"
module: design_template_replace
---

## When does the Publish sheet ask?
- On the first Publish of a design opened from a template (`sdDesign.styleId` 0), for a user who may set the site up (role 0 to 2), when the site has a home page or a page outside the Recycle Bin whose name the template brings too (compared without case). A site with neither is not asked. Owner's answer: `workflow/decisions-made-product-157.md`.
- The ask comes with `designer/template_setup`'s preview (`replace`, `pg_design_template_replace_preview()`), with its words: two Choice cards above the pages, the names of the same name (eight, then "…"), and the home page that stops being one when its name is not among them.
- Nothing is chosen at first: Publish stays off, with "Choose how this design goes on the site.", until a card is picked. Publish also waits until the preview has answered (`PgDesignerPublish.waits()`).

## What does "Make this the site's design" do?
- The save itself does it (`pg_designer_screen_post()`, `template_replace` in its fields), after every check that can refuse and right before the pages are written: each page of the same name goes to the Recycle Bin through `pg_recycle_page()` (restorable; a page it refuses stays, and its tab keeps the numbered name). One Site Log line names them.
- `pg_design_template_replace_plan()`: a tab opened as `<name>-N` gets the template's own name when that is free now; a name the operator typed, a name still taken or one another tab carries stays. The home tab is the page keyed `home`, else the template's first page, as opening chooses it.
- The links follow: the pages of the save in `pg_design_template_replace_name_pages()`, the template's own widget and shared component rows in `pg_design_template_replace_relink_rows()` (only rows whose marker names this template). The answer's `replace` tells the editor, and `PgDesignerPublish.relink()`, the twin of `pg_design_template_relink()`, does the same to what it holds.
- An address below a page follows it too: `/magaza-2/Taki` becomes `/magaza/Taki` (#17753). After the name both twins accept the end of the value, a quote, `?`, `#`, `/` or a backslash, so `/magaza-20` and `/magaza-2-x` stay.
- The home tab is saved as the home page and never as a draft, every other new tab not as the home page (`pg_design_template_replace_home_pages()`, set before the checks read them); `pg_page_home_claim()` takes the flag from the earlier one. `_pgTemplateReplaceApply()` in `style_designer.src.js` gives the tabs the same once the save has answered.

## What does "Install beside it" do?
- What Publish did before: every page stays, the site keeps its home page, a name in use gets "-2" (`_pg_tpl_unique_page_name()` on opening).

## What is left?
- A name held by a file, a folder or a short link is not a page: it is neither asked about nor freed, and its tab keeps "-2".
- The toolbar's main button on a draft tab (every template tab but the home one) saves without the sheet, so it neither sets up nor asks: the pages go beside, as before. The sheet opens from the draft's Publish (`#sd-publish-page`) or from a page on the site.
- The tab knows its template page by `tplKey`, set in `_pgTemplateApply()`; a design reopened after a reload is saved already and is never asked.

## Which test covers it?
- `tests/design_template_replace_test.php`: the names, the clashes and when it asks, the plan (names, home, links), the posted tabs, that no refusal of the save follows the move, the JS relink against the server's and Publish's wait.

Related: docs/memory/designer/design-template-replace-order.md, docs/memory/designer/design-template-features.md, docs/memory/designer/design-template-install-gaps.md, docs/memory/designer/design-templates-rows.md, docs/memory/workflow/decisions-made-product-157.md
