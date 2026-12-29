---
name: content-translation-link-addresses
description: Link addresses in translated texts ({path}page, a space, a non-ASCII letter): kept out of the DOM serializer; texts stored percent-encoded are found and handed over
module: translate
---

## Why was a paragraph with a link to a page of the site never drawn translated?
- The editor stores such a link as `href="{path}page"`. Extraction cuts the paragraph out of a DOM tree, and libxml's HTML serializer percent-encodes an `href`, `src` and `action`: every version a space and a non-ASCII letter, before 2.11 also braces (`%7Bpath%7Dpage`). The page pass cuts the raw string: two texts, two hashes, no translation, while the Translations screen said 100 %.
- A finished page and an e-mail body have the site's directory where the record has `{path}` (`get_page_content.php` replaces it before `pg_tr_finalize()` and `pg_tr_email()`), so there even an unencoded `{path}page` was not found.
- Both fixed in PR #19677.

## What holds now?
- Code: `includes/translate/addresses.php`, loaded by `content.php`.
- Extraction (`pg_tr_html_text_segments()`) puts a mark in place of each address before the serializer runs (`pg_tr_addresses_hold()`): the stored text has the address as the record holds it, on every libxml.
- `pg_tr_find_inline()` asks for a text as printed; only when that finds nothing and an address has another spelling, for its twins (`pg_tr_address_twins()`): encoded in libxml's two ways, and with `{path}` for the site's directory. A text without such an address costs one question.
- The drawn translation takes a link's address from the page's own tag (`pg_tr_addresses_from()`), before the tag's other attributes are put back. An address the translator chose stays; a `{path}` it starts with is resolved.
- The three writers of uses (`pg_tr_store_segments()`, `pg_tr_store_owner_segments()`, `pg_tr_store_owner_type()`) end with `pg_tr_addresses_hand_over()`: the encoded text's translations go to the new text with engine, state, reviewer and dates, so nothing is sent to an engine again. A reviewed one replaces an engine's, never another reviewed one. The old row is deleted once nothing uses its text, or a cleared translation would come back with the next scan.

## What when the site moves to a new Hostname?
- Find & Replace writes the new address into a paragraph, so its text changed and a reviewed translation was no longer drawn (#23106). `pg_tr_moved_spellings()` now asks for the text under the host in `site_address_before` (links alone or words too, http and https); the scan hands the translation over with the new address in it. Only the last move is known.

## What to watch?
- A new writer of `translation_uses` for stored HTML calls `pg_tr_addresses_hand_over()` after its uses.
- `pg_dom_html()` still encodes: any code that compares its output with a stored string meets the same trap.
- A text that mixes `{path}` links with a literal `/page` link is not found on a finished page: the twins change all addresses of the site alike.

## Where is it tested?
`tests/translate_link_address_test.php`, with a stand-in serializer that encodes on every libxml. The move: `tests/translate_moved_address_test.php`. Tried on a sandbox with libxml 2.9.14 (PHP 8.3), English to German and French.
