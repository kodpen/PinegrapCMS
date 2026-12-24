---
name: not-installed-opens-installer
description: A folder without an installation (#19261) sends a page visit to install/ with a 302; which requests keep an error status, and the page the router and the panel share
module: not_installed
---

## What does an address answer before the software is installed?
- A page visit (`/`, `/pinegrap/`, a deep address, a panel screen; GET or HEAD) gets a 302 to `<path>/<software folder>/install/` with `Cache-Control: no-store`, from `router.php` and `init.php` alike (`pg_not_installed_stop()`, `includes/fn/not_installed.php`). Before, the router drew a 500 error page and the panel printed one bare English sentence.
- Everything else keeps an error status and is never redirected: a file address (`/favicon.ico`, `/robots.txt`), a dotted path (`/.well-known/…`), a script's fetch, a job opened by its address: 500, one line of text. A page asked for with another method (a posted form): the error page, 500. The Site API and MCP: 503 `not_installed`, JSON; a panel fetch: 500, JSON. A job from the command line writes its line to standard error and ends with exit status 1.

## When is a folder "not installed"?
- `DB_HOST` is not defined and the text of `data/config.php` neither holds `DB_` nor includes another file (`pg_not_installed_config_shipped()`). A config that names a database, in part or in a comment too, never leads to a redirect: it gets the error page with the installer's link. A wrong password, a server that is down and an empty database keep their own answers.
- A missing `config.php` is written as shipped first, as before, so the visit goes to the installer. One PHP cannot read ends the request in PHP itself (500), before the check; an emptied one gets the error page, as a full disk leaves a site's own file so.

## What if install/ was removed?
- Without `install/index.php` there is no redirect and no installer link, only the error page (500), so nothing can loop.

## How is the address of the installer built?
- From `SCRIPT_NAME` and the folder's name on disk, so a sub-directory and a renamed software folder work without a database. `Location` is a path without scheme or host: behind a proxy that ends TLS the browser keeps the scheme it used.

## What does the error page look like, and in which language?
- `pg_error_page_html()` draws it for `router_output_error()` and for `init.php`. Language without a database: the config file's, else the browser's (`pg_software_language_without_database()`).
- It no longer asks for `assets/images/backgrounds/image8.jpg`, which the package does not hold; the plain dark ground behind it stays.

Related: docs/memory/platform/router-no-functions-php.md, docs/memory/platform/install-overview.md
