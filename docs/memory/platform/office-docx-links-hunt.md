---
name: office-docx-links-hunt
description: Bug hunt of links on Word text (office_docx_link.php, 2026-12-19): the address length counted in bytes fixed; what read clean (relationships, unwrap, namespaces, escaping); what was left as issues
module: office_docx_link
---

## What was fixed?
- The longest address was checked with `strlen()`, in bytes, while the link window counts characters: an address of 1,100 Turkish letters passed the window and the server refused the whole save as `none`. `pg_office_docx_link_value()` now counts characters (`mb_strlen`), 2048 at most, as `office-docx-links.md` says. PR: the hunt's own (`[iş] Bug hunt — Word documents: links on text`).
- Test: `tests/office_docx_link_hunt_test.php`.

## What read clean?
- Relationship ids: the next free `rIdN` over every id the part holds; a missing `document.xml.rels` made new and written once; a link, a picture and a kind's part share one context, so no clash and one write.
- An address with `&`, quotes or `<` is escaped by DOM in the Target; LibreOffice reads it back. `javascript:`, `data:`, `file:`, `ftp:`, a bare `#`, white space, a no-break space, a line end and `true`/arrays/numbers/null are refused by the server as `none`.
- Stretches: start > end, negative, decimal or past the end refused (`pg_office_docx_format_request()`, `format_range`); a stretch starting inside a run, across two links (one kept on each side), around an emoji; a link and bold in one stretch, two overlapping links in one save.
- An unprefixed main part (link written as `w:hyperlink`, `w:anchor`, `w:history`), an `r` prefix bound elsewhere on the root (declared again on the link), a strict document's types.
- A link already in the file is kept when text before, in or after it changes; an external link with `w:anchor` read as `target#anchor`. Field links, nested links, tracked changes lock the paragraph; headers and footnotes are not read.

## What was left?
- The preview's `<a href>` drops an external link's `w:anchor` (`pg_office_docx_inline()` in office.php): issue.
- The link window refuses a bare address with a port (`example.com:8080`, `localhost:3000`): `linkAddress()` reads `example.com:` as a scheme: issue.
- Kept as documented: a relationship stays when its last link is removed or changed; a `#name` link is not checked against the bookmarks (only carried over from the file). Not opened in Word.

Related: docs/memory/platform/office-docx-links.md, docs/memory/workflow/bug-hunt.md
