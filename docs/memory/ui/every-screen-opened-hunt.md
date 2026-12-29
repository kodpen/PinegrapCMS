---
name: every-screen-opened-hunt
description: How a program opens every panel screen, Workspace view and site page once and reads the PHP, database and console logs (walk of 2026-12-29); what it mended, what is no fault
---

## How is every screen opened once?
- Two sandboxes (`tools/setup_sandbox.sh`): one filled with a shop, ERP and Workspace, one with nothing in it (a second worktree and database). MariaDB's `sql_errlog` plugin writes every failed statement: a failed query is silent in PHP. `data/temp/php_errors.log` holds the PHP side. Plant one fault of each kind first and see both logs take it.
- The addresses are the files at the root of `pinegrap/` (323 open without an id), the links the lists print (real ids), and each `$_GET` name the files read, with a missing, odd and array value.
- Two walkers, GET only. Playwright opens a page, reads the console, failed requests and text, then presses what opens a menu, tab or drawer. A quick one (the signed-in request context, no drawing) takes 323 screens in about 15 seconds: roles, switches and languages go through it.
- The Workspace asks for its data by POST: let the reading actions of `api.php` through and answer the writing ones yourself.
- Read the text for "undefined", "NaN", "Array", `{var:1}`, 1970, and see that `</html>` is there.
- Count the pages that ended on the sign-in screen: a run signed out by a switch (the device limit) looks clean and proves nothing.
- At most two browsers at once on four cores.

## What was opened on 2026-12-29?
- Administrator, in the browser: 632 addresses on the empty site, 1370 on the full one, 322 screens of each again with the toggles pressed; 375 records with everything on them pressed; 15 Workspace views, 462 controls.
- 514 records, thin and full; 268 ids that do not exist; 474 odd or array parameters.
- Site pages: 551 as a visitor, 405 as a customer.
- Manager 323, designer 837, a user with no right and with each right alone 323, five mixes of rights 837.
- Eight switches off on the empty site, 16 on the full one (323 screens and 405 site pages each), and 48 that are off by default switched on together.
- German: 323 screens on both sites.

## What did it mend? (#23487)
- A state whose country was deleted was read into the address forms: an entry with an empty name and a deprecation line on checkout, sign-up and My Account. `pg_state_rows()` joins the country now.
- The search's scope in a direct message read "Only in #" ([[workspace-search-hunt]]).

## What looks like a fault and is none?
- The SQL log's 1193 lines (`information_schema_stats_expiry`, `transaction_isolation`): a MySQL variable MariaDB lacks; the code asks and goes on. 1062 under `INSERT IGNORE` too.
- `product_builder.php`, `seo.php` and other files that are only included answer an empty page.
- `software is not defined` in a campaign's preview: a mail carries no scripts.
- `add_order.php` prints its scripts after `</html>`: browsers run them.
- An outsider's page in another language than the panel: the site's source language ([[guest-page-language]]).
- `{{seller.vkn}}`, `{z}/{x}/{y}`, `0000-00-00` in the ERP settings, the map setting and the API page are words of the help.

## What was left?
- 25 texts are not in the German pack: they come with the top-up at the version cut ([[version-cut-language-packs]]).
- Slowest under load: `api_docs.php` (6 to 14 s), `view_orders.php` (9 s), a style's change to the designer (7 s). Measured with two walkers running, so not a finding.
- Not opened: what needs an outside service's answer, and whatever only a POST reaches.

Related: [[panel-smoke-check]], [[site-smoke-check]], [[bug-hunt]]
