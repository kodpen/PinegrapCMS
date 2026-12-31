---
name: site-keeper-checks-unread
description: What a check of a Site keeper's run says of a text a pattern could not read to its end (broken letters, a step limit): not clean, in every reading of site_keeper_proof.php that decides
---

## What does a check of a run say of a text it could not read to its end?
- That it does not hold: the change is refused, the sentence of the report is left out. Architect (2026-12-30): what a check could not read is never clean, nor is it empty: "nothing was said here" is a claim too.
- What is refused then names the text's beginning (`ws_keeper_text_start()`), as a record, an address, a number or an amount, by the check that stopped.
- Every reading by a pattern in `site_keeper_proof.php` goes through `ws_keeper_reading()` (`site-keeper-before.md`). The one left out only asks whether the letters are whole, and mends them on any other answer.

- A letter broken in its bytes (no UTF-8): the checks read it mended, the record would get it as it is, so a change waits. A sentence of the report is judged as mended.

## What if a text the run was told could not be read?
- It opens nothing: no figure or address of it stands for a later claim. Not in part either.
- A source from the web whose address could not be read is still to be named: an entry no address opens stands among the sources (`WS_KEEPER_SOURCE_UNREAD`).

## What does a new reading there look like?
- A replacement that stopped keeps the text it had and sets the flag; it never goes on with the empty answer.
- An address whose beginning could not be taken off is compared as it stands (`ws_keeper_link_key()`).
- What needs no pattern has none: the key of a number, the tags of a text.

## Does an ordinary text ever wait for this?
- Measured 2026-12-31 (PHP 8.6): 36 repeated shapes of 250 KB, `pcre.jit` on and off, were all read to their end, the slowest in 0.9 s and 3.4 s. At 1 MB one gave up, and waits. (confirmed 1, 2026-12-31)
- 301,084 texts judged as before the readings were moved, no difference. A new pattern is laid against the old one the same way.

Tests: `tests/site_keeper_proof_test.php`, `tests/site_keeper_reading_test.php`.
Related: docs/memory/workspace/site-keeper-checks.md, docs/memory/workspace/site-keeper-before.md
