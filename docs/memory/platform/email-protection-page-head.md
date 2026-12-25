---
name: email-protection-page-head
description: E-mail protection (EMAIL_PROTECTION) and the page's head: an address in a product's, post's or section's text is left out of the title, meta description, social tags, JSON-LD and RSS; what stays
module: email_in_text
---

## Which texts of the head carry no e-mail address?
- While e-mail protection is on, every text the page takes from its content: the title, the meta description with the `og:` tags and the picture's text, and the JSON-LD of products, groups, lists, records, breadcrumbs and search sections, on classic and designed pages. Before, the `mailto:` link of the body was hidden behind a script and the same address stood in clear in the head (PR #20148).
- The protection is the constant `EMAIL_PROTECTION`, on unless `data/config.php` sets it to false; no settings screen holds it. In edit mode, in an e-mail made from a page and with the protection off nothing changes (`pg_email_protection_on()`).
- In the body only `mailto:` links are hidden: an address typed there as plain text stays readable.

## What stands in the address's place?
- An ellipsis: "Write to info@firm.com for a quote" becomes "Write to … for a quote" (`pg_text_without_email()`, pure). No word fits every language and every sentence, and an address can be a person's, so "us" or the site's name could be untrue. The ellipsis has no direction of its own, so it stands right in a right-to-left sentence.
- Brackets that held nothing but the address go with it, several addresses in a row leave one ellipsis, and a full stop after it is taken in. A text that was only an address becomes empty, and the page's own title or description is used; a name in the JSON-LD becomes "…".
- Untouched: `name (at) firm`, an @handle, a Fediverse handle, a web address with an @ in it.
- A site in several languages finds a translation by the stored text, address included, so `pg_head_text_without_email()` translates first and takes the address out after.

## Which addresses stay?
- What the shop typed for the head itself: a page's title and meta description, those of a product or a group, the site's default description. The search result and the share card are the only readers of these fields, so an address there was meant to be read. `pg_sw_page_item()` says which were typed (`title_typed`, `description_typed`).
- What was given for machines: `email`, `contactPoint` and `organizer` of a JSON-LD block (`pg_jsonld_without_email()`), the page's own custom structured data, robots and llms files, a vCard, an event's `.ics` file.

## What do the feeds print?
- RSS of records and of calendar events, full text included: no address (`pg_feed_items_without_email()` in `get_page.php`). A feed's own title and description are the page's typed texts and stay.
- A product feed goes to a shopping service by the shop's own hand and stays as it is.
- The ActivityPub outbox still sends a post's description with the address in it (issue #20153).

## How is a long text read?
- Protection keeps every word of a long text and stays quick. Every repeated group of the pattern is bounded, HTML and feeds are read with string functions, and `pg_text_email_words_marked()` is the plain walk beside the pattern. The answer of a `preg_*` call is checked, never cast to a string.
- PCRE1 (PHP 7.1 and 7.2) limits the size of a pattern, so the domain's label is a named group called with `(?&label)`. A PR's checks run no unit test on PHP 7.1: try a change of the pattern there, with `pcre.jit` on and off.

Related: docs/memory/core/content-translation-mail-links.md
