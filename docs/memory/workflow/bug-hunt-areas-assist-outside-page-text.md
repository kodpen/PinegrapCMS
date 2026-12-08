---
name: bug-hunt-areas-assist-outside-page-text
description: Bug hunt in the assistant box's outside sources and Page text (2026-12-08, PR #14439): six read and match faults, a whole text taken away, what read clean
---

## Which area was it?
- `includes/workspace/assist_outside.php` ("Sources it may look at", the tool read_outside_source) and `includes/workspace/assist_page_text.php` (the "Page text" area, tool propose_page_text), with `tests/workspace_flow_assist_outside_test.php` and `tests/workspace_flow_assist_page_text_test.php`. PR #14439.

## What was fixed in the outside reads?
- A UTF-8 page longer than 64 KB, cut inside a letter, was taken for Latin-1 and reached the assistant garbled ("AÄaÃ§"). The broken tail is now left out first (`ws_assist_outside_utf8_whole()`).
- A page whose answer names no charset was read as Latin-1 even when its `<meta charset>` named one (a Windows-1254 Turkish page read "Þiþli"). The meta is now read, in the first 4 KB.
- A table's cells ran together ("Desi" "Fiyat" read "DesiFiyat", "1" "120 TL" read "1120 TL"): cells now stand apart, and `dt`, `dd`, lists and captions end a line.
- A read cut inside a `<script>` or `<style>` (or a comment) gave its code to the assistant as text: an unclosed block is now left out to the end.
- `/tarife/..%5cadmin` matched a listed `/tarife`: the backslash was turned into "/" before decoding, so an encoded one was missed. Decoded first now.
- An address written with its scheme's own port (`https://x.com:443/`) never matched the same address without it, on the list or in a redirect: `ws_assist_outside_address()` now leaves that port out.

## What was fixed in Page text?
- A pair whose replace took a text away whole (`""` or blank) was lost: the emptied text drops out of `ws_assist_pt_words()`, so alone it answered "These pairs leave the page as it is", and beside other pairs it vanished from the proposal unsaid. It is now refused naming `words[N]` ("this would take away a whole text of the page"); words taken out of a text still change it.

## What was read and found clean?
- Address keeping, list normalizing, the http-over-https rule, a listed query matched whole, redirects walked and checked against the list, the private-address refusal before any request, the type check, the 64 KB cut, the 8 reads a request, MCP reading tools without `approve`, the data block and its untrusted note, the log lines.
- Page text: the find pattern and its once-only rule, the texts a change keeps (`ws_assist_pt_pair()`), the stale check at its keys, `ws_assist_pt_keeps()` (tags and `{var:N}` in order), the write through the design save, the drawer's tab and notes.

## What is left?
- No sandbox run: the reads are pure functions with a stand-in request; a live MCP call was not made.
