---
name: security-scan-content-reading
description: Security Scan stored content - how the rules read text, tags, attributes and addresses as a browser does; commented-out scripts; long fields
module: security_scan_content
---

## How is the text read?
- In code, quotes, double quotes and backticks are read alike, and string literals joined by `+` are read as one (`'<scr' + 'ipt'`).
- JSON and JS string escapes (`\/`, `\u003c`, `\"`) are undone first; HTML entities are not (`&lt;script` is text), but inside an attribute value they are decoded, as the browser does (`src="https&#58;//host/"`).

## How are tags and addresses read?
- A tag's attributes are read as the browser reads them: a `>` inside a quoted value does not end the tag, a name inside another value is no attribute, the first of a repeated name counts. A tag cut at the end of a field (no `>`) still counts.
- An address is read as a browser reads it: tabs and line breaks dropped, a backslash is a slash, after `http:` / `https:` any number of slashes leads to the host (two or more without a scheme), the last `@` ends the user part, `%`-escapes decoded, `_` allowed, IPv6 kept in brackets, an international name in its `xn--` form when intl is loaded. A `{placeholder}` host is no host.

## How is a design's asset list read?
- As `get_page_content.php` prints it, through the printer's own helpers: `pg_design_asset_list()` (any JSON decoding to an array, an object too) and `pg_design_asset_is_sentinel()` (only `bootstrap-js` / `jquery-js` skipped; another `meta` value is read by its type). Turned-off entries are skipped.
- `external-js` addresses are script sources, other inline entries code. `json` entries are skipped: the page prints them with `</` escaped, so they cannot load a script (#16793).

## Is a commented-out script a finding?
- A script inside an HTML comment is still a finding: a pass that dropped comments would be fooled by HTML's own comment and raw-text rules (`--!>`, `<style>`), and Ignore covers a script an owner left commented out.

## What about a very long field?
- Long fields: script bodies are cut out with `stripos()`, every pattern is possessive or bounded, so a megabyte of code does not hit PCRE's backtrack limit (a failed `preg_*` reads as nothing found).

Related: `security-scan-stored-content.md`, `security-scan-content-hunt.md`. Tests: `tests/security_content_test.php`.
