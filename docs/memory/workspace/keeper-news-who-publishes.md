---
name: keeper-news-who-publishes
description: Site keeper, the news duty: who publishes an article, where a withheld right and a refused publication are said, the waiting run in "In 7 days", the title on the card
---

## Who publishes an article of "Follow the news"?
- Under the duty's words stands "Who publishes an article?": "Propose each article to me" (default) or "Publish it and tell me". The choice writes the last sentence of the duty (`ws_keeper_ready_endings()`, `site_keeper.js`) and gives no right by itself: the plan is worked out from the words. Words the person wrote stay.
- Before, the ready text asked for proposals only and nothing on the screen said which words give the right to publish.
- It is drawn only where the right can be given (`ws_keeper_after_web_apart()`). The duty must name the collection too, else the right is dropped (`place`); the line under the choice says so.

## Where is a right that was not given said?
- On the step "Permission": a note on `publish` or `after_web` stands open on the duty's card (`ws_keeper_allow_held()`), the rest in "What was left out, and why". A note `words` stays in the fold: the person did not ask for the right.

## What if the publication of a draft is refused?
- When `ws_changes_input()` refuses it (a required field is empty), the draft stays. `ws_keeper_after_web_stays()` keeps the refusal in `error` of the applied new record: its card row says "It stays a draft and is not on the site: …", the run's record "Not published". Before, the card said only that a change was applied.

## What are an article and its publication called on the card?
- By the answer to the collection's Title field (`ws_assist_card_title_labels()`, `ws_assist_card_record_title()`), as far as the reader opens the record. Before, a new article went by its first answer, its section, and the publication by its reference code.

## Which runs does "In 7 days" count?
- Those that began in them (`runs` of `ws_keeper_figures()`, `site-keeper-summary.md`), one that waits for a person among them; before, "0 runs" stood beside one waiting. Nothing is added to `runs`: for a day one waiting run read "2 runs".

Tests: `tests/site_keeper_screen_test.php`, `tests/site_keeper_allow_test.php`, `tests/site_keeper_after_web_test.php`, `tests/site_keeper_running_test.php`, `tests/workspace_flow_assist_card_test.php`.

Related: docs/memory/workspace/keeper-setup-screen.md, docs/memory/workspace/site-keeper-after-web.md, docs/memory/workspace/workspace-flows-assist-card-rows.md
