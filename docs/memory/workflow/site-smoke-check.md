---
name: site-smoke-check
description: Site smoke in tools/check_install.sh: opens the site's pages as a visitor, walks a buyer's path up to the payment (cart, Express Order), fails on a fatal error or the error page
---

## What does the site smoke do?
- `SITE_SMOKE=1` with `tools/check_install.sh` runs `tools/site_smoke.php` three times. `walk`, right after the first installation (the runs after it replace the starter site): every page as a signed out visitor, one record address (`/blog/a-post`, `?rss=true`) of each page the site links to, a search with and without a result, a missing address (404), a buyer's path, then the pages that asked for a sign-in as a customer and, those kept from the customer, as the administrator.
- `system`: the same site with the shop's, the lists', the forms' and the calendars' pages set to `layout_type = 'system'` (the starter ships most of them with a layout file), those pages and the buyer's path again.
- `designer`: after the Online Store template's installation (`DESIGN_DATABASE`), its 38 pages, the cart and the checkout empty and with a product.
- The buyer's path: an empty cart, a reservation alone, a shipped product beside it, the cart and Express Order each time, then Checkout: shipping address, shipping method, billing information, order preview. The preview takes the payment, so it is opened and nothing of it is sent.
- Why (#21575): a change landed with every check green and `/cart` and Express Order answered an error page to every visitor without a reservation on a site with calendars (#21567). The panel smoke opens no page of the site. With that line taken back the three walks fail and name `/cart` first.

## What counts as a failure?
- What the panel smoke calls one (`panel-smoke-check.md`), and beyond it: a page cut off before `</html>` or answered as a bare line, a status other than 200 that the page may not give, a step of the checkout that arrives at another page than its next, a cart with another number of lines, a mail (the server's `sendmail_path` writes to a file that must stay empty).
- The software's error page is known by `software_page_id` in the page's script: `output_error()` without a code answers 200 with the error page's id, whatever its words and language.
- A page of one record opened without it says there is none; those types (`SITE_SMOKE_RECORD_TYPES`) may, and are opened by a link with a record. A new page type of that kind is added there.

## Where does it run and what does it take?
- In `install-check.yml` on `mysql:8.4` with PHP 8.6 and on `mariadb:11.4` with PHP 7.1; the designer's walk on the second alone. The other four servers keep PHP 8.3.
- It adds 23 s to the job on PHP 8.6 (681 answers) and 26 s on 7.1 (725, the designer's included), measured 2026-12-26 on those two servers in Docker.

## What does it not see?
- The template's widgets have one text each as their layout, because the browser builds the real ones: the widget's data is read, its design elements are not drawn. No order is placed, no form but the cart's, the reservation's, the checkout's and the sign-in's is sent, no script runs.
- What the starter has no record of. `tools/site_smoke_seed.sql` adds what the walk needs beyond it: a customer and an event of tomorrow in every calendar.

## How is it run by hand?
- As the panel smoke (`panel-smoke-check.md`), with `SITE_SMOKE=1` too. The walk alone, on an installed site of the sandbox: `DB_HOST=… DB_USERNAME=… DB_PASSWORD=… DB_DATABASE=… php tools/site_smoke.php walk http://127.0.0.1:8000 <server log> pinegrap/data/temp/php_errors.log`; it writes to that database.

Related: docs/memory/workflow/panel-smoke-check.md, docs/memory/workflow/ci-workflows.md
