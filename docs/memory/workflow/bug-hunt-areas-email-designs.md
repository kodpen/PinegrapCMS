---
name: bug-hunt-areas-email-designs
description: The bug hunt of e-mail designs (2026-12-06): includes/fn/email_designs.php read, two faults fixed (no unsubscribe link, a name the save refuses), what read clean
module: email_designs
---

## Which area was hunted?
- E-mail designs in `includes/fn/email_designs.php`: the mail block looks and `pg_mail_block_inline()` (against `_sdMailInline()`), the starter tree and frame, the page name, the editor ids, the private folder made on first use, the footer fill and address, the palette colours, and where the campaign body uses them (`pg_email_campaign_design_body()`).

## What was fixed?
- A design whose Footer block lost its Preferences and Unsubscribe links was stored with no unsubscribe link at all: the mark `data-pg-mail-footer` alone left the fixed campaign footer out. Now the fixed footer stays unless a `#pgmail-preferences` or `#pgmail-unsubscribe` link is left (`pg_mail_footer_has_unsubscribe()`), and the design's footer is still filled (`designer/email-designs-parts.md`).
- The first free name of a new design ("e-mail-design", "-2" …) was checked against pages only; a file, short link, root folder or language directory of that name made the first save fail with "The page name … is already in use." It now skips those as the save does (`pg_designer_page_name_taken_elsewhere()`, `pg_tr_is_reserved_name()`).

## What read clean?
- The look map and its canvas twin (the test compares them), the inline order (own style wins), `pg_email_design_tree_ids()` (ids kept, new ones past the highest), the folder check (deleted or in the bin: a new one; the bin ids are ints, the strict `in_array` holds), the footer link and address regexes after the tracking codes and absolute links, `pg_mail_footer_address()`, the palette vars (`--pg-on-primary` included).

## What was left, and why?
- `pg_email_site_palette()` reads the home page without leaving binned rows out, as `get_page.php` does; sending a page to the bin clears its home flag, so no case was found where it matters.
- Two first uses at the same moment can each make an "E-mail designs" folder; the second id is the one kept. Not met in use.
