---
name: bug-hunt-areas-url-to-absolute
description: Bug hunt of url_to_absolute.php (third-party RFC 3986 resolver) and its callers: what was read, the six faults fixed, what was changed in the library, what was left
---

## What was read?
- `url_to_absolute.php` (`url_to_absolute()`, `url_remove_dot_segments()`, `split_url()`, `join_url()`) and its callers: `import_zip.php` (base href), `update_imported_items.php` `resolve_url_for_update()`, `import_design.php` `import_design_redirect_target()`, `includes/workspace/link_preview.php` `ws_link_preview_redirect_target()`.
- Probed: dot segments, query or fragment alone, protocol-relative, empty reference, base with no path, IPv6 and IPv4 hosts, user info, ports, non-ASCII and non-UTF-8 bytes, `mailto:`/`data:`/`javascript:`. All correct but the faults below.

## What was fixed?
- `|`, `[]`, `{}`, `^`, backtick, `"`, `<>` in a path, query or fragment made the whole call return false: a page in an archive named `index[1].html` lost every reference rewrite on Import ZIP File, and `photo[1].jpg` stayed a broken image. Now accepted, as browsers accept them.
- An unencoded international host (`https://örnek.com/x`) resolved to `http://example.com/a/https:/örnek.com/x`, and as a base gave false. The host class now takes bytes 0x80-0xff.
- White space around a reference (`src=" img/a.png "`) became part of the path, and a line break inside gave false. Both addresses are now stripped as a browser strips them (`url_strip_white_space()`, new in the library).
- A base path that is not valid UTF-8 had its bytes turned into `?` by `mb_strrchr()`; it is now cut at its last `/` byte.
- `url_remove_dot_segments()` dropped empty segments (`x//y.png` -> `x/y.png`) and warned on an empty path; it is now the RFC 3986 5.2.4 input-buffer algorithm, byte based.
- `import_zip.php`: a `<base href>` that gave false made every reference on the page resolve to false; the entry's own URL is now kept as the base.
- Tests: `tests/url_to_absolute_test.php`.

## What was changed in the library against the published one?
- The licence header (David R. Nadeau, BSD; edited by Nitin Kr. Gupta) stays. Changed: the PCRE2-safe character classes (#548), the extra path/query/fragment characters and the 0x80-0xff host bytes, `url_strip_white_space()`, `url_remove_dot_segments()` rewritten to RFC 3986 5.2.4, and the base path cut with `strrpos()`.

## What was left, and why?
- A backslash (`a\b.png`) still gives false; browsers read it as `/`, but no archive entry name or Location header met carries one.
- `split_url('x:a/../b')` keeps a rootless path's dot segments; RFC-allowed for opaque schemes and not used by the callers.
- The redirect callers (`import_design.php`, `link_preview.php`) already treat false as the end of the walk; nothing to change there.
- `join_url()`'s unused `$encode` branch has a malformed IPv6 pattern; unused, left alone.
