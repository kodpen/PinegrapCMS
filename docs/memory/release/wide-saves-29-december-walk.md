---
name: wide-saves-29-december-walk
description: The wide changes of 29 December 2026 to how things are saved, tried together before 2026.11.0: what was compared between the old code and the new, what broke, how to repeat it
---

## Did the changes of 29 December to how things are saved break something?
- Two things, one pattern: two saves of the same list at the same moment deleted each other's rows (`id NOT IN (mine)`). The list helper of #23472 left 511 of 600 raced offers without conditions and 577 without products; the firewall's address lists had the same DELETE. Mended in #23516: a save deletes only what was there before its own rows. After it none of 600 was empty, on MariaDB 10.11 and on MySQL 8.0.
- Nothing else that is not meant: see the counts and the meant differences below.

## What was compared?
- The code of 2026-12-28 11:59 UTC beside `development` with the labelled PRs (#23496, #23504 among them), each with its own database, same input; every row of every table before and after a save.
- Panel, about 40 saves in up to three rounds: product (pictures, options, variants, long and emptied values), group, tax zone, offer, form field, list view, arrival date, user rights, contact, menu, page, commerce, firewall, security, languages, department, event, personal plan. Same rows; an unchanged save changes none (a form field's choices get new ids, as before).
- API: 999 requests on 349 write routes with normal, long and text-only values, 990 same, the rest explained.
- By hand: checkout to receipt, a gift card order, an order paid, shipped, cancelled (one card, one mail), 2,000 contacts and 150 products imported and imported again as an update, a bulk product change with a deleted product in it, three contacts merged, a page and a form record put back, webhooks (one a save).
- 8 of the saves again on MyISAM tables, 22 on MySQL 8.0: same.

## Which differences are meant?
- Emptying the choices of a required field is refused; checkout's `tax_number` takes 20 characters, as its column does; `add_page.php?preset_type=` opens on that type; the translation list names form buttons and no longer lists options of products whose form is off.

## What was seen and left?
- Lists compared by value, not by id, still delete what is not theirs: `edit_form_list_view.php`, `pg_store_links_write()`, `bundles.php`, and in #23496 `ws_event_people`, `ws_department_members`, `ws_personal_plan_people`, `ws_wtable_site_people`. A double click is safe; only two different lists for one record in the same millisecond can lose a row (read, not raced).
- An API call takes about 280 ms on the sandbox (245 before): each builds the whole route table (`api_schema()`), an old cost that grows with the routes.

## What was not tried?
- MySQL 5.7; the marketplace and merchant jobs against a live service (their tests cover a bad record); groups of an SMS campaign, grants of shared components, parts of a set.

## How is it repeated?
- Two worktrees (the old commit, the new), each with `tools/setup_sandbox.sh` on its own port; load both databases from one dump, walk one list of screens with Playwright, dump all rows before and after each save, leave out times and random codes, compare the two differences.
- The race: two PHP processes calling the helper on the same 600 records from the same instant, then count the records with no row.
- MySQL 8 needs no install: `apt-get download mysql-server-core-8.0`, `dpkg -x`, its own socket, and the site's server with `-d mysqli.default_socket=<socket>`.
- A list box filled by a script before its tag field is ready posts the old value: compare what was posted before calling it a fault.

Related: docs/memory/platform/list-replace-keeps-old-rows.md
