---
name: studio-assistant-calls
description: The calls of the Studio's Assistant tab (ai_*): who may read a request and who may act on its proposal, the one list with the ids each call takes, how a new call is added
module: designer_ai_calls
---

## Whose request does a call work on?
- A request of the tab is read by the person who asked. The words and the proposals of a talk, a task and a note are the asker's.
- A proposal left in a channel (`pg_design_ai_left_in_channel()`) is a change waiting on its page: every designer sees and applies it.
- The words of the request behind it (what was asked, the answer, the work's list, attachments, who asked) go to who reads the channel (`pg_design_ai_words_open()`): any designer for a public one, `ws_can_read_channel()` for the others.
- Who does not read the channel gets the card with "A channel you do not read" in place of the words (`pg_design_ai_card_change_only()`: a field is left out until it is named there). A proposal's `summary` counts as words: it is the answer's first words where the assistant gave none.
- A proposal an application made with nobody's request (`request_id` 0) is open to the designers.
- An application asks with its owner's id and role and its own `app_id`: the proposals it sent are open to it, words included, never those the site's own assistant made for a person (`pg_design_ai_proposal_app()`). The Site API asks that way (`api/design-proposals-reader.md`).
- A picture waiting to be drawn belongs to the person its version is kept for (`file_versions.user_id`), or goes with the proposal that places it.

## Where is it asked?
- In one place, before a call does anything: `pg_design_ai_panel()` (`includes/designer_ai.php`) asks `pg_design_ai_call_open()` (`includes/fn/designer_ai_calls.php`). `ai_state` leaves the card out by the same rule (`pg_design_ai_linked_request()`).
- The Workspace's Apply, Dismiss and Take it back (`pg_design_ai_ws_action()`) ask `pg_design_ai_proposal_open()` too: one not open is handled as id 0, so each button answers it as an id that is not there.
- What a call asks beyond that stays in its own function: only the person who asked applies to the saved page, only the one who applied takes it back.

## What does a call that may not go on answer?
- `status` error, "The request was not found.", for every kind of id, and the same for an id that is not there. Nothing else happens: no waiting request is carried on, nothing is written.

## How is a call added?
- A line in `pg_design_ai_call_ids()` with each field that names a request, a proposal or a picture and who may use it: `own`, `own_or_none`, `words`, `changes`, `proposal`, `picture`. A call that answers a proposal passes it through `pg_design_ai_change_for()`. A call that is not listed is not run.
- It is listed in `includes/panel/designer.php` and `includes/fn/page_cache.php` as well.

## Who decided it?
- Architect (2026-12-26): outside a public channel a request's words are read by who may read the channel; the change, waiting on its page, is still seen and applied by whoever may design that page.

## Where are the tests?
- `tests/designer_ai_calls_test.php`: every listed call for the asker, another designer and a content role; the lists hold the same calls; a field the dispatcher reads that is neither listed nor known as plain fails.

Related: docs/memory/designer/studio-assistant-overview.md, docs/memory/designer/designer-assistant-apply-preview.md, docs/memory/workspace/assistant-page-proposal-place.md
