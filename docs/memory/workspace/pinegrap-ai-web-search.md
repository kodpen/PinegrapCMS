---
name: pinegrap-ai-web-search
description: Pinegrap AI's tools search_web and read_web_page: the switch "Web search" and searches_daily, what leaves the site, which address is read, refusals, a flow job's search
---

## Where is it?
- `includes/workspace/ai_web_search.php` (prefix `ws_ai_web_`); test `tests/workspace_ai_web_search_test.php`. The gateway's side: `pinegrap-ai-gateway-search.md`. PR #23687.

## When are the tools offered?
- `ws_ai_web_offered()`: the kept licence answer carries `searches_daily` above 0 and the site switch "Web search" is on. Otherwise neither tool is given to the model, and a call by name is refused.
- The switch stands in Pinegrap AI's drawer (Site Settings > Assistants and agents), drawn only where `searches_daily` is above 0. It is the settings text `ws_ai_web_search`: `off`, or nothing for on. A change writes a Site Log line. A form without the switch (no `ws_ai_web_search_shown`) changes nothing.
- Pinegrap AI alone has them (`ws_ai_web_own()`): Claude and the model assistants search with their own service's tools, so the parity list leaves the two out for Claude.

## What leaves the site?
- `POST /v1/search` with `query` alone, one line, 200 characters at most; a longer one is refused on the site. The tool's text forbids a person's name, address or number in it.

## Which results and pages are used?
- 10 results a search; one without an https address on the usual port, or with neither title nor snippet, is dropped.
- `read_web_page` reads only an address a search of the same request found, or one the person wrote in the talk. An address the model put together is refused (`not_listed`): it could carry what the model has read out of the site.
- The page is asked by the site itself through `ws_assist_outside_fetch()`: public hosts only, text types, 64 KB; a redirect may go to another public host, never down to http.
- Limits a request: 8 searches, 8 pages. The page count is shared with a job's `read_outside_source`.

## What is said when no search is made?
- Day or month used up, search off at the gateway, licence not covering it: one sentence in the person's language, kept in the request's state (`web_shut`), so the gateway is not asked again in that request. `search_unavailable` and no answer: "Web search does not answer right now", and a new try is allowed.
- `search_off` is never told as a licence fault.

## Does a flow box search?
- "Complete with an assistant" with Pinegrap AI shows "Web search" among "Sources it may look at"; with it on, `ws_ai_web_job_may()` gives the job both tools. The job reads only pages it found; the box's own addresses have `read_outside_source`.
- The log's line is `source_read` with source `search` (the words) or `web` (the address). The job record draws a search as "Searched the web · <words>", "The web was not searched · <words>" when none was made: `workspace-flows-assist-outside-record.md`.
- A Site keeper duty that reads apart (news, blog: `ws_keeper_duty_reads_apart()`) never gets them: it writes from checked facts, not from a stranger's text.

## How are the outside words marked?
- Neither tool stands in `ws_outside_words_inside()`, so `ws_outside_words_tool()` marks a run that called one, as with every reading from outside; what follows is in `site-keeper-after-web-reads.md`. The words reach the model through `pg_ai_data_block()` as data.

## What does the person see?
- The work's list: "Searched the web: <words>", "Read the web page <address>", "Could not read the web page <address>".
