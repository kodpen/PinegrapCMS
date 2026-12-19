---
name: studio-assistant-check
description: The server's check after every Assistant proposal (SA7): links, files, bound data, unfinished components; only new problems; answered once, then the card's line
module: designer_ai_check
---

## What does the check read?
- `pg_design_ai_check($before, $after)` in `pg_design_ai_proposal_create()`: both trees walked (`pg_design_ai_check_collect()`), the names their links and files reach looked up once (`pg_link_maps_for_items()`, resolved like the router: `pg_link_parse()`, `pg_link_resolve_site_item()`), pages bound by id and placed shared components read. Kept in the proposal's `steps.check`.
- Links: an empty or `#` address, `#name` with no element id `name` (`#top`, `#main`, `#content` pass), an address of this site that reaches nothing. Another host, mailto and tel are not followed: no HTTP. A Bootstrap toggle and a bound href are no address.
- An address is answered as a visitor meets it (`pg_link_seo_verdict()`): a page in the Recycle Bin or an archived folder, or a file in the Recycle Bin, leads nowhere; a name a short link pattern (`old-blog/*`, `pg_design_ai_check_patterns()`) redirects, and a form record under a form list view page (`maps.form_names`), are reached (#16974).
- Element ids a `#name` reaches: a node's `id` prop or attribute, an `id` in a text's markup or an old `<a name>`, and the ids inside a placed shared component. In a text, `<a id>` or `<a name>` with no href is no link; `data-href` is no address (#16974).
- Files: a picture (content image, `<img>`) with no src or a src of this site that is no file; `url()` in the page CSS block (`_aiCss`).
- Bound data: a link kept by page id (`__page_link`) naming a page that is gone, in the Recycle Bin or in an archived folder.
- Components left unfinished: a `shared_ref` whose component is gone, a place with values no open field takes (`pg_co_leftovers()`), sample text ("lorem ipsum", "dolor sit amet") in a node's text, label, alt, placeholder or title. The inside of a `shared_ref` or an island is not read.

## Is a page's old problem held against a proposal?
- No: `pg_design_ai_check_new()` keeps only problems the page after has more of than before, by kind, code and value (the element may move). At most 12 kept (`PG_DESIGN_AI_CHECK_KEPT`), the rest counted in `more`.

## How does the assistant answer it once?
- Pinegrap AI: `ws_ai_finish_answer()` runs `pg_design_ai_check_left()` on the conversation's pages (not on a shared component) after the classes check; with problems the answer goes back once ("The server checked the page as the proposal leaves it and found: …"), `state.check_nudged` set. The model fixes what should be fixed or answers again; what stays is the card's line.
- Claude and apps over the API: the proposal they create answers `check` (`tone`, `line`, `problems`, null on a proposal made before SA7); they may make a new proposal.

## What does the card show (board B3)?
- `pg_design_ai_proposal_present()` gives `check` (`pg_design_ai_check_present()`): green "Checked on the page · 12 links, 3 files, no problems" (`bi-check2-circle`), or amber "Checked on the page · 2 things to look at" with one line a problem under it ("The link “/prices” leads to no page"). `drawCheck()` in `designer_ai.js`, above the foot, in a page's card and in a set's card; CSS `.sd-ai-check`.
- A set's page card has Apply quiet (`sd-ai-btn-ghost`): its head's Apply all is the one filled button (drawing: one filled button at a time).
- The browser check's line sits under it (`studio-assistant-browser-check.md`, SA8).

## Where are the tests?
- `tests/designer_ai_check_test.php`: collect, verdicts, only new problems, the line, what the model reads.

Related: docs/memory/designer/studio-assistant-details.md, docs/memory/designer/studio-assistant-drawing.md, docs/memory/designer/page-link-by-id.md, docs/memory/designer/component-overrides-model.md
