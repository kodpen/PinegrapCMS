---
name: workspace-flows-assist-outside-address
description: Which web address an assistant job may ask for (ws_assist_outside_asked()): as a person listed it or as a listed source names it, with nothing added by the model
---

## Which address may a job ask for?
- Web, what a job may ask for (`ws_assist_outside_asked()`): an address exactly as a person listed it, or as a listed source names it; nothing the model adds, neither after "?" nor as a path under it. For every job, the keeper's and a flow box's.
- One written as http on a host the list names as https alone is kept and asked as https (`ws_assist_outside_safer()`, #23374); a port of its own is left as it is.
- What a listed source names (`ws_assist_outside_links()`: a page's links, a feed's entries) is kept as marks in the job's config (`outside_named`, 200 at most), only what lies under the list. What a named page names is not kept. A listed page can tell from its own log which of its links was opened: accepted.
- `ws_assist_outside_address_match()` says what lies under the list, for a redirect, a picture and those names: same host and port, the listed path or under it ("/tarife" covers "/tarife/2026", never "/tarifeler"), any query unless the listed address has one (matched whole), http listed may be read over https; a ".." segment (also %2e%2e, "..;", or with "\" or %5c for "/") matches nothing.

## Did a shipped flow rely on the old rule?
- No (looked for 2026-12-28): no template, gallery flow or ready duty comes with a listed address. A box a person set up with a site's root no longer reads a page under it by a guessed address; the page is listed itself, or named by the listed one.

Tests: `tests/site_keeper_article_fields_test.php`, `tests/workspace_flow_assist_outside_test.php`.

Related: docs/memory/workspace/workspace-flows-assist-outside.md
