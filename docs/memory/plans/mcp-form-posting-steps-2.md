---
name: mcp-form-posting-steps-2
description: Plan mcp-form-posting, FP3 (the field facts in detail on GET /forms/{id}/fields) and FP4 (the frame: GET /forms/{id}/record-view, tool forms_record_view, visible and preview_url on a record)
---

## Where is the plan?
- `mcp-form-posting.md`; FP1, FP2: `-steps.md`; the facts today: `api/api-form-facts.md`.

## FP3: what does a FormField gain?
- `format`: for a date `YYYY-MM-DD`, a time `HH:MM`, a number kind its decimals, an e-mail `email`; null elsewhere. Read from where the create's check holds them: one place.
- `multiple` (bool) for a choice field; `default` (the field's default value); `help` (the field's information text, tags stripped).
- `kind_target`: for a reference kind the form it points at `{form_id, name}`; for product and page kinds what an answer is (an id, an address name); null elsewhere. `child_form_id` for rows stays.
- `upload`: for an upload field `{types, max_bytes, image_only}` as FP1 enforces; null elsewhere.
- `role`: what the collection does with the field, where it says: `title`, `slug`, `status`, `publish_date`, `cover`, `summary`, `body`, `category`; null when the collection names none. Read from the collection's own settings, never guessed from a label.
- `writable`: `{create, update}`, false for a signature and for an office-use field the caller may not answer.
- A Status field's options also say which value publishes: `publishes` true on the option the collection treats as live.
- Every key is added to the OpenAPI schema and the MCP resource `pinegrap://forms/{id}/fields`; none is renamed or removed.
- Before it writes, the step lists in the PR which of these the tables hold and where; one it cannot read from a stored fact is left out and named, not invented.

## FP3: tests
- `tests/api_forms_test.php`: a field of each kind gives its facts; a classic form (no collection) gives null roles; `tools/check_api_schema.php` passes.

## FP4: what is the frame?
- `GET /forms/{id}/record-view` (`forms:read`, the form's folder rule), MCP tool `forms_record_view`. It answers:
- `page`: `{id, name, url_pattern}` of the record page (`api_form_record_page()`), null when no public page shows a record.
- `design`: `framework` and the page's design name.
- `parts`: the bound parts of the designed record view in the order they are drawn: `{field, role, element, heading_level, picture}`; `picture` gives the drawn width and ratio where the design states them. So an assistant knows the title is the page's `h1` and starts the body at `h2`, and how wide a cover is cut.
- `body`: the body part's column width in pixels where the design states it.
- `live_when`: the conditions a record needs to show in the lists and on its page, in words and as data (`[{field, is}]`, `publish_date` not in the future), read from the lists' filters.
- `lists`: the pages that list the form's records `{name, url}`.
- A fact the design does not state is null. A classic form answers `page` and nulls.

## FP4: what does a record say about itself?
- FormSubmission gains `visible` (bool: the record meets `live_when` now) and `preview_url`: the record page's address for a signed-in member of staff, the record's public `url` when it is live.
- No address that opens a hidden record without signing in. If the record page shows nothing of a draft to signed-in staff, the step stops and asks the architect; it does not add a preview mode.

## FP4: census first, tests
- The step first reads how a designed record view and a list hold their bound fields and filters (`designer/` memory on data binding and loops) and writes what it found into the PR.
- Tests: a collection with a designed record page, one without a public page, a classic form; `live_when` for a Status and a date filter; `visible` on a draft and a live record; the tool is listed (`tools/check_api_schema.php`).
- Memory: a new `api/api-form-record-view.md`.

Related: docs/memory/plans/mcp-form-posting.md, docs/memory/plans/mcp-form-posting-steps-3.md
