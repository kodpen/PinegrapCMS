---
name: site-run-held-pages
description: A site built from a description in a design that has pages (#17506): how a kit page or a capability it has already is told, not made twice and linked to, and what its header keeps
module: site_held
---

## Which run is this for?
- The Assistant tab's "Build the site from a description" (`site-run-from-assistant.md`). The New design window's run names no tabs, so nothing here touches it.

## How is a page the design has told?
- `pg_site_held()` (`includes/fn/site_held.php`, pure): by the widgets its pages place. A widget's `template_origin` (`<template>/<widget>`) names the page of that template it stands on; those inside a shared component count too, so a plan page standing for the shop of an earlier run is the shop.
- Another template's page counts for the account, the shop, search and the error page. The inbox, the staff area and the blog share their forms, so theirs count only from the kit's template (hello-pinegrap).
- A widget placed by hand, or one whose template tells no such page (made from a design of the site, whose page keys are its pages' names, or deleted since), counts by its kind (`pg_site_held_kinds()`: Login is the sign-in page), only on the page itself.
- A saved page's layout is read as the editor reads it: its own, else its design's (`pg_page_tree_sql_expr()`).
- A saved page of no widget (the staff area) by the settings that name it; an unsaved tab by its template key (`tplKey`).
- Only the open design's pages: a page of another design is not its own.

## What happens to a kit page it has?
- The run's kit request names the design's tabs (`kit.tabs`, `tabRows()` in `style_designer_siterun.js`): a saved page by its id, read by the server; an unsaved one with its widgets' origins.
- `pg_site_kit_held()` in `pg_site_kit_prepare()` takes the page and its widgets out; links take its name (`page_links`), settings its tab (`tab_links`, `tab:p<id>` becomes the id at Save).
- A kit page a plan page stands for stays the plan page's: the plan's own pages are always made.
- The parts of an unsaved tab stay in the answer's `kit_parts`, or Publish would no longer switch on what it needs.

## What happens to a capability it has?
- Left out of the plan before the first page (`beside()`): the saved ones from the plan's answer (`plan.run.held`), the unsaved by their tabs. `plan.there` keeps its page.
- The new header's and footer's menu leads to it; a plan page about it keeps drawn cards, and its sample buttons lead there. The last line does not count it as made or missed.

## What else does the run mind there?
- An address an unsaved tab has gets -2 (`apart()`); the server knows the saved names only.
- The design's own header is used when it has one (`_sdSketchDesignShared()`): its menu is not changed, and the sign-in region and the cart link are added only when it holds none of that kind (`headerPlace()`).

## Tests?
- `tests/site_held_test.php`. Sandbox at 1440 and 390 px, the model's answers stood in by a script: an empty design got 4 pages, 25 of the kit and 6 of booking; one with sign-in, account and cart 22 of the kit, its settings naming the three; one with all of them only the 4.

Related: docs/memory/designer/site-run-from-assistant.md, docs/memory/designer/site-kit-run.md, docs/memory/designer/assistant-add-capability.md
