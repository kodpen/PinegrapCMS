---
name: widget-translated-by-default
description: When a new form list or form item view widget comes with "Include the contents in translation" on: the one rule and its designer twin, the places that write the key, what a missing key means
module: collection_pages, designer
---

## Which new widgets come with the switch on?
- Owner (2026-12-30, poll 13553): on for newly added ones, never for the widgets a site already has.
- Architect (2026-12-30): a Form List View or Form Item View widget whose form is marked "Use as a collection" and that does not show each person only their own records (`access_control` is not `submitter_only`). In every other case the key `translate_records` is not written.
- Why a collection: its records are what the site publishes; other forms hold what visitors wrote, which should not go to a translation engine.
- A list narrowed by `viewer_filter` ("only the viewer's own") is not left out: the rule names `access_control` alone.

## Why does the staff directory of a ready design come with the switch off?
- Architect (2026-12-30): every widget of a ready design's staff directory form comes without the key, on the members' page and as the team on an "about" page alike. The owner's decision was about content such as a blog; the directory is a contact list for members, and nobody chose to send its names and phone numbers to a service. Who wants it turns the switch on.
- It is known by its form's page key, `staff_entry` in every design, never by the form's name ("Staff Directory", "Magazine Directory", ...). A new design keeps that key. The one place is `pg_tr_template_record_widgets()`.
- People in a public collection (team, artists, trainers) are content and come on. A `translate_records` value written in a design wins over the rule, for the directory too.
- The designer's rule for a widget added by hand does not know the directory: a new list of that form comes on.

## Do lists on staff and members' pages come on too?
- Yes, when their form is a collection (`staff_all`, `my_posts_list`, ...). Including a form is a matter of the whole form: one widget with the key sends every complete record (`pg_tr_record_forms()`), so a list behind a sign-in adds no text when a public widget of the form has the key. In the ready designs each such form has one.

## Where is the rule?
- `pg_tr_new_record_widget($config, $collection)` (`includes/translate/content.php`); its designer twin is `_swNewRecordWidget()`. One table of cases runs both.

## Who writes the key?
- The designer when the widget's form is chosen or changed (`_swFormBound()`): the old form's setting goes and the new form's rule applies. Choosing the same form again keeps a switch set by hand.
- The designer's two roads that make a list with its form already chosen: the Assistant's bound list (`_swBoundListConfig()`) and "Add the list of …" on a record view (`_swRowsListConfig()`).
- The list page and record page made with a collection (`pg_coll_pages_check()`).
- The ready designs, while a shipped file is read (`_pg_tpl_builtin_load()` calls `pg_tr_template_record_widgets()`): the design files do not carry the key, and a new design needs nothing. A site's own saved templates are left as they were saved.
- "Use as a collection" turned on from the widget's own "Collection" row: that widget only. No other widget of the form changes, and turning the collection off leaves the key.

## What does a missing key mean?
- Off, as before. No default is read when drawing, no migration writes one, and a widget of a running site changes only by hand.
- The key is written whether or not the site has a second language; it works once one is added. The panel shows the switch only on a site with other languages.
- Changing "Access control" to "The submitter only" later does not take the key away: the switch is then turned off by hand.

Tests: `tests/widget_translated_by_default_test.php` (the rule, both twins, the two pages, every ready design).

Related: docs/memory/designer/designer-content-translation.md, docs/memory/ui/translations-screen-records-left-out.md
