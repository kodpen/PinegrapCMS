---
name: record-without-address-name
description: A record whose title gives no address name (Arabic, Hebrew, Chinese, emoji) on a form with pretty URLs: never "already in use", opened by its reference code (#19061)
module: collections
---

## When does a title give no address name?
- `create_address_name()` keeps `a-z0-9` after `pg_address_to_ascii()`: a title in Arabic, Hebrew, Chinese, Japanese, Korean, Thai or an Indic script, of emoji or of punctuation alone gives `''`. `forms.address_name` is then empty; any number of records may have none. Why names are ASCII: `data/slug-generation.md`.

## Is such a title "already in use"?
- No. One rule answers for every place: `pg_record_address_taken($text, $page_id, $form_id)` (`includes/fn/collections.php`). Before, the empty name was compared with the records that have none, so such a site could hold one article.
- A name that leaves letters out is no other record's title either: "冬 2026" and "春 2026" are both `2026`. Both are saved; the second name is numbered (`2026-1`).
- A title in Cyrillic, Greek, Armenian or Georgian has a name (`data/slug-generation.md`) and is not refused either: two of them may be written alike ("Все", "Всё"), so the second name is numbered.
- A title whose letters are all in the name ("Köprüde Kış", "Winter 🎄") is refused as before when another record has the name.

## Who asks it?
- The site's form (`custom_form.php`), Create and Edit Submitted Form, an edit from a record page, the API's create and update (all `pg_submitted_form_check_field()`), the "New post" window (`pg_rec_new_address_taken()`). On all of them the Title is asked only while it makes the address; a filled slug field comes first.
- Not asked, they number a name in use and leave an empty one alone (`update_submitted_form_address_name()`): the CSV and content imports, the assistant's change, Find & Replace, rows of a collection, sample records.

## Where does the record open?
- By its code: `/<record page>?r=<code>` (`pg_sw_record_url()`), printed the same by lists, sitemap, RSS, search and the canonical link. A lookup by name never runs with an empty one.
- Renamed from "Winter" to "冬", the old address answers 301 to `?r=<code>`, on a designed record page, a designed list and a classic list; renamed back it opens at its name again (`record-rename-address.md`). Before, the record page and the classic list answered 404.
- Edit Submitted Form opened from the site goes back to the old address, which leads on; it used to go to the address cut before its last part.

Tests: `tests/record_address_taken_test.php`.

Related: docs/memory/platform/record-rename-address.md, docs/memory/designer/collection-fields.md
