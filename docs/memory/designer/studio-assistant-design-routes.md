---
name: studio-assistant-design-routes
description: The check of the Site API design routes against the Studio assistant's tools (PP4e): which tool or change kind covers each route, which are no tool on purpose, what is still owed
---

## How does the Studio assistant write?
- No tool writes; each call adds a proposal a person applies in the Studio (`studio-assistant-overview.md`). Its change tools are the ops of `design.proposals.create`: page_set, page_replace, page_insert, page_remove, page_css, page_rewrite (op page), replace_text_many (op replace_text).
- Tool lists: `pg_design_ai_tools()` (includes/designer_ai.php), the site tools list_pages and find_text, read_recipe (designer_ai_recipe.php), add_site_part/add_folder/add_form/add_page/add_capability (designer_ai_site.php), place_photo/draw_illustration (designer_ai_photo.php), console_read/console_run, draw_picture, find_photos.

## Which routes have a tool?
- design.pages.get: read_page. design.pages.list: list_pages. design.search: find_text. design.pages.create: add_page (and add_form, add_site_part). design.proposals.create: the change tools above; its `look`, `warnings` and `replaces`: check_design (`studio-assistant-looks-back.md`).

## Which routes are no tool on purpose?
- design.proposals.apply: the assistant never applies its own proposals; a person does.
- design.prototype_links.* (`'mcp' => false`): Claude's MCP has no tool for them either.
- design.proposals.list / get: the assistant only makes proposals; the Assistant tab shows them.

## Which routes does Pinegrap AI propose as cards in a talk?
- design.pages.update, design.revisions.restore, design.bundles.publish, design.ads.*, design.ad_regions.*, design.auto_dialogs.*, design.common_regions.*: change kinds, `workspace/pinegrap-ai-design-writes.md`. Their reads, design.designs.list, design.prototype_comments.list and design.prototype_verdicts.list are `search_records` / `read_record` kinds there.

## What is still owed?
- design.bundles.pages.add / delete and design.bundles.take_back: no kind yet. The register (`ws_ai_parity_writes()`) marks them owed; design.prototype_links.create / revoke are left out there by `api/api-mcp-no-tool-routes.md`.

## Which tools have no route?
- find_components, place_component, find_collections, bind_list, move_to_variables, page_details, design_details, read_recipe, add_folder, add_form, add_site_part, console_read, console_run, draw_picture.

Related: designer-assistant-site-api.md, studio-assistant-overview.md, workspace/pinegrap-ai-design-writes.md, docs/memory/plans/pinegrap-ai-claude-parity.md
