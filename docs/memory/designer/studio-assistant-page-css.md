---
name: studio-assistant-page-css
description: An assistant's change of a page's own CSS: css_add adds rules, css replaces all only with the css_hash of what stands, what counts as read, the card's lost rules, Apply after a change (PR #21686)
module: designer_ai_css
---

## How does an assistant change a page's own CSS?
- It adds rules: the operation `css_add` (`page_css` of the page tools). What stood there stays byte for byte, but for a rule with the same selector in the same @media, which takes the new values; an animation of the same name takes its new steps.
- Where a later rule sets the same property, the changed value goes to the end and leaves the older rule, so the change shows and no value stands twice after ten proposals (`pg_design_ai_css_add()`, pure). The selector's own rule in another @media is left to win there.
- Before, `page_css` replaced the whole block, and a proposal took away CSS nobody had read (PR #21686).

## When may all of it be replaced or removed?
- The operation `css` (`page_css` with `replace` true) carries `css_hash`, the hash of the CSS it was written against. One check, in `pg_design_ai_apply_ops()`, serves every door: the tab, a talk, a channel, a flow's job, the API, MCP, the preview and Apply. Without it: `design_op_invalid`; another hash: `design_page_changed`. An empty CSS needs none.
- The hash is of the page's CSS before the proposal: an operation after a `css` of the same list, or a mend that sends the list again, needs nothing new.
- No other operation takes the CSS block away: its node id is refused in update, replace, remove and move.

## What counts as read?
- Page tools: the first message of a Studio request on a page, a `read_page` answer that gives the CSS whole, or its parts (`rest` "css", then "css:N") from the first to the last (`pg_design_ai_css_read_note()`; state `css_read`, `css_parts`). A start or a size alone does not count, so neither does a channel brief whose CSS is over 1,500 characters; it says it is cut.
- An application: `css_hash` of `GET /design/pages/{id}`, which gives the CSS whole however the HTML is cut. The `hash` of the whole page sent with the proposal does as well. Claude reads `css_hash` in the brief of a Studio request.

## What does the card show?
- `steps.css`: the rules that go, change and are added, by selector (`pg_design_ai_css_diff()`, a selector list counted one by one, at most 100 names kept of each). A replacement that keeps every rule says only what is added.
- The Studio's card (`drawCss()`), the talk's (`pg_design_ai_talk_card()`, its rows fold) and a channel's (`designNode`) draw it; a long list is folded.

## What happens at Apply when the CSS changed meanwhile?
- `css` is refused as stale and the newer CSS stays; `css_add` adds to the CSS of now.
- A proposal kept without `css_hash` is applied to the very page it was made for alone (`base_hash`, `pg_design_ai_ops_kept()`).

## What has no CSS of its own here?
- A shared component (`page_css` is refused for it) and the design: `design_details` writes its name and meta tags, `move_to_variables` adds to its variables. A campaign's body and a common region are record fields, their card shows the value before and after.

## Tests?
- `tests/designer_ai_css_test.php`.

Related: docs/memory/designer/studio-assistant-looks-back.md, docs/memory/designer/designer-assistant-site-component.md, docs/memory/workspace/assistant-asking-cards.md
