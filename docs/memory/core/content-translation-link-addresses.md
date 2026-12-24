---
name: content-translation-link-addresses
description: Link addresses in translated texts ({path}page, a space, a non-ASCII letter): kept out of the DOM serializer; texts stored percent-encoded are found and handed over
module: translate
---

## Why was a paragraph with a link to a page of the site never drawn translated?
- The editor stores such a link as `href="{path}page"`. Extraction cut the paragraph out of a DOM tree and `saveHTML()` of an older libxml percent-encodes the braces, a space and a non-ASCII letter of an address (`%7Bpath%7Dpage`); the page pass cuts the same paragraph out of the raw string. Two texts, two hashes, no translation found, while the Translations screen said 100 %.
- A new libxml does not encode, so a test that only compares both sides passes there. A test of this needs a stand-in for the encoding serializer.

## What holds now?
- Extraction stores an address as the record holds it, on every libxml: no serializer sees the address.
- A text with an address that finds no translation is asked for once more in its encoded form, so a site draws its translations before the next scan.
- The scan hands the translation of the encoded text, with its state and reviewer, to the new text; nothing goes to the engine again.
- The drawn translation takes a link's address from the page's own tag, so `%7Bpath%7D` never reaches a visitor.
