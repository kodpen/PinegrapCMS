---
name: mail-text-part
description: What the plain-text part of an HTML e-mail keeps: the letters of bold text and headings as written (codes, Turkish words), a heading's empty lines, a link's address wherever href stands in its tag
module: mail
---

## Which function writes the text part?
`convert_html_to_text($html)` (`includes/fn/mail.php`), called by `email()` for every HTML mail (`AltBody`) and by the receipt in plain text, page descriptions and out of stock messages. Pure: the same text on every call, no HTML in what it returns.

## Does bold text or a heading change its letters?
- No. `<b>`, `<strong>`, `<th>` and `<h1>` to `<h6>` keep the letters as written.
- Before (#18475) they were put in capitals (`<h4>` to `<h6>` in title case): a return, gift card or offer code in bold was another code (`abC12x` read `ABC12X`), a Turkish "i" became "I" and `&ccedil;` became the unknown `&CCEDIL;`, which was dropped.
- Emphasis is not marked in another way: a sign beside a code would be copied with it.

## What sets a heading apart in the text?
An empty line above and below it, also when a paragraph follows; the pass that closes up empty lines (table rows would stand apart otherwise) used to take the one below.

## What does a block (`<div>`) do?
It starts a line of its own. At a line's start or end its edge writes nothing, so blocks inside each other, one alone in a table cell or in a button add no empty line. Before (#20219) the edge was dropped and the words stood glued: "Monthly membershipMember ID: 5D6…".

## Which links keep their address?
- "text (address)" for every `<a>` with an `href`, wherever it stands in the tag, in double, single or no quotes, with a `>` inside another attribute's value, and with a heading, a picture or a line break inside the link.
- `data-href` is not an `href`; an `<a name>` stays text; a link with nothing in it writes nothing.

Tests: `tests/mail_html_to_text_test.php`.

Related: docs/memory/core/mail-page-addresses.md, docs/memory/core/helper-fixes-2026-11.md
