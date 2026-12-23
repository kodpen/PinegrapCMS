---
name: language-address-prefix
description: A target language's address prefix (/en/, /pt-br/): lower case everywhere, fallback to the lower-cased code, collision check in the languages save, router matching
---

## Where does a prefix live and who reads it?
`site_languages.prefix` per language; `pg_tr_prefixes_rewrite()` writes `config.translation_prefixes` ("en=en,pt-br=pt-BR") from the enabled rows after every save of Settings › Languages and Translation (`includes/settings/languages.save.php`). `router.php` reads that column with raw mysqli (`router_translation_prefixes()`) and matches the first address segment against `[a-z]{2,8}(-[a-z]{2,4})?`. Links, the language switcher, hreflang, the sitemap and the external API build addresses with `pg_tr_prefix()`.

## Why is a prefix always lower case?
The router matches the address in lower case only, and the screen's field has `pattern="[a-z]{2,8}(-[a-z]{2,4})?"`. A language whose code has capitals (pt-BR, zh-CN, zh-TW) is served under the lower-cased code. Before #843 (PR #1013) an emptied or taken prefix fell back to the raw code: `pt-BR` was saved, `/pt-br/` and `/pt-BR/` both gave 404 while the links and the sitemap kept pointing at `/pt-BR/`, and the next save could be blocked by the field pattern.

## What does the save do with an empty, malformed or taken prefix?
- The prefixes are settled before anything is written by `pg_tr_prefixes_settle()` (`includes/translate/store.php`, tested in `tests/translate_prefix_test.php`): a valid, free one is kept; otherwise the language gets its code lower-cased.
- When another language already holds that as its prefix, the save stops with "The address prefix of {var:1} is used by another language. Give it a prefix of its own." on that row (`languages[<code>][prefix]`); a language being added gets the same check against its lower-cased code. A removed language reserves nothing.
- Order: first the languages that keep the prefix they were saved with, then the others in the screen's order (PR #14343). Before it only the screen's order counted: French asking for "de" took it, and the save refused German, whose prefix nobody touched, and opened German's drawer.
- A language with no row on the form (the source language keeps the row it had as a target) holds its saved prefix ahead of the others (`pg_tr_prefixes_posted()`). Before it another language could take it, and once the source language was changed back two languages shared one address, one of them unreachable.

## Can a prefix take the name of a page, file or short link?
- No. A language being added is refused when its lower-cased code is such a name (`pg_tr_name_conflicts()`); a prefix the save changes (`pg_tr_prefixes_changed()`) is refused the same way on its row, listing the names (PR #14343). Its own links for old addresses do not count ([[language-old-addresses]]). An unchanged prefix is not checked, so a site that already has such a clash can still save.
- Before it the changed prefix was saved: French moved to /news/ and the page "news" answered with the French home page.

## What about a site that already stored "pt-BR"?
It heals without a migration: `router_translation_prefixes()` and `pg_tr_prefix_map()` lower-case the prefix keys, `pg_tr_prefix()` and `pg_tr_prefixes_rewrite()` lower-case what they hand out, and the screen shows the stored prefix lower-cased so the next save writes it that way.

## What do the Number format, Date format and og:locale boxes of a row take?
Number: 1234.56 written the language's way (`pg_number_separators()` accepts only `1<sep>234<sep>56`, anything else is ignored). Date: a PHP `date()` string used as-is on that language's pages. og:locale: `language_COUNTRY`; the save empties any other shape. An empty number or date box uses `pg_tr_known_languages()`'s default for that code, so each row's placeholder is that default, and the hint `tr_formats_hint_<code>` under the row states the three rules (pinned in `tests/languages_card_format_hint_test.php`).
