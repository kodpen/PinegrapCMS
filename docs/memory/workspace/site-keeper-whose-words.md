---
name: site-keeper-whose-words
description: Which titles a Site keeper's run is given: a record known to be another hand's by number and figures in lists, and a run that opens it waits
---

## What is the rule?
- Architect (2026-12-28): one rule for a list and an opened record. A record known to be another hand's is told by its number and figures in a list, and a run that opens it waits for a person. An unknown one is the site's own.
- Every reading of the site's own lists asks who wrote last: the content list (`ws_keeper_site_rows()`), a duty's own earlier articles, the pages to be mended.
- It holds for a run that may still write by itself (`ws_keeper_words_asked()`).
- The publication does not wait for a list; the answer says so (`WS_KEEPER_WORDS_LEFT_OUT`). A run that waits says which record made it wait, on the change's card and in its log.

## Who is a known other hand?
`ws_keeper_words_foreign()` in `site_keeper_last_hand.php`, for the kinds of `ws_keeper_words_kinds()`. The last hand that wrote a text decides: staff who write it anew make it the site's. Each free text waits for its own edit; a name, an address or a code goes with any of them. A designer's save counts when it holds a word no older version had (`ws_keeper_words_anew()`), Find and Replace never; nor where the versions of that time are gone.
- a line of the audit trail of an application or of a person who is not the site's hand; numbers, dates or a yes and no alone do not count (`WS_KEEPER_WORDS_NONE`)
- a line marked `brought_in`: an import or feed (`core/audit-trail-brought-in.md`)
- what an assistant that knew words from outside wrote with no person's yes; the site importer's list; a feed's rows; a file sent in with a form
- a copy of such a record, whoever made it, `copied_from` in its line; a page takes the mark of the draft that went live on it, whoever published; its older mark ends then, unless an older version was put back since (`ws_keeper_words_live_still()`). A designer's copy is judged by its first save's words (`ws_keeper_words_copied()`).
A form's record: `site-keeper-site-text.md`.

## Which person is the site's hand?
Who may edit the record in the panel (`ws_keeper_words_staff()`): a role below 3, or role 3 with the right on it, as the rights stand today. Of a deleted account the rights in its deletion line count; with no such line its words are the site's own.

## What is not seen?
- Texts from before this version, and those that came without a line, count as the site's own; the permission step says so. Behind it: `site-keeper-second-door.md`.
- A run that opens an article with `read_record` and then writes a new one waits, also for the keeper's own article.

## Where does it stand?
- `ws_keeper_whose_words_given()`, called once in `ws_keeper_tool_run()`; `ws_keeper_words_judged()` is the rule itself.
- Lists: those of `ws_keeper_words_looked()` in `read_report`, `read_site`, `read_module` (forms, calendar events) and `search_records`; never the note of a stock move.
- Opened (`ws_keeper_words_opened()`): `read_record` and `read_page` of those kinds, `form_fields` of a form; one named by its tag too. The job keeps it (`outside_record`).
- Started by an event (`ws_keeper_words_start()`, as its job begins, `assist_jobs.php`): a duty filled with values of such a record waits from its start.
- A row without its words keeps numbers, codes and dates (`ws_keeper_words_bare()`). A click's label and an address of no record are never told.

## What of customers' and visitors' words?
- What a customer, a visitor or another firm can type into (orders, bookings, invoices, search words, missing addresses) is `typed` in `ws_keeper_facts_ways()`: an article written after it waits with "sources", also where words from outside were allowed.
- Sales, visitors and lead sources: `ws_keeper_facts_splits()` lists the splits that do not wait.

## Tried?
- On a sandbox (confirmed 2, 2026-12-29): another hand's record came by number, and marked the run only once opened.

Tests: `tests/site_keeper_whose_words_test.php`, `site_keeper_last_hand_test.php`.
