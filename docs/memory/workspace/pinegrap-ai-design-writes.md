---
name: pinegrap-ai-design-writes
description: PP4f design writes: change kinds page_restore, bundle_publish and page_times a person presses every time (person_only), and ad, ad_region, auto_dialog, common_region; rights, holds, card, ids
---

## What do they add?
- Kinds of `ws_change_types()` from `ws_ai_dk_kinds()` (`includes/workspace/ai_design_kinds.php`) and `ws_ai_dp_kinds()` (`ai_design_part_kinds.php`), joined through `ws_ai_content_kinds()` (PR #18044). Claude and an application propose the same kinds.
- `page_restore` (update, the id is the page's; `revision`), `bundle_publish` (update; `published` true), `page_times` (update, the page's id; `publish_at`, `unpublish_at` as YYYY-MM-DD HH:MM in the site's time zone, "" for none).
- `ad`, `ad_region`, `auto_dialog`, `common_region` (create, update, delete), checked by the prepare step of their Site API route (`ws_ai_dp_prepare()`) and saved by the function route and screen share.

## Who presses, and why does no leave or flow apply the first three?
- Architect (2026-12-22): a restore and a bundle's publish are applied by a person every time, never by the assistant, a leave ("For this job") or a flow.
- The kind's `person_only`, read by `ws_change_person_only()`: `ws_change_apply()` refuses an apply at once (leave, agent's tier, job), `ws_change_write()` a write as a job (flow, scheduled change, bulk), `ws_api_proposal_decision_gate()` every OAuth connection and key. The card is `alone`, outside "Apply all".
- The person who asked presses, as on every card, while they are an administrator or a designer (`designs` right). Another reader gets no button and the reason.
- The Flows canvas leaves them out (`ws_change_flow_kinds()` in flows.php). `ws_scheduled_change_skipped()` names them, so a flow sent over the API is refused too (PR #18170).

## Which holds are asked?
- When proposed and again at the press, in the screen's words: the page open in the editor, a prototype's approval, an experiment, a bundle's page published by hand since its copy ("Replace anyway" / "Leave out" are chosen on the Bundles screen only).
- A held press leaves the card waiting: nothing was written and the hold ends by itself. Of other kinds a refused press turns failed, except where the record is in the Recycle Bin (`assistant-card-record-binned.md`).
- Stale: a publish since the proposal (the newest revision moved), another set of pages in the bundle (`from_pages`, change_moves.php).

## Which writer?
- `pg_page_rewrite()` and `pg_page_revision_restore()` (includes/fn/page_revisions.php), shared with `POST /design/pages/{id}` and its restore route; `pg_page_bundle_publish()`.
- A restore first records the stored layout when no revision holds it (`pg_page_revision_keep_stored()`: a designer's note is saved without one), so History can put it back.

## What does the card show?
- `ws_ai_dk_card()`: a restore, both revisions by number, date and author and that today's content stays in History; a bundle, its pages by title, ten and then the count; times, that a page on the site goes off it until its publish time.
- A waiting restore also names the shared components and files deleted since, which do not come back (`pg_page_revision_gone()`); times that have passed say that the page goes on or off the site as soon as they are applied (`ws_ai_dk_times_note()`); a dialog's shared component is named (#22705).
- `read_record` of an ad or a common region says when it gives only the start of the text (`shortened`, `note`), so the rest is not lost by a rewrite; a text over its limit is refused, never cut.

## How are the ids found?
- `search_records`: type `page_restore` with the page's id as the query gives its revisions; `bundle_publish`, the four parts; `design` gives the designs, and `read_record` of one its prototype's open comments and approvals.

## What does a leave apply at once?
- The four parts go back as they came (Undo). A region's new name (page styles place it by name) and every delete are asked.

Related: pinegrap-ai-overview.md, assistant-job-leave.md, docs/memory/designer/studio-assistant-design-routes.md, docs/memory/designer/release-bundle-publish.md
