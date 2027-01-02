---
name: site-on-litespeed-hunt
description: The site on OpenLiteSpeed with lsphp 8.5 and 7.4, at the root and in a subfolder (2027-01-01, #24262): what was fixed, what read clean, what was left, how the server is set up again
module: ini_set
---

## Which LiteSpeed is it about?
- Walked on OpenLiteSpeed 1.9.6. Shared hosts run LiteSpeed Enterprise, which could not be tried: what is said of it below is read in its documentation.
- Both say `SERVER_SOFTWARE` = `LiteSpeed`; `LSWS_EDITION` names OpenLiteSpeed.

## What was fixed (#24262)?
- The visitor waited for the work after the answer; a crontab line with `lsphp` ran no scheduled job: `answer-first-lsphp.md`. Both in 2026.4.10 as well.
- Every PHP answer also tells the server's own cache not to store it: `page-cache-litespeed.md`.

## What read clean?
- The installer's screen at the root, in a subfolder and on PHP 7.4 (12 s, progress shown as it goes); "LiteSpeed" named rightly.
- Against PHP's built-in server: some 100 addresses (Turkish letters, spaces, plus, trailing slash, `/.well-known/`, `?w=`, `?rss=true`, WebP by `Accept`), the API with Basic credentials and its verbs and errors, MCP, 217 panel screens.
- `Authorization` reaches PHP without our rule. `X-Forwarded-For` is believed from 127.0.0.1 alone.
- The page cache (hit in 3 ms), compression sent once, a 300 MB download (0.5 s), ranges and 416.
- `ignore_user_abort()` works, and a script goes on after the browser left (OpenLiteSpeed).
- A body over the server's limit (`maxReqBodySize`) is its own 413 page, as on nginx (#24237).
- Jobs by command line leave files of the user that runs them.
- The update from 2026.4.10 to 2026.11.0, by the panel and by hand, with the server's own cache on (2027-01-02): nothing old was served, no page broke; contact form, cart, member and panel sign-in, checkout to the receipt and the panel's screens were right.

## What was left?
- Enterprise ends PHP when the browser leaves and does not know `ignore_user_abort()` (read): the `noabort` rule of `server-config-litespeed.md`.
- `/.well-known/acme-challenge/` is answered by OpenLiteSpeed itself; an address with `%00`, `%0a` or a broken `%` is its own 400.
- With several server workers and as few PHP children, requests stall ("possible dead lock" in its log): children must be at least workers x `maxConns`, a server setting.
- Two more points: told off GitHub.
- Not tried: Enterprise, HTTP/3, a real payment gateway, an update from a version before 2026.4.10, a backup under a time limit, OAuth's sign-in.

## How is the server set up again?
- Repository `rpms.litespeedtech.com/debian` (`noble main`) with its two keys; `openlitespeed`, `lsphp85` and `-mysql -curl -intl -imagick`. OPcache is built in.
- PHP 7.4 is only in `jammy`: unpack its packages and the jammy libraries they name into `/usr/local/lsws/lsphp74`, start it through a script that sets `LD_LIBRARY_PATH`.
- A `policy-rc.d` that answers 101 before the install, all in `ip netns add <name>` with the loopback up; the database by its socket.
- `httpd_config.conf`: `httpdWorkers 1`, one `extProcessor` a PHP (`type lsapi`, `PHP_LSAPI_CHILDREN=10`), a `virtualHost` and a `listener` a site; in the site's `vhconf.conf` `rewrite { enable 1  autoLoadHtaccess 1 }`. Files owned by `nobody`.
- Restart (`lswsctrl restart`) after every change of its settings. The cache for all sites: `enableCache 1` in `module cache`.

Related: docs/memory/platform/server-config-web-root-rules.md, docs/memory/platform/host-403-after-burst.md, docs/memory/platform/answer-first-lsphp.md
