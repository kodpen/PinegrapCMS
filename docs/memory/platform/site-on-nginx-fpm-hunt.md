---
name: site-on-nginx-fpm-hunt
description: The site on nginx with PHP-FPM and on Apache with PHP-FPM, at the root and in a subfolder (2027-01-01, #24237): what was fixed, what read clean, what was left, how to set the servers up again
module: request_scheme
---

## What was fixed (#24237)?
- nginx: every address the router answers lost its query (a picture's `?w=`, `?rss=true`, a record's `?r=`): `try_files` drops it unless the rule names `$is_args$args`. The sample and `docker/nginx.conf` name it; for server blocks with the older rules `router.php` reads it back from the address before the firewall looks (`pg_request_query_dropped()`).
- Apache, any PHP: the dot file rule answered 403 to all of `/.well-known/` while no such folder exists. Block `well-known` opens it again; it must stand below the `hidden` block, as the last section answers.
- Apache with FPM or FastCGI: the `Authorization` header did not reach PHP and a right API key was `credentials_missing`. Block `authorization` (`SetEnvIfNoCase`; `CGIPassAuth` is a 500 where a host allows only FileInfo).
- nginx with the usual `location ~ \.php$`: the API, OAuth, `/mcp.php` and a short link named like a script got a 404. The sample shows the right location in its comments, as it cannot know `fastcgi_pass`; a test keeps it equal to the Docker image's.
- A file over nginx's own limit (1 MB by default) was "The request failed. Please try again." in File Manager, and not accepted in a product's photos: `upload-web-server-limit.md`.
- A crontab line of root, and an installation or upgrade root runs from the command line, left files only root could change: `site-user-root-runs.md`.

## What read clean?
- Against PHP's built-in server: some 75 public addresses (Turkish letters, spaces, plus, trailing slash), 40 webhook and token addresses, the API's verbs and errors, MCP, ranges, WebP by `Accept`, a 300 MB download, 162 panel screens in a subfolder.
- Nothing under `data/` or `includes/`, no `.git`, `.env` or dump, and no PHP behind a picture's address is served or run. `data/.htaccess` is in the 2.2 syntax: an Apache without `mod_access_compat` answers 500 there instead of 403, closed all the same.
- HTTPS ended at a front nginx, the visitor's address, Secure cookies; the page cache (hit in 8 ms) and compression, sent once.
- The installer by the screen, with a design template in a browser and from the command line. Apache holds its progress lines back; the screen reads the progress file, so nothing stands still.
- No request of the product waits for a long poll: the Workspace asks at intervals.

## What was left?
- An address with `%2F` is Apache's own 404 (`AllowEncodedSlashes`, a server setting `.htaccess` cannot change).
- An uploaded `.log`, `.sql`, `.bak`, `.dist` or `.orig` is answered 403 by the rule for leftovers: #24246.
- On a public page a form's file over nginx's limit gets nginx's bare 413 page; no code of ours runs.
- Not tried: LiteSpeed, IIS, PHP-FPM 8.6, Software Update's download, a model call longer than `fastcgi_read_timeout`.

## How are the servers set up again?
- `apt-get install nginx apache2 mariadb-server php8.3-fpm` and the extensions. All in `ip netns add <name>` with the loopback up; the database by its socket.
- One `git archive HEAD index.php pinegrap` and one database a site, owned by `www-data`; the subfolder sites under `<root>/shop`. One FPM pool a site (`pm = static`, 5 children).
- All pools share the master's OPcache: give it 640 MB, or the sites started last compile every request (0.3 s a page instead of 0.03 s).
- Apache: `mpm_event`, `proxy_fcgi`, `AllowOverride All` and the handler alone. Debian's `php8.3-fpm.conf` passes `Authorization` itself and hides that fault.
- `curl` counts as a crawler, which the page cache passes by: send a browser's `User-Agent`.

Related: docs/memory/platform/server-config-web-root-rules.md, docs/memory/platform/docker.md, docs/memory/platform/site-in-subfolder-hunt.md
