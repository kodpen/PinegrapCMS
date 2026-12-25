---
name: no-spaces-letters-hunt
description: Bug hunt of a site in Japanese, Chinese, Korean or Thai (2026-12-24): texts without spaces or Latin letters in search, mail, exports, Enter while composing; fixed, clean, left
module: unspaced_text
---

## What was walked?
- On a sandbox, the Store, Magazine and Forum templates with Japanese, Chinese, Korean and Thai products and articles, the site's language Japanese; panel in its own language. 390 and 1440 px: shop, article, blog, search, checkout of a buyer in Japan typing full-width digits, order page.

## What was fixed (#20034)?
- The page and article search found only whole sentences; one-letter and two-letter words; word counts; CSV files saved by Excel in Japan, Korea, China and Thailand; full-width digits and "＠"; an input method's Enter. All in [[unspaced-text]].

## What read clean?
- `lang="ja"` on the page, so Han letters take Japanese shapes from the system font stack; line breaking; no page wider than the window.
- The shop's search (LIKE), panel list searches, RSS, sitemap (`?r=` addresses), JSON-LD, Content-Disposition, calendar file folding, QR codes, feeds cut by letters.
- Mail: subject, sender name and attachment name encoded between letters; SMS counted as UCS-2; CSV exports carry a byte order mark.

## What looks like a fault and is not?
- An address name of such a title is empty and the record opens at `?r=`; a file is `file.jpg`, a product `item[2]` (`data/slug-generation.md`).
- "ハ" and "バ", hiragana and katakana are one name to the column's collation: a second item called only so is "taken".

## What was left?
- Proposed, not decided: a country's own order of names and addresses in print, mails and at the checkout (Japan: postcode first, family name first).
- Proposed, not decided: an e-mail address with a non-Latin domain stored with the domain in its `xn--` form; today it is refused.
- Proposed, not decided: a full-width letter counted as two in the SEO score's title and description lengths.
- Files other than CSV imports in those code pages: #20057.
- The simple search type compares kana and width strictly after its query.
- An italic excerpt (Magazine search) slants Japanese letters.

## What was not tried?
- A real input method and Safari (key events were made by script), MySQL 8, a mail as received, push, carrier labels, Forum's own pages, an xlsx from a Japanese Excel (`platform/office-xlsx-phonetic-reading.md`), a site with Japanese as its second language.

Related: docs/memory/core/unspaced-text.md
