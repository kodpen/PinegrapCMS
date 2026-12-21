---
name: assistant-site-add
description: The Studio Assistant adds what the site lacks (SC8a, SC8b): add_site_part, add_folder, add_form, add_page, add_capability; checks, card, the Studio opening them at Apply as draft tabs
module: designer_ai_site
---

## What do the five operations add?
- `add_site_part` `{parts}`: parts of the site kit (`pg_site_kit_parts()`: account, inbox, staff, blog, shop, search, error); the parts they need come along (`pg_site_kit_resolve_parts()`).
- `add_folder` `{name, access}`: a folder under the site's root. `access` is public (everyone), registration (members) or private (staff); default public.
- `add_form` `{title, address, access, fields, submit, confirmation}`: a page with a `custom_form` widget, one control a field (text, email, tel, number, date, url, textarea, select with 2-20 options, checkbox), at most 20 fields; each answer is kept under a name made of its label, once.
- `add_page` `{type, title, address, access}`: `standard` is a plain page with its title; another type is one non-e-mail page of the kit alone with its widgets (`pg_design_ai_site_page_types()`). Only a standard page takes `access`.
- `add_capability` `{capability}` (SC8b): what a site does beyond its pages, such as a forum or booking: `assistant-add-capability.md`.
- An address is folded from what was given or the title (`pg_design_ai_site_address()`); a taken name moves on at the first save.

## What is refused?
- The shop and a shop page while ECOMMERCE is off, with "Settings, Commerce" in the refusal; an unknown part, type, access or field kind; a folder name with a slash or quote; a form without title or fields; any of them on a shared component.

## How is it applied?
- The page is left as it is: `pg_design_ai_site_op()` answers `site` (the card) and `places`, `{kind: 'site', add}` each, in order. Only the Studio applies it (`pg_design_ai_place_in_studio()`); Apply all, the Workspace and the API say "This change adds pages, forms or folders to the site: open the page in the Page Design Studio and apply it there.".
- `aiBridge().place()` hands the places to `_sdAiSiteAll()` (`style_designer.src.js`): one `designer/ai_site_add` request each, in order, then `_pgTemplateApply(res, {kit: true, frame})` as the "Describe it" run adds its kit. Each page is framed in the shared components the open page starts and ends with; an e-mail page keeps its mail frame.
- `pg_design_ai_site_prepare()` checks the add again (the browser's copy is not trusted), cuts the template (`pg_design_ai_site_template()`, pure, from hello-pinegrap with `pg_site_kit_template()`) and opens it with `pg_design_template_prepare_from()`. A full designer only.
- The kit's folders the site has (site › public, registration, private) are taken again, a setting naming one (`{{folder:key}}`, where a form saves) given its id; else they are made. A folder alone opens with no page and joins the page settings' folder list.
- Nothing the design has open or the site has saved is added again: `assistant-add-capability.md`.
- The tabs are drafts; leaving unpublished discards their widget rows. A folder is made on Apply and stays.

## What do the person and the model see?
- Card (`pg_design_ai_site_present()`): "Pages the site needs to work" with the parts and the page count, "Folder “…”", "Form “…”" with its fields (a required one marked *), "Page “…”", each with who may open it and "When applied".
- Work list: "Added the pages the site needs", "Added a folder", "Added a form", "Added a page". They need no read_page first.
- The instructions' line: a request for what the site lacks is done with these tools, never refused (`pg_design_ai_tools_guide()`).

## What was left out?
- The guide's API sub-topic; the header's login region and cart link (SC3b's); Take back of the tabs (closing one drops it).

## Tests?
- `tests/designer_ai_site_add_test.php`.

Related: docs/memory/designer/assistant-add-capability.md, docs/memory/designer/assistant-page-photo.md, docs/memory/designer/site-kit-run.md, docs/memory/designer/assistant-move-to-variables.md, docs/memory/plans/site-complete-studio.md
