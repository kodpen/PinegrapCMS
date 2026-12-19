---
name: designer-content-translation
description: Which texts of a designer node enter the site translation (pg_tr_node_fields()), visible text kept in an underscore prop such as _labelDetail, and form records translated through translate_records.
---

## Which texts of a node are translated?
- `pg_tr_node_fields($type, $props)` (`includes/translate/extract.php`) decides once, for extraction and render alike, which props carry words and in which format: a content node's `text` is inline markup, everything else plain text; a prop bound to data is a sample and is skipped; `pre`/`code`/script-like tags and form values are left alone; attributes with words (`title`, `placeholder`, `aria-label`…) count too.
- Every tree (page body, shared component, system widget) goes through `_render_tree_node()`, which reads the translated props (`pg_tr_props()`) before bindings replace a bound prop with its token.

## Is a widget condition's compared text translated?
- Yes, when it is words: the field `_cond:show_if` (`_bindParams.show_if.value`, read and written by `pg_tr_field_get()`/`pg_tr_field_set()`), read in the page's language before the condition (`pg_tr_condition_props()`); the editor lists it in `_sdTrCandidate()` and `_sdTrFieldLabel()` ([[widget-condition-panel]]).
- Never for a code: numbers, the tokens of `pg_sw_cond_code_tokens()` and every audience token (`pg_audience_token_kind()` not empty: device, country, UTM source/campaign, experiment version, group), in `pg_sw_cond_operand_is_words()` and in the editor by `_sdAudienceToken()` in `_sdTrCandidate()`.
- Before #16961 an audience compared text was listed, "phone" became "telefon" on the translated page and the condition never matched ("is not" showed to everyone). A translation already saved for such a value is no longer read: the render compares the original value (`tests/audience_condition_translate_test.php`).
- `pg_tr_condition_props()` loads the subsystem (`pg_tr_load()`) before it asks `pg_tr_node_fields()`: the renderer calls it before `pg_tr_props()`, so a conditioned node drawn first on a request in another language (an AJAX widget answer with `pg_lang`) stopped with "Call to undefined function pg_tr_node_fields()" (bug hunt, `tests/translate_condition_props_test.php`).

## What about visible text kept in an underscore prop?
- A visible text in a `_` prop (the catalog link's `_labelDetail` / `_labelExpand`, one picked per row by the renderer) enters the translation only once `pg_tr_node_fields()` lists it, and a renderer that reads it during the binding pass reads it through `pg_tr_text()` (`_apply_catalog_listing_bindings()`).
- The editor's twin lists the same props: `_sdTrCandidate()` (whether a node gets the Translate section) and `_sdTrFieldLabel()` (the name of each field). A new such prop goes into both sides.

## How are form records translated?
- A `form_list_view` / `form_item_view` widget with `translate_records` on includes its form's records: `pg_tr_extract_form_records($form_page_id)` (`includes/translate/content.php`) stores the text boxes and text areas of every complete record (owner type `form_records`, in the Forms group of the Translations screen); a form no widget includes any more keeps none.
- At render the widget passes the raw values through `pg_tr_record_fields()`, before it escapes them and turns line breaks into `<br>`.

## Can a caller load extract.php alone?
Yes. `pg_tr_node_fields()` needs `pg_tr_worded_attrs()` and `pg_tr_input_value_is_label()` from `includes/translate/content.php`, so `extract.php` loads it itself (guarded by `function_exists('pg_tr_worded_attrs')`).
Before PR #14986, the Studio Assistant (`pg_design_ai_node_words()`), which loads only `extract.php`, died with "Call to undefined function pg_tr_worded_attrs()" on any page with an `alt` or `placeholder`: no proposal could be stored (#14983). Test: `tests/translate_extract_alone_test.php` (fresh process).

Related: docs/memory/core/software-text-in-site-languages.md
