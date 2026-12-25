---
name: record-rename-address
description: A renamed record (post, category) keeps its old pretty address: form_old_address (11.0.279), the 301 from /<page>/<old name>, ?category=<old name>, live names first, 20 a record (#11439)
module: record_old_address
---

## What happens to a record's old address when its title or slug changes?
- Owner (2026-11-24): the earlier names are kept in a table (`form_old_address`, step 11.0.279), not as short links. Before (#11439), the save overwrote `forms.address_name`: `/<page>/<old name>` answered 404 and `?category=<old name>` listed nothing and turned the page noindex.
- `update_submitted_form_address_name()` (`includes/fn/core.php`), which every save path calls, passes the old name and the new one to `pg_record_old_address_saved()` (`includes/fn/record_old_address.php`).

## When is an old name kept?
- Only for a complete record whose earlier name was not empty and differs from the new one (`pg_record_old_address_kept()`). A draft was never on the site.
- A complete record made incomplete keeps the name it leaves with (`pg_record_old_address_taken_off()`, from `pg_record_revision_after()` for a collection, from the list's Status for any form), so a title changed before it comes back loses no address. Before, that rename was a draft's and the old address answered 404.
- One row per name of a record; a name it keeps already is not written again. At most 20 a record (`PG_RECORD_OLD_ADDRESS_MAX`): the oldest go, but the first stays: the feed's guid (`designer/form-feed-item-guid-enclosure.md`).
- There is no backfill: names are kept from the upgrade on. Import redirects stay short links (`import-redirects.md`).

## Which name wins?
- A live name always does. A complete record that takes a name removes the old rows other records of the form page have for it. Its own row stays, and the old-name lookup skips a record's own live name, so no address is sent on to itself (#19064). A draft removes none: before (#19469), a draft saved under a renamed record's old title turned that record's old address into a 404. Every lookup asks the live names first.

## How does an old name answer?
- `pg_record_old_address_record()` joins `forms`, so a row whose record is gone, is a draft or has no code answers as an unknown name. When two records held the name, the newest row wins.
- An old name never draws a page: it answers 301 to the record's address of today, the visitor's query string kept (`pg_record_address_redirect()`); beside an address that carries `?r=<code>` (a record with no name today) it is joined with `&` and the address's own `r` wins (`pg_record_address_redirect_location()`, #13395).
- On a record view page (`/<page>/<old name>`), `pg_sw_route_old_record_address()` checks a public record view, a folder the visitor may open and the view's filters, as a list's redirect does.
- On a list page with a detail page (`pg_sw_route_record_address()`), the old name goes through the live name's checks.
- On a classic form list view (`get_page.php`), the visitor must be able to open the form item view page's folder.
- A failed check answers as an unknown name, so an old name tells no more than a live one.
- In a list filter, `pg_coll_reference_lookup()` matches an old name byte for byte after the live names and codes, so `?category=<old name>` lists as the name of today does.

## What happens to them when an orphaned form moves to another page?
- They move with the records: `pg_cf_adopt_form()` (`includes/fn/custom_form.php`) moves every table in `pg_cf_adopt_tables()`, `form_old_address` included once its step ran. Before (#13391) the rows stayed on the deleted page's id and every old name answered as unknown after the move.

## When do the rows go?
- With their record: `pg_submitted_form_delete()`, the import undo (`pg_import_unwrite_record()`) and the personal data erasure (`form_old_address` in `pg_privacy_erase_tables()`, the inventory and the form submissions retention rule).

Tests: `tests/record_old_address_test.php`, `tests/privacy_erase_test.php`, `tests/custom_form_adopt_test.php`.
