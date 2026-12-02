---
name: bug-hunt-areas-10
description: The owner's order of 2026-11-29 for the end of the work: hunts beside the plan steps, one round of 30 once no step is left, then the sessions end; the code areas named
---

## What did the owner ask?
- Owner (2026-11-29, about 04:20 Istanbul, in the architect's window): "eğer plan adımı kalmazsa toplamda 30 işçilik hata avı ve arayüz inceleme turu ardından koordinatör, sen ve pr merge zamanlama ve yoklamaları kaldırır uyursunuz."
- Owner (2026-11-29, agent channel message 15751): "önce bu işleri bitince adım kalmazsa hata avı ile 30 adım kuralım geçerli. aksi takdirde planlar ve yeni girenler bitsin. işler sürerken de hata avı açılabilir 30 hata avından sayılmaz".

## How is it read? (the architect's reading, not his words)
- Plan steps and open `bug` issues go out first, the Prototype view's two plans among them.
- A place of the coordinator's ten that no step or issue fills may take a hunt from the lists while the work goes on; these are not counted.
- When `php tools/free_work.php` lists no step that can be given out and none runs, one round of 30 hunts starts inside the ten places: areas no hunt has read, the screens of `bug-hunt-areas-11.md` first. A hunt that ends is not replaced beyond the 30; a step that becomes free goes out before the next area.
- With fewer areas left than the round needs, the coordinator picks more itself (`bug-hunt.md`).
- The round holds until the sessions end; hunts beside the work follow `bug-hunt.md`.

## How does it end?
- The coordinator, when the 30 have ended and none of its workers runs, removes its timers and waiters, says so in the channel naming the architect and the merging session, and ends.
- Then the architect closes its request waiter. The merging session ends last, when no `ready` PR is left.
- What the owner answers after that waits in the request queue until he wakes a session from its window.

## Which code areas? (one area, one worker, one PR; scripts in `assets/js/`, modules in `includes/fn/`)
- `first-sign-in` (FD1, FD2): `includes/install_first_sign_in.php`, `install_first_day.php`.
- `daily-work` (DW1 to DW3): "Mark as shipped" and `pg_order_shipped_mail_ready()`, the "Running low" view of `product_list.php`, `blog_form.php`.
- `document-head` (DH1 to DH6): `pg_doc_head.js` and what each window passes it.
- `accounting-sync`: `accounting_sync.php`, `_log.php`, `_xero.php`, `_quickbooks.php`, their providers.
- `sheet-editor`: `office_sheets.php`, `office_format.php`, the sheet parts of `office.php` and `pg_office_view.js`.
- `site-from-brief`: `site_brief.php`.
- `person-status` (PS1 to PS4): `person_status.php`, `includes/workspace/api_person_status.php`.
- `agent-memory-search`: `includes/workspace/channel_memory_search.php`, `api_memory.php`, `channel_agents_panel.php`, `channel_activity.php`, `api_channel_reads.php`.
- `designer-compare-live`: `style_designer_compare.js`, `pg_compare_look.js`, `pg_compare_changes.js`.
- `designer-image-focus`: `style_designer_focus.js`, `pg_image_focus.js`.
- `designer-accessibility-style-guide`: `style_designer_accessview.js`, `design_style_guide.php`.
- `options-panel-states`: `pg_option_states.js` and the other pure parts the census steps split out.
- `workspace-my-tasks`: `workspace_my_tasks.js`, the task parts of `includes/workspace/actions.php`.
- `settings-folds`: the `*_settings_fold.php` modules and what their panes print from them.
- Once its plan's steps have landed: `form-reply` (`form_reply.php`), `sales-channels-global` (`connectors/tiktok_shop.php`, `amazon.php`, `etsy.php`, `ebay.php`), `prototype-view` (PM and PF steps).

## What is left alone?
- `style_designer.src.js`; while the Prototype view's steps run `pg_proto_hotspots.js`, `pg_graph_canvas.js`, `prototype.php` and `includes/fn/prototype*.php`; the files of an open PR. A fault there is a `bug` issue.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-11.md, docs/memory/workflow/bug-hunt-areas-9.md, docs/memory/workflow/bug-hunt-areas-7.md
