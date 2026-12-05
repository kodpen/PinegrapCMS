---
name: bug-hunt-areas-link-resolver
description: The bug hunt of the link resolver (2026-12-04, area 88): the four faults fixed in #13373, the two bug issues opened, what was read clean
---

## Which area was hunted?
- Area 88: `includes/fn/link_resolve.php` (not the `pg_seo_*` helpers) and its twin `assets/js/pg_link_resolve.js`, read against `router.php`'s dispatch order. Tests: `tests/link_resolve_test.php`, `tests/link_resolve_js_test.php`.

## What did the hunt's PR (#13373) fix?
- `whatsapp:`, `skype:`, `geo:` and other schemes were read as site names and reported broken; now class `scheme`.
- An old address a short link stores (`/blog/post/`, `/Old%20Page`) was broken; now found in the stored form.
- `/pages/about`, `/files/logo.png` were broken; the router sends them on, the resolver now does too.
- The bare `/pinegrap` was broken; now `backend`.
- Details: `platform/link-resolve-router-forms.md`.

## What became a bug issue?
- #13374: the SEO pass reported `/en/about` (a language directory) as broken; fixed in `pg_seo_resolve_link()` (`platform/link-resolve-router-forms.md`).
- #13376: the prototype viewer draws the new class `scheme` as broken (`includes/fn/prototype.php`).

## What was read clean?
- The site path test: `PATH` always ends in a slash (`router.php:221`), so `/cmsfoo` is never read as inside `/cms/`; a relative href joins cleanly.
- `index.php` compared with case, as the router does; the backend directory compared with case, as a case-sensitive file system serves it.
- Another host, `www.` or a trailing dot: class `host`, never broken, so no false alarm.
- Letter case of names, the folded index, form record addresses, the system-layout catalog branch, lookup names and the parity test.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/platform/link-resolve-js-twin.md
