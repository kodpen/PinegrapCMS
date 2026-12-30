---
name: widget-translated-by-default
description: When a new form list or form item view widget comes with "Include the contents in translation" on: the one rule, the four places that write the key, what a missing key means
---

## Which new widgets come with the switch on?
- Owner (2026-12-30, poll 13553): on for newly added ones, never for the widgets a site already has.
- Architect (2026-12-30): a Form List View or Form Item View widget whose form is marked "Use as a collection" and that does not show each person only their own records (`access_control` is not `submitter_only`). In every other case the key `translate_records` is not written.

Related: docs/memory/designer/designer-content-translation.md, docs/memory/ui/translations-screen-records-left-out.md
