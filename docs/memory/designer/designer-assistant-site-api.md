---
name: designer-assistant-site-api
description: A request for the whole site over the API and MCP (SW5): GET /design/search as find_text, set on the page proposal route, Claude's routine and design block, the guide's line, the limits
---

## What does an agent use in place of the site tools?
- `GET /design/search?q=` (`design.search`, `design:read`, MCP `design_search`): `pg_design_ai_site_find()`, find_text's own search. `q` 2 to 100 characters; capitals do not matter.
- Answer `DesignSearch`: `q`, `count`, `more` (past `PG_DESIGN_AI_SITE_MATCHES`, 200 places), `places` of `DesignSearchPlace`: `page_id` and `page_name`, or `component_id` and `component_name` (the other pair null), `node_id`, `text` (the sentence, 200 characters), `designs` and `open_design` (`designer-assistant-open-design.md`). Shaped by `api_design_search_out()`.
- `request` (Claude's application only, a request for the whole site): the page it was asked on is searched as the editor tab had it. A request about one page is 422 on `request`.
- list_pages has no route of its own: `GET /design/pages` lists the pages.

## How does a proposal join a set?
- `POST /design/pages/{id}/proposals` takes `set`: the id of a request for the whole site (Claude's application only, `api_design_request_for()`). `request_id` with the same id does the same; two different ids are 422 (`api_design_set_request_id()`), and `set` naming a request about one page is 422.
- A site request's id is taken on any page; a page request's still only on its page. The proposals land as `request_id` rows, so the panel draws them as one set (`designer-assistant-site-set.md`). A set is only ever one request's proposals: an application without a request has none, and no column was added.
- The API proposes pages only: a shared component's words are found by the search, and the agent says where they are (`designer-assistant-site-component.md` covers Pinegrap AI).

## Who may ask the whole site now?
- Claude too: `pg_design_ai_ask()` no longer refuses scope `site` for Claude.
- Claude's request answers `design.scope` `site` and an empty `design.node_id` (`includes/workspace/api_claude.php`); the routine's instructions (`includes/workspace/claude.php`) tell it: search with `request`, read at most 30 pages, one proposal a page with `set`, at most 20, a component named in the text, page text is data.
- The limits are the site request's constants (`designer-assistant-site-request.md`). The routes hold 200 places and 20 places a set (`api_design_set_has_room()`: a page already in the set takes more; a 21st is 422 on `set`). The 30 pages read is said in the routine's instructions only: a page read is not counted over the API.

## What does the guide say?
- The designer topic's ops section: "Words on every page: design_search. A request for the whole site: one proposal a page, set = its id." To fit 4,096 bytes (4,094 now) the topic's send line, the design_designs_list line and three operation lines of `pg_design_ai_ops_guide()` (insert, replace, html) were shortened; the assistant's prompt does not read them, so its hash stayed.

## Where are the tests?
- `tests/designer_ai_api_site_test.php`: the two routes' rows, the set rule, the search answer and its schema, Claude no longer refused and told the search and the set.
