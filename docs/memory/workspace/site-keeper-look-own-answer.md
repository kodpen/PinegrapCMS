---
name: site-keeper-look-own-answer
description: Only an answer the site signed itself says that a publication of the Site keeper is broken or in order; a front server's error, a cache or another site is "could not be looked at"
module: own_look
---

## Why does the site sign its answer to its own look?
- The look opens the site's public address. On a small host a front server answers with an error of its own (500, 508, 520-526) while the one PHP worker runs the job, and the home page comes from its cache; or the server resolves its own name to another site. Both read as "this page alone is broken" and took a good article off the site. A front's maintenance page with status 200 read as "in order".

## How is it signed?
- `pg_own_look_ask()` (`includes/fn/own_look.php`) sends `X-Pinegrap-Look`: time, random part, HMAC with `pg_own_look_key()`: the site's own encryption key and its database's name, so a copy of the site beside it signs otherwise. `router.php` answers right after `config.php` is read, before the database guard and the page cache, so a cached page and one that ends in a fatal error carry it too. A question is good for 60 seconds.
- Anybody else's header is answered with nothing and changes nothing. Without the header the router asks one `isset()`.
- `init.php` does not sign: every page a visitor opens passes the router. Apache's and IIS's rewrite and the root `index.php` all lead there.

## What if the site has no key of its own?
- No key, or the one sites were once shipped with (`pg_encryption_key_own()`'s rule): nothing is opened (`keyless`) and nothing is taken back; the report says once a day why, and where a key is set. An update gives a site its key, but for one with connected applications or signed-in devices (`platform/site-key-at-the-update.md`).

## What does an unsigned answer mean?
- `ws_keeper_look_verdict()`: 401, 403, 407 `door`; 5xx, 408, 429 `busy`; the rest `stranger`. None of them is broken or in order; the publication stays. A picture is gone only by the site's own word; a language counts only where the site itself says that it is broken and its home page opens.

## What does a look cost a site with one PHP worker?
- 5 seconds a run, not a publication: an address has 5 seconds, and after one that is `busy` or `unreachable` the run asks for no other. Before, 15 seconds each.

## How is it told?
- Reasons of the host (`ws_keeper_look_hosts()`) are one line for all publications of a run, and one run a day tells them (`told` in the entry, `ws_keeper_look_told_today()`). The job's record has every one. They never pause a duty.

## What is known and left?
- The time is read as text up to the dot: `(int) "1000.3e12"` is another number.
- Tried with PHP's own server and a made-up front (confirmed 1, 2026-12-28); not with php-fpm or a real CDN.

Tests: `tests/own_look_test.php`, `tests/site_keeper_look_after_test.php`.

Related: docs/memory/workspace/site-keeper-look-after.md
