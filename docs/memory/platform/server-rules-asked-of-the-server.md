---
name: server-rules-asked-of-the-server
description: System Status asks the web server whether its rules run (run, do not run, could not be asked): when, what each answer means, the installer's last screen (#24287)
module: server_rules_ask
---

## Why is the server asked?
- The file's text says what is written, not what the server follows. OpenLiteSpeed 1.9.6 reads `.htaccess` only when it is started (tried): after an installation or "Fix" the rules stand in the file and do not run. Apache with `AllowOverride None`, nginx without the sample pasted and IIS without URL Rewrite are the same case.

## When is it asked?
- By an administrator's System Status card once it is drawn (`api.php` `server_rules_ask`), by "Fix" and on the installer's last screen. Never on other pages, in a job or for a visitor: there `pg_server_rules_asked()` reads the last answer and asks nothing.
- An answer is good for ten minutes; "they do not run" is asked at every opening. It counts only for the text of the file it was given about, and is part of `pg_server_rules_signature()`, so another answer draws the card again.

## What is asked?
- `pg_server_rules_ask()` (`includes/fn/server_rules_ask.php`) asks the site's stored address for two harmless text files the rules refuse, and for a file of the software anybody may have. The two are made for the question and removed after it, also when it is cut off; a file of that name with other words is left alone.
- No cookie, no credentials, 3 seconds for all of it. The one redirect followed is https on the same host. Plain files need no second PHP worker (tried with one on PHP-FPM and on `lsphp`).

## What does an answer mean?
- They run: the open file came and both others were 403 (on IIS the one in the web root may be 404: read, not tried).
- They do not run: one of the two came with its own words.
- Could not be asked, neither good nor bad (grey, no cost): no answer, a certificate that does not verify, a 401, a redirect to another host (`www` is another), any other number or page for the open file, a web root that cannot be written to. The sentence says why and how to look by hand.
- A 403 alone proves nothing: a bot check or a firewall in front refuses everything. That is why the open file is asked for as well.

## What does the installer's last screen say?
- On OpenLiteSpeed the sentence to restart the server stands above everything until the answer is "they run", also when it could not be asked; on other servers only when a file came. "Check again" asks once more (`includes/install_server_rules.php`), for the browser that holds the key of "Set up your site" alone.
- After "Fix" on OpenLiteSpeed the sentence stands even when the older rules run: the new ones do not yet.

Related: docs/memory/platform/server-config-web-root-rules.md, docs/memory/platform/server-config-litespeed.md, docs/memory/platform/system-status-check-rules.md
