---
name: server-config-litespeed
description: The two rules of .htaccess for LiteSpeed (#24268, #24287): leftover files as a RewriteRule, and noabort for the scripts that go on when the browser leaves; what OpenLiteSpeed follows
---

## What does OpenLiteSpeed follow of .htaccess?
- The rewrite rules alone (1.9.6, tried): `<FilesMatch>`, `Header`, `Expires` and the rest are passed by ("Invalid rewrite directive" in its log). A line inside `<IfModule LiteSpeed>` is followed.
- It reads the file when it is started: `server-rules-asked-of-the-server.md`.

## Which two rules are for it?
- `leftovers`: the files of the `hidden` block once more as a RewriteRule, from `pg_server_config_refused_extensions()`. Required on OpenLiteSpeed, recommended on Enterprise.
- `long-scripts`: `[E=noabort:1,E=noconntimeout:1]` for the scripts of `pg_server_config_long_scripts()`. Enterprise ends PHP when the browser leaves and `ignore_user_abort()` does not stop it (read in its documentation, not tried). OpenLiteSpeed sets the variable and works as before.
- `'only' => 'litespeed'`: a new file always has both, but an Apache site is not told that they are missing and "Fix" does not add them there.

## When does the list of scripts change?
- A script that starts to call `pg_ignore_user_abort()` is added to it; a file under `includes/` that calls it is named in `tests/server_config_long_scripts_test.php` with the scripts that bring it. The test fails until it is done.
- The block is detected by its whole rule, so a longer list is offered to sites that have the older one.
- `router.php` and `get_file.php` stay out: LiteSpeed's documentation warns against the rule for every request. Work after `pg_finish_request()` needs none.

Related: docs/memory/platform/server-config-web-root-rules.md, docs/memory/platform/disable-functions-rule.md, docs/memory/platform/site-on-litespeed-hunt.md
