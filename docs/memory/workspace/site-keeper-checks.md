---
name: site-keeper-checks
description: What a run of the Site keeper may claim (site_keeper_proof.php): an unopened record, a made-up number, link or amount, a web text without "Sources" are refused; "Not verified" in its report
---

## What is refused?
- A change of a record the run did not open, or one that names such a record: its own number, a number in a field (`ws_keeper_record_fields()`), a tag in a text. A record found in a list or named in a text is not opened.
- A link to an address of the site that no visitor opens (`ws_keeper_address_open()`: page and folder, product, group, record, file, short link), and an address elsewhere the run did not read.
- An address of the site in plain text, an amount or a record's number that stands in nothing the run read: which numbers and paths are asked about stands in `site-keeper-checks-numbers.md`.
- A figure from the web, or a text of 500 characters or more written after a read of the web, without the address it read under "Sources".
- The model is told why and goes on; the run has the line "Refused: not read in this run". The summary counts them apart from "Outside the permission".

## Where does it stand?
- `ws_keeper_unread_refused()`, called by the gate's `ws_keeper_call_refused()` for each `propose_change`, also one that `propose_page`, `propose_record` or a chain makes, and for each page tool that changes a design (`ws_keeper_design_change()`: words, HTML, CSS). A new check of a change goes into `ws_keeper_change_unread()`. A new tool that writes words any other way makes `tests/site_keeper_proof_test.php` red until it is judged or named there with its reason.
- A document of the job and a live page are judged as such a change too (`ws_keeper_words_change()`), as the team reads them as the duty's finding. `draft_post` is not given: it writes past the change; `propose_record` makes the same draft.
- The report's words: `ws_keeper_words_said()` from `ws_ai_deliver()`. A sentence that does not hold becomes "Not verified"; it is judged by what the assistant had been told when it wrote it.
- A mail at once: `ws_keeper_matter_read()` takes a line whose record was not opened out, before `ws_keeper_tell_now()`. Nothing calls either yet. Names and amounts are the mail template's own, as a line holds codes and numbers alone (`site-keeper-report.md`).

## What counts as read?
- `keeper_told` in the conversation's state (`ws_keeper_told_by()`): figures and addresses of what the tools answered. Of what only the team writes (`job-outside-words-mark.md`) every one; of a visitor's record only values that stand alone, so an amount in an order note is no figure of the site. A record's own text may keep its amounts and links. An answer to a comment is a new text and may not repeat the comment's.
- A page read from outside is a source. An address in a search tool's answer is one only as a value or a line of its own, stands under "Sources" alone with the words "found by a search, not checked" beside it, and never in a report.

## When is a run with refusals a failed one?
- From 5 refusals (`refusals` of the settings in `site-keeper-ceilings.md`), Architect (2026-12-27): `ws_keeper_refused_many()`. Only a refused change or act counts. A sentence of the report that became "Not verified", or a line taken out of a mail, does not: its log line says `unsaid`, and the summary counts it apart ("Sentences not verified"). Three such runs in a row pause the duty as three failed ones do.

## What do these checks rest on?
- They ask what a change rests on, not whether it is wise. That what visitors read waits for a person once a run read words from outside is the rule of `job-outside-words-switch.md`; a duty's box never sets that switch by itself (a test holds it). An answer to a comment waits by that rule too (`ws_outside_texts_kinds()`).

## Does it hold for other jobs?
- No, for the keeper's runs alone.

Tests: `tests/site_keeper_proof_test.php`, each with a made-up number, link and amount.
Related: docs/memory/workspace/site-keeper-reads.md, docs/memory/workspace/site-content-reading.md
