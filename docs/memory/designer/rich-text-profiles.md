---
name: rich-text-profiles
description: pg_sanitize_rich_text() profiles: visitor (default, site output), staff (the shared allow-list), editor (staff with marks as typed); what each drops and who passes which.
module: editor
---

## Which profiles does `pg_sanitize_rich_text($content, $profile)` have?
- One allow-list (`includes/fn/editor.php`): script-like elements, event handlers, data-*, `javascript:`/`data:` addresses and CSS with `url()`/`expression` go in all. An `id` (or an `<a name>`) is printed under the prefix `t-` ([[rich-text-marks]]).
- `'staff'`: that allow-list, unchanged (class, any safe style, rel, outside images stay).
- `'editor'`: `staff` with marks and the links to them as typed; for the staff's editor and what staff store, never printed.
- `'visitor'` (the default; an unknown name is visitor too) adds:
  - `class` removed (no Bootstrap `fixed-top`, `position-fixed` overlays).
  - `style` rebuilt from text formatting only (`_pg_rich_text_visitor_style()`): colour, background colour, font, text align/decoration/transform/indent, line height, vertical align, left/right margin and padding (editor indent), list style, direction, border. Position, z-index, display, width/height and the rest drop; so do negative lengths and viewport units (vw, vh, vmin, vmax). No declaration left: no attribute.
  - a link that leads out of the site gets `rel="nofollow ugc noopener"`; no link keeps a `rel` of its own (`_pg_rich_text_link_leads_out()`: judged as an image below; a mark, `mailto:` and `tel:` lead nowhere). Before #24205 links inside the site were marked too.
  - an `img` is removed unless `_pg_rich_text_image_is_local()`: relative, `{path}`, or http(s) on `HOSTNAME_SETTING` (never the request Host). Protocol-relative (`//`, `/\`), user information and other schemes are outside; an empty `src` too.
  - `{path}` (and libxml's `%7Bpath%7D`) is judged as `/`, the way page output replaces it (the site path starts and ends with a slash): `{path}/host/a.png` or `/{path}host/a.png` becomes `//host/a.png` and is outside. Symptom fixed (a bug hunt PR): such an address passed as local and the visitor's image loaded from another server.
- Decided by the owner on 2026-10-28 (security audit item 8, `workflow/decisions-made-product-39.md`): visitor HTML could restyle or cover the page and call outside servers.

## Who passes which profile?
- Staff: `edit_field.php` and `view_fields.php` (information text), `includes/api/resources/calendars.php` (API event description).
- Editor: Edit Submitted Form (below), a record's older version, an imported record.
- A record's text printed on the site takes the profile `pg_record_rich_text_profile()` names, `'staff'` for a record the team wrote ([[rich-text-team-record]]).
- Everything else printed on the site or stored from a visitor keeps the default: a form's prefill and save, cart/express order fields, product, shipping and billing form answers, the signed document.
- A new panel screen that prints staff-written HTML passes `'staff'`; a site screen that prints a record asks the function above.

## What does the submitted form editor do with a stored value?
- `edit_submitted_form.php` runs a rich text area's stored string through the `'editor'` profile before `prepare_rich_text_editor_content_for_output()`. It covers `standard` rows that were never filtered: answers saved before the field became rich text, and API writes. Symptom fixed: such a row loaded raw into the staff editor, which parses it as HTML.
- The staff save path (`includes/forms/submitted_form_form.php`) is unchanged.
- A video put in with the media button was saved, printed nowhere, and gone with the next save, without a word. The screen offers no media button now (`get_wysiwyg_editor_code()`, `$media` false) and says under the editor what the site leaves out (#19344).

## Tests?
- `tests/rich_text_profiles_test.php`; `custom_form_rich_text_test.php` covers the shared allow-list, `rich_text_record_test.php` the links.
