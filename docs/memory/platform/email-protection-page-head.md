---
name: email-protection-page-head
description: E-mail protection (EMAIL_PROTECTION) and the page's head: an address in a product's, post's or section's text is left out of the title, meta description, social tags and JSON-LD; what stays
---

## Which texts of the head carry no e-mail address?
- While e-mail protection is on, every text the page takes from its content: the title, the meta description with `og:` tags, and the JSON-LD of products, lists, records and search sections. Before, the `mailto:` link of the body was hidden behind a script and the same address stood in clear in the head.
- The protection is the constant `EMAIL_PROTECTION`, on unless `data/config.php` sets it to false; no settings screen holds it. In edit mode, in an e-mail made from a page and with the protection off nothing changes.

## What stands in the address's place?
- An ellipsis: "Write to info@firm.com for a quote" becomes "Write to … for a quote" (`pg_text_without_email()`, pure). No word fits every language and every sentence, and an address can be a person's, so "us" or the site's name could be untrue. The ellipsis has no direction of its own, so it stands right in a right-to-left sentence.
- Brackets that held nothing but the address go with it, several addresses in a row leave one ellipsis, and a full stop after it is taken in. A text that was only an address becomes empty, and the page's own title or description is used.
- Untouched: `name (at) firm`, an @handle, a Fediverse handle, a web address with an @ in it.
