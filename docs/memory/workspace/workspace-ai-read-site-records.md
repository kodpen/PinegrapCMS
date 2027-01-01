---
name: workspace-ai-read-site-records
description: Pinegrap AI's record kinds comment, campaign, return and subscription (agent-reach AR4): scope and panel right of each, the API row rules, a comment answered through the comment change kind
---

## Where are comments, campaigns, returns and subscriptions read? (PR AR4)
- As four record kinds of `search_records` and `read_record`, none with a tag, in `includes/workspace/record_ai_site.php` (prefix `ws_record_site_`). `ws_record_ai_kinds()` adds them to notes and Data rows; `ws_record_ai_search()` / `ws_record_ai_read()` (`record_ai.php`) hand them over with the request.
- Never in a flow's assistant job or to an MCP server's alias (`ws_record_ai_request_reads()`); `ws_ai_readable_types()` is unchanged.

## Who reads which kind?
- Offered while Pinegrap AI's key holds the API routes' scope and the asker holds the panel right behind it (`ws_record_site_right()`, as `api_owner_scopes()` gives the scope): comment `comments:read`, roles 0-2; campaign `campaigns:read`, the e-mail right; return `orders:read`, the store's right; subscription `customers:read`, the contacts and the store right (the same rule as the API's, `api/api-subscriptions-list.md`). Returns and subscriptions only with their tables.
- subscription_address (the entries a subscription can be sent to, by its number): `customers:addresses`, the contacts and the store right; `commerce/subscriptions-address-shop.md`.
- At each call: `api_load_owner()` of the asker, the key's scopes narrowed by `api_effective_scopes()` (`ws_report_ai_scopes()`), the scope and right asked again; a request in a channel closed to Pinegrap AI or the answering model assistant reads none (`ws_report_ai_channel_passes()`).
- Rows through the API's selects and row rules with the asker as owner: a user-role account reaches only the campaigns it made (`api_campaign_owner_filter()`) and its contact groups' subscriptions (`api_subscriptions_where()`); the buyer's name, e-mail and card digits only where the narrowed scopes hold `orders:read`. A form reply is never a comment.

## What does a search answer?
- A query is a status word of the kind (a return's `open` too), a number (the id; for a return or subscription also its order's id) or a word (a comment's name or text, a campaign's subject, a return's notes or tracking number, a subscription's product, or its buyer where shown). Empty: the newest. At most 10 (`WS_RECORD_SITE_MAX`), texts cut at 200 characters.
- `read_record`: a comment with its replies and a question's staff answer (at most 10, oldest first), a campaign with its message as text (4,000 characters, no BCC address) and contact groups, a return as GET /returns/{id}, a subscription as GET /subscriptions/{id}. An order is given as its tag.

## How is a comment answered?
- Through the comment change kind (`assist_upkeep.php`): propose_change type `comment`, action `update`, field `reply` or `published`. The system prompt says so (`ws_ai_site_kinds_line()`), and the changes guide lists the kind. Applied with the applying person's rights (whoever edits the page's folder) and as their words.
- A tagless kind's id is known once read: `ws_ai_seen_record()` notes `comment:ID`, and `ws_ai_propose_change()` checks kind:id when the kind has no tag. Before AR4 a comment or a redirect could never be proposed, in a job too: the job now marks its record in hand the same way.

## What does the model hear?
- A comment's name and words, a return's customer note: a visitor's or customer's, data, never a request; every tool answer goes in through `pg_ai_data_block()`. Nothing is written, moved or sent.

## Tests?
- `tests/workspace_ai_site_records_test.php` (scopes, rights, job and alias, row rules, status words, text, campaign line, comment answer, read only). No run against a database or a model.

Related: workspace-ai-reading-tools.md, workspace-ai-read-notes-rows.md, workspace-flows-assist-upkeep.md
