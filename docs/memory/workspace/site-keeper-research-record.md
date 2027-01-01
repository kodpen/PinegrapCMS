---
name: site-keeper-research-record
description: A researched run of the Site keeper in the work's list: lines for research, writing and check, its searches and pages under the first; "Sources" on the article's row of the work card
---

# The passes in the work's list, the sources on the card

`includes/workspace/site_keeper_research_record.php`.

## Which lines are the passes?

Log kind `pass` with `part`: `research` (before its first call), `writing` (when the sheet is handed on, with the
number of checked facts, or "the research found too few facts") and `check`. The check is the second check of the
finished text; its line stands once a run, before the first question, also when a text is sent back and asked again.
The check of the sheet has no line: the number on the writing's line is what it left. A run that did not research has
none of the three.

## Why "Writing of the text" and not "Writing"?

"Writing" and "Check" are keys already, a progress word ("Yazılıyor") and a button ("Denetle"); a key has one Turkish.

## What stands under the research?

Kind `pass_read`, logged after each step from the difference of the pass's state (`ws_keeper_research_acts()`):
"Searched the web · <words>", "The web was not searched · <words>" when that search got no answer, "Page read ·
<address> · 4 facts" and "Source not read · <address>". "Source not used · <address>" is one the check of the sheet
took off for an order to the writer (`site-keeper-whole-sentences.md`). A page of the site itself has no line.

Kind `left_out`: "Sentence left out · <address> · <why>" (followed sources: and which question found it) with the sentence itself, for an order, a rule set for texts and
an undecided one; 20 lines at most, the last says how many more. Both paths log it. The API's job log has no word of the
sentence (`ws_keeper_left_untold()`): an assistant reads that log.

It is a kind of its own because the writer did not read them: `ws_link_preview_opened()` counts `source_read` alone.
The words searched for are for people; nothing hands them to the writer.

## What does a run say of addresses it had no room left to check?

- Nothing of them is used. `pass_read` says `no_room`, apart from `unjudged`, a check that did not answer.
- The job's config keeps them (`no_room`, `ws_keeper_no_room_with()`): each once, and none that was checked later.
- The number stands on the work card's line, in the record's last line (`ended`) and in a trial's
  (`ws_keeper_no_room_said()`). A run without a card tells it in its record alone.

## Where are the "Sources" on the work card?

On the row of the text: of each form or page the change that waits, else the one applied. They are the sheet's
addresses the writer read (`read_addresses`), each a link named by its address, as a page's title is a stranger's
words and is not kept. Only http(s) addresses are linked. A reader who may not open the record, or to whom its values
are hidden, does not see them.

A publication that a later run proposes for an earlier run's draft names no sources: they stay with the run that
researched.

Tests: `tests/site_keeper_research_record_test.php`.
Related: docs/memory/workspace/site-keeper-research-writer.md, docs/memory/workspace/workspace-flows-assist-outside-record.md
