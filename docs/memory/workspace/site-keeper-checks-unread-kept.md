---
name: site-keeper-checks-unread-kept
description: What the Site keeper does with a line for a later run, a feed, a title or an address a pattern could not read to its end; how a new pattern in a keeper file is held to that rule
---

## What happens to a line for a later run that was not read to its end?
The rule stands in `site-keeper-before.md` (`ws_keeper_reading()`): not read is not clean, and never an empty text.
- `ws_keeper_line_refusal()` (`site_keeper_written.php`) refuses it: a line of the notebook, a wake's note, a matter handed over, the reason of another rhythm, a person's "Why?". So it does where a customer's name or the duty's text was not read, or is no whole UTF-8.
- `ws_keeper_one_line()` and `ws_keeper_handed_words()` give such a text back as it stands and set `$read` to false; the caller hands `$read` on to the refusal. `tests/site_keeper_reading_kept_test.php` counts the callers.
- `ws_memory_secret_fault()` keeps the same rule (kind `unread`), and `ws_memory_record_fold()` uses no pattern.

## What of the keeper's other readings?
- A feed not read to its end is "not reached": what waits there waits on. A page's line is compared as it stands (`site_keeper_news.php`).
- An article's title for a mail is left out, a row of the daily digest too.
- An address is not the site's own, so it is not opened; a picture whose link was not read is looked at (`site_keeper_look_after.php`).
- Which duty a box is, whether an assistant is an application agent, which article a wake is for and which record an answer opened need no pattern (`strncmp()`, `ctype_digit()`, `strspn()`).

## How is a new file or pattern held to it?
- `tests/site_keeper_reading_test.php` looks at every `site_keeper*.php` and `assist_second*.php` of the Workspace. A pattern outside `ws_keeper_reading()` fails there until its function is named in `_site_keeper_reading_files()` with its reason.
- Two reasons hold: the pattern only formats, or a value it does not find whole is refused.
- `_site_keeper_reading_not_yet()` names files a change of its own brings over; one that stands in the list is looked at all the same. When all of them do, the function goes.

## Does an ordinary text ever wait for this?
- Measured 2026-12-31 (PHP 8.6): 78,873 cases, `pcre.jit` on and off, answered as before: lines, addresses, feeds of 64 KB (the most one address gives), folded texts of 1 MB. (confirmed 1, 2026-12-31)

Tests: `tests/site_keeper_reading_kept_test.php`, `tests/site_keeper_reading_test.php`.
Related: docs/memory/workspace/site-keeper-before.md, docs/memory/workspace/site-keeper-notebook.md, docs/memory/workspace/site-keeper-checks-unread.md
