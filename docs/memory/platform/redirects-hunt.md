---
name: redirects-hunt
description: Bug hunt of the site's redirects apart from the 404 handler (2026-12-17): language-prefixed short link names and the main-host redirect behind a port-forwarding proxy fixed, what read clean
---

## What was fixed?
- A short link name that started with a language prefix the site serves (`/en/old-post` pasted, an imported WPML post at `/de/beitrag/`, a CSV line) was saved as `en/old-post` and never fired: the router cuts the prefix before the lookup and asks for `old-post`. `pg_short_link_name_from_address()` now drops it (`short-link-names.md`); links saved before keep their name.
- Main-host redirect: a proxy forwarding `Host: example.com:443` (or `:8080`) got a 301 to `example.com` on every request, a loop. A main host without a port now matches the request host on any port (`main-host-redirect.md`).

## What read clean?
- Page rename (`pg_short_link_page_renamed()`): no chain (the link leads to the page), a rename back deletes the page's own link, `taken`/`unchanged`/`draft` skips, every caller passes the old name read before the write.
- Location building (`pg_short_link_location()`): a non-http destination always goes behind the site's own origin and `/`, so `//host`, `/\host`, `@host` and a `$1` capture stay paths; query after the destination's own, before its fragment; tracking `t=` not doubled.
- Loop checks with language prefixes, case, trailing slash; `pg_short_link_not_found()` passes over a pattern that leads back; failed pattern query logged.
- Import redirects: own-address and own-URL skips, base path for record URLs; CSV: BOM, UTF-16, CRLF, Turkish code page.
- Language redirect: prefix matched as a whole segment (`/entry` is not `/en`); its target always carries the prefix, so it cannot leave the host. Router `/pages/` and `/files/` redirects keep the configured host.
- Not read on a sandbox: the proxy loop and the router lookup were read in code and unit tests only.
