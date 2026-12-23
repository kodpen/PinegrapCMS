---
name: language-old-addresses
description: Short links the languages save writes for the old addresses of a language switched off, removed or given another prefix, and how it tells its own
module: short_link_redirects
---

## What happens to /en/… when English is switched off, removed or moved to /eng/?
- The save writes two short links per prefix that is served no more: `en` → `/`, `en/*` → `/$1` with 302 when the language is not served; `en` → `/eng/`, `en/*` → `/eng/$1` with 301 when it has another prefix. A target language made the source language counts as not served.
- Before, every such address answered 404: search results, links in e-mails, saved cart links.
- The site's base path is in the target (`/cms/eng/$1`): a short link's `/x` is read from the host's root.
- `*` covers several segments (`en/a/b`) and the visitor's query string travels on (`pg_short_link_location()`). A pattern is tried only at a 404 of a GET or HEAD.

## Who writes them?
- `pg_short_link_languages_apply()` (`includes/fn/short_link_redirects.php`), called by `includes/settings/languages.save.php` after `pg_tr_prefixes_rewrite()`, with `config.translation_prefixes` read before and after the save. `pg_short_link_languages_plan()` is the pure part.
- The external API and the MCP write no language; a write added there calls the same function.
- Each link passes `pg_short_link_redirect_problem()` with the prefixes served after the save, not `TRANSLATION_PREFIXES`, which holds the old ones until the next request.

## How does the save know its own links?
- By name and target, no column (`pg_short_link_language_own()`): name `<prefix>` or `<prefix>/*`, a permanent link to an address, exactly the target and code above. A link whose target or code staff changed is theirs from then on.
- A hand-made link of exactly that form cannot be told apart; it does the same thing, and the save names it when it removes it.

## What about links written by an earlier save?
- No chain: en → eng → english turns `en` to `/english/`. Switching the language off turns them all to the site itself.
- A prefix served again deletes its own links (one in the recycle bin too), and `pg_tr_name_conflicts()` does not count them against a language or prefix.
- A language served again turns the links named by its code or by the prefix it was saved with. A third, older prefix keeps leading to the site itself: nothing stored says whose it was.

## When is a link not written?
- A page, file or short link holds the name (for `en/*` only a short link can), or the redirect check refuses it. The save warns and names the address; the other link of the pair is still written.
- Before the 11.0.12 columns nothing is written.

Tests: `tests/short_link_languages_test.php`. Related: docs/memory/platform/language-address-prefix.md, docs/memory/platform/short-link-redirects.md
