---
name: speculation-prefetch-hunt
description: What the two bug hunts of the Speculation Rules prefetch (2026-12-18) fixed, read clean and left over
module: speculation
---

## What did the hunts fix?
- First hunt (#16238): nothing.
- Second hunt: a menu or navbar link to a page whose name ends in a dot and digits (`kampanya-2.0`, `arsiv-2026.12`) was never listed: `pg_speculation_path()` took `.0` for a file extension. Now an extension must hold a letter (`.mp3`, `.7z` still leave the address out). Page, file and short link names are unique together (`check_name_availability()`), so such a name is a page.

## What was read clean?
- Link paths: encoded dot segments, `//host`, `user@host`, `https:host`, ports, `;` and `%3F` reach no page name, so `pg_speculation_pick()` drops them; only an exact public page name is listed. JSON escapes `<`, `>`, `&` and quotes. No CSP nonce exists; the built-in policy has `'unsafe-inline'`.
- Pages: Drafts and Recycle Bin resolve to private; scheduled publishing bumps the page cache; staff, members and background renders without a session get no block.
- Several menus note into one list, repeats dropped by path; no menu and no navbar give no block. An e-mail drawn inside a page keeps the page's notes (`pg_speculation_mark()`). Edit mode, e-mail mode and the e-mail preview get none; the PDF view gets one, which wkhtmltopdf ignores.
- The Menu widget notes child rows its design may not draw: harmless, a list rule with moderate eagerness acts only on a link the page holds. `/` and `/home` both listed is no repeat: each matches its own link.

## What is left?
- At most 100 candidate addresses are read before the page query; a navbar of many product links (not page names) can push later page links out.
- A relative menu URL (`about`) and an unquoted `class=nav-link` are not read; the panel and the designer write neither.
- Any page holding the word `speculationrules` (a script's `HTMLScriptElement.supports('speculationrules')` check, an article) gets no block, as if an operator's block were there.
- Not verified: a page framed by a pop-up (`pg_popup=1`) carries the block; whether Chromium acts on it inside an iframe is unknown.

Overview: `speculation-prefetch.md`. Tests: `tests/speculation_rules_test.php`.
