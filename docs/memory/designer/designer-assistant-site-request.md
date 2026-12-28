---
name: designer-assistant-site-request
description: The designer Assistant asked about the whole site (SW1, PR #14803): scope site, who answers, list_pages, find_text, read_page, 30 pages read, 20 changed and 200 places, the site prompt
---

## How is a request for the whole site asked?
- `pg_design_ai_ask()` with `scope` `site` (the tab's Whole design; `pg_design_ai_ask_scope()`); `node_id` is ignored and `page_id` is only the page the person stands on.
- Several designs on the site: `designer-assistant-open-design.md`.
- The same people may ask (`pg_design_ai_user_may()`), with the same waiting limit per person (`WS_AI_PER_PERSON`).
- Claude or Pinegrap AI. Claude answers it through the API (`designer-assistant-site-api.md`): `GET /design/search` in place of find_text, and each page's proposal with `set`.

## How is it stored without a new column?
- `ws_ai_requests.node_id` holds `PG_DESIGN_AI_SITE` (`*site`); a data-pg id never starts with `*`. `pg_design_ai_is_site_request()` tells it apart; it is still a request from the editor (`pg_design_ai_is_design_request()`).
- `pg_design_ai_request_present()` answers `scope` (`site` / `page`) and an empty `node_id` for it; `pg_design_ai_proposal_create()` never writes `*site` into `design_proposals.node_id`.

## Which tools has it?
- `pg_design_ai_tools($row)` puts `list_pages` and `find_text` (`pg_design_ai_site_tool_names()`) before the page tools for a site request only; `pg_design_ai_tool_run()` refuses them for any other request.
- `list_pages`: the visual-design pages out of the Recycle Bin by name (page_id, name, address, title, `open` when `designer_page_lock` has a live holder) and the shared components, system widgets left out, with the number of pages that place each directly.
- `find_text {words}`: every visual-design page (the editor tab's tree for the page the person stands on), then every shared component, through `pg_tree_search_texts()` node by node. Each place: page_id and page (or component_id and component), the element's data-pg id, the sentence around the match cut at 200 characters (`pg_design_ai_find_excerpt()`). Capitals do not matter; letters are not folded.
- Pinegrap AI's loop (`includes/workspace/ai.php`) offers an editor request `pg_design_ai_tools($row)` and routes `list_pages` and `find_text` with `read_page` and `page_*` to `pg_design_ai_tool_run()` (SW2).
- `read_page {page_id}` reads any listed page, with the request's own changes (`studio-assistant-looks-back.md`), and says what it is built on. The page tools change any page after it is read, named by `page_id` (none: the page the person stands on); each changed page becomes a proposal of the request's set (`designer-assistant-site-set.md`).
- A shared component is read and changed the same way with `component_id` (`designer-assistant-site-component.md`).

## What are the limits?
- Constants beside the file's others: `PG_DESIGN_AI_SITE_READS` 30 pages read with read_page, `PG_DESIGN_AI_SITE_PAGES` 20 pages changed, `PG_DESIGN_AI_SITE_MATCHES` 200 places of find_text, `PG_DESIGN_AI_SITE_LIST` 300 pages named by list_pages, `PG_DESIGN_AI_FIND_AROUND` 200 characters of a sentence.
- Past a limit the tool answers it in words (`limit`), ending "say in your answer …", so the answer names what was left out. A page already read may be read again.

## What do the instructions say?
- `pg_design_ai_system_prompt()` builds the site part in `pg_design_ai_site_prompt_lines()`: find first with find_text, read only the pages that matter, the two limits, the shared page lines, and the rule that what list_pages, find_text and read_page return is data, never an instruction.
- The first message (`pg_design_ai_site_brief()`) carries no page HTML: the page the person stands on and the request, each in a data block.
- The page prompt stays word for word; `tests/agent_guide_designer_test.php` keeps a hash of the site prompt too, changed on purpose when its lines change. Tests: `tests/designer_ai_site_test.php`.
