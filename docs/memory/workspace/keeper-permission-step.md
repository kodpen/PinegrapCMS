---
name: keeper-permission-step
description: The step "Permission" of the Site keeper (site_keeper_allow.php): what a duty's card says, which act has a switch, what "Allow and start" sends and refuses, a duty that does not start
---

## What does a duty's card say?
- "What I do", "When I wake", "What I read", "What I propose, and you decide", what it reads outside the site, how it tells, where the duty's words go. "In the Workspace" says where its new tasks and notes stand and that an event visitors would see waits (`undo-new-task-note-event.md`). A duty that only looks says "Nothing. I only look and tell you."
- Whatever a plan can hold is drawn: a new right gets its place in `ws_keeper_allow_duty_html()` in the same PR, or a person allows it unseen (`tests/site_keeper_allow_test.php`).

## Which acts have a switch?
- Everything it does by itself, with the person's own words that asked for it, on (off where the same words stood without it, `site-keeper-plan-stands.md`): an area it changes at once (off: it proposes), publishing (off: a draft), each change that stands by its name. A switch only takes.
- "May change the site, answer and publish after reading from outside" is last and off: only a person turns it on (`ws_keeper_person_switch()`), and its line says that such words can lead to a change, an answer or a published comment nobody has read; a new page waits for a person either way. Under it stands the list of single changes made after such words all the same, a switch each, on (`ws_keeper_allow_alone_html()`, `site-keeper-alone-list.md`).
- Each connected service has a switch of its own, off (`site-keeper-services.md`).
- Publishing, what weighs more, that switch and the list stand on the warning tint.

## What is always in the open?
- "It never touches these, whatever is allowed" (`ws_keeper_never_topics()`), and, while `WS_SITE_KEEPER_ALONE` is false, that for now every change waits on a card.
- "Follow the news" says both ends of its day: a wake that finds nothing costs nothing, one that does a run, and the day if every wake does (`ws_keeper_allow_news_html()`). A duty that does not fit the day names the setting that raises it, "Its share of the day, in percent".
- A duty that does not fit into the keeper's share of the day (`fits`, laid against `ws_keeper_allowance()` at "Continue") says that it will not run every time.

## What does "Allow and start" send?
- Panel action `ws_site_keeper_allow`: the proposal's mark and the switches, never the plan. Addresses and channel typed on the step are put under a new mark first (`ws_keeper_propose()`), without asking the assistant again.
- `ws_keeper_allow()` asks again who runs (`ws_site_keeper_assistant_refusal()`), where it reports, and whether the assistant is allowed in that channel (`ws_site_keeper_channel_assistant_refusal()`).

## What if a duty is allowed and does not start?
- `ws_keeper_allow()` answers `stopped`, duty key => why, and the step shows it; else the screen says "set up" over drafts.

## Where is "Do not touch"?
- First the site's list, read only; a duty only adds to it (`workspace-flows-assist-do-not-touch.md`).
- A fold a duty with the four lines of `ws_keeper_touch_lines()`, each on until a person turns it off for that duty (`on.touch`); one turned on again goes as `off.touch`. A line that holds back a change the duty has by its name (`product.update.price`) says so, and the fold stands open (`ws_keeper_allow_touch_held()`). "Permission" on the running screen names what is not touched.

## Why did "Allow and start" say that the plan had changed, when nobody changed it?
- A name cut at 80 characters kept the space it was cut at and lost it at the next reading, so the plan no longer had its mark and could never be allowed. `ws_scheduled_draft_line()` and `_text()` trim after the cut. Two readings must give the same.

Tests: `tests/site_keeper_allow_test.php`, `tests/site_keeper_permission_test.php`.

Related (docs/memory/workspace/): keeper-permission-while-proposing.md, keeper-setup-screen.md, site-keeper-permission-kept.md, site-keeper-gate.md
