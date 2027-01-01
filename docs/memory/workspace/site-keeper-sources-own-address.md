---
name: site-keeper-sources-own-address
description: Site keeper: which address may stand under "Sources" of an article - a news item's own, not the feed or list it stood in; what the refusal gives the run, and what the check cannot tell
---

## May an article name the feed or the list as its source?
- Architect (2026-12-31): only for an entry that has no address of its own. An article that named the feed of an entry with its own address waited for a person, as the second check found no fact at that address.
- The one place is the proof check, `ws_keeper_change_unread()` (`site_keeper_proof.php`): such an address is refused as `source`, also beside the entry's own. It holds for articles and pages, not for a task that tells a person of a list.
- An article keeps a list's address that stood in it before.

## How does the check know a list?
- The answer of `read_outside_source` carries the address read (`source`) and those of its facts (`addresses`), both the site's own reading. `ws_keeper_told_addresses()` keeps them with what the run was told: an address read whose facts all have another address is a list.
- An entry without an address has the feed's, a page and a research page their own, so these stand. The rule is the same for the duty that writes from research pages.
- A source read whole (an MCP server, a duty that does not read apart) has no `addresses` and is judged as before.

## What does the refusal say?
- That the list is no source, and the addresses of the facts the run read, as the site read them, never as the model wrote them (`ws_keeper_sources_own()`; at most 50, one over 500 characters left out). The site changes no address by itself.

## And an address the site left out later in the run?
- It is no longer offered or counted as a source (`ws_keeper_told_without()`, from `refused` of the reading answer); read again after that, it stands again. An article must still name a source, also where that one was the only one. Figures already read stay.

## What can it not tell?
- Which entry an article is about: where a run read one entry of a list without its own address, the list's address stands for the others too.

PR #23915. Tests: `tests/site_keeper_sources_own_address_test.php`.
Related: docs/memory/workspace/site-keeper-sources-heading.md, docs/memory/workspace/site-keeper-twins.md, docs/memory/workspace/site-keeper-news-read.md
