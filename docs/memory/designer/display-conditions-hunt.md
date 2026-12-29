---
name: display-conditions-hunt
description: Bug hunt of the display conditions outside widgets (visit facts, audience, page record) (2026-12-17): two faults fixed, what read clean, what was left
module: page_facts
---

## What was fixed?
- An element outside a widget whose rows read only visit facts, audience tokens or the page's record, but could not be evaluated (a compared text left empty, an unknown operator or join, a later row without the first), was drawn unmarked for every visitor. Now it is drawn nowhere, as inside a widget: `pg_page_fact_unreadable()` in `_render_tree_node()`. A row on any other value still draws as before; a node holding a required form control still always shows.
- Record value placeholders (`{pg-rv:…}`, `{pg-ru:…}`) were filled over the whole drawn page, so the same text typed by a visitor into anything a widget prints (a comment, a form answer) was filled too.
- Now a page pass marks the design's placeholders with a per-request mark (`pg_page_record_mark()`, `pg_page_record_nonce()`): `get_page_content()` marks what is drawn when it opens the record slot (body, style, shared components); `_pg_shared_tree_html()` marks a component drawn while a pass is open (`pg_page_record_pass_open()`).
- `pg_page_record_fill()` then fills only marked ones; an unmarked one stays as typed.
- Stored bodies keep the unmarked form; nothing needs a resave.

## What read clean?
- Storage: `pg-pf` markers in stored and translated bodies, ids from spec and node, nested and sibling spans, an open marker without its close.
- Evaluation: All/Any join, operators, a form record field the record lacks, e-mail / search index / SEO score as no visit (signed out, empty cart, audience '').
- Page cache: signed-in and cart sessions bypass; country/device copies keyed the same at store (`get_page`) and at lookup (the router has `includes/geo.php` through `waf.php`); returning, UTM and experiment answers personal; audience kinds read from every span; `Cache-Control: private` on a varied page; `pg_ret` does not make a page personal.
- Converted common regions and designed pop-ups decided inside the pass (`pg_common_region_component_finish()`).
- A deleted contact group reads '' (not in the group); the editor lists only existing groups.

## What was left?
- An experiment condition reads the visitor's `pg_exp` bucket even after the experiment ended or was deleted; whether it should read '' then is a product question.
- A row may still be saved with an empty compared text; the panel and the canvas chip say the page shows the element to nobody (`december-studio-walks-left-untried-hunt.md`).
- Preview as was read by its own hunt (#16043).
