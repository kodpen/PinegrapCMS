---
name: api-drawer-refused-save
description: An application's window in Application Access after a refused Save: reopened on the fault's tab with what was typed, the sentence under the faulty field, rejected IP chips marked, the focus there
---

## What does a refused drawer Save show?
- The error, and the same window open again on the tab of the fault (General for name, description, IP list, rate, with Advanced unfolded for the last two; Permissions for Send e-mail without approval), with every typed value of every tab; the head keeps the saved name (#16364). Before, it closed and the typed values were lost.

## How are the typed values handed back?
- `api_app_drawer_typed()` (`includes/api/app_drawer_view.php`, pure) keeps only the window's own fields, cut to 5000 characters; no secret or token is ever handed back. Session `api_drawer_typed`, read once, as the AI agent tab's `api_agent_typed`; the script opens `openApp(id, {tab, fold, focus, typed})` over the saved row (`tests/api_app_drawer_typed_test.php`).

## Where is the refusal's sentence written?
- Inside the window, under the field it names, with the look's field error (`pgFieldInvalid(field, true, sentence)`): red edge, the sentence below, `aria-describedby`. The page's notice stays where it is, no copy in the window. Before, the sentence was only in that notice, hidden behind it at 390 (#16453).
- `api_app_drawer_refused($app_id, $post, $fault, $message, $rejected)` hands the sentence (plain text) and, for the IP list, every rejected value (`api_app_ip_allowlist_bad_all()`); the sentence names the first. Rejected chips take `theme-danger`; the chip box takes the red edge (`.tagin.is-invalid + .pg-chips`) and the sentence sits under the box (`pgPutFeedback()` puts a chips field's message after `el.pgChipsBox`, and `pgFieldAria()` ties it to the box's typing input too).
- Send e-mail without approval is a switch at the end of a `.pg-card-inner-row`, no `.form-field`: it names its text column (`data-pg-feedback-in`, `ui/row-end-switch-feedback.md`), so `pgFieldInvalid()` writes the sentence under the label and meta line, in the window (`d_`) and in New application (`n_`) alike (#16503).
- The mark, sentence and chip tone go on the field's first change (a chip added or removed, typing, the switch) and when another application is opened. A refusal naming no field is written at the top of the window's body.

## Where does the focus go?
- To the faulty field once the window is open, scrolled into view (`api_app_drawer_fault_field()`): Name, Description, the IP chips' typing box, Rate limit, or the Send e-mail switch with its fold opened. It stayed on Name, the window's first field, and the IP list sat below the fold at 390. (#16433)

## Why are the permission counts recounted in openApp()?
- The picker (`assets/js/api_app_access.js`) recounts after a change, click or key; `openApp()` sets the radios without one, and the reopen on page load has none, so "0 / 38 chosen" showed until the first click (#16424). `openApp()` calls `pgAppAccess.refreshAll()`.

## What if a ticked mailbox was removed before Save?
- It is not handed back (`$box_ids`, the boxes that exist now), and the mail section's `set()` (`app_mail_send_view.php`) drops unknown ids too: with none left the switch reads Off and Save asks for a mailbox again. It stayed on with a blank mailbox name, the hidden field posted the removed id and Save was refused again (#16425).

Related: docs/memory/api/api-settings-hunt.md, docs/memory/api/app-mail-send-screen.md
