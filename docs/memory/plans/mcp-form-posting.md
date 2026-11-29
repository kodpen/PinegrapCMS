---
name: mcp-form-posting
description: Plan (owner 2026-11-29): an assistant connected by MCP posts a form whole (a blog post with its cover) and replies to a submission: uploads, field facts, the record's frame; FP1 to FP7
priority: 6
---

## What is asked?
- Owner (2026-11-29, the architect's window): "mcp ile bağladığım claude uygulaması form alanlarını doldurup gönderebilsin. örneğin form gövdesi richtext editorse html giriliyorsa bunu görsün, sitenin o formunun bulunduğu çerçeve de kendisine gösterilsin, ve claude desktop uygulamasından kusursuz bir blog yayını geçilebilsin. bugün için bu iş için claude tarayıcı kullanmak zorunda ve zorlayıcı oluyor."
- And: "form alanlarının türleri ve desteklediği içerik türleri detaylı verilirse blog yayınları mcp üzerinden günlük tertemiz yayınlanır".
- And: "bir forma yanıt ekledik ama api tarafı yeterli mi? mcp den form a yanıt ver desem bu başarılı olur mu?"
- Built already: the field list with rich text, allowed HTML and length, pictures inside the body, publishing by the Status field, the `blog_post` prompt (`api/mcp-form-guidance.md`).
- Missing: an upload field cannot be answered, so a post gets no cover; the update refuses multi-choice, date and time fields; the field facts lack formats, a reference's target, help, upload limits; nothing tells where a record is drawn or what the filter removed; the reply has no route.
- No screen and no drawing: every step is the API's.

## Which rule holds after it?
- Whatever Add Submitted Form writes, the API writes, on create and on update; only a drawn signature stays refused.
- Before it writes, a client can read each field's kind, format, choices, limits and role, and the frame: the page a record is drawn on, the parts that show it in their order, and when a record counts as live.
- After it writes, the answer says what was removed from rich text and whether the record shows now.
- A reply to a submission can be sent through a person's connection under a scope of its own, by the panel card's own writer.

## What must it never do?
- Loosen the rich text filter for an API caller: the visitor profile stays (no `class`, `iframe`, `script`, pictures only from the site's host). Why: a connected assistant writes what an outside text tells it; the filter is what keeps that harmless on a public page.
- Send a reply with an application key, or by a second writer: only `pg_form_reply_send()` (`data/form-reply-rules.md`).
- Guess a fact of the frame: what the design does not state is null.
- Render a page on the server (it has no browser), mint a preview link that works without signing in, or change the schema.
- Take the visitor's road (`custom_form.php`): the routes stay staff's (`api/api-form-submission-writes.md`).

## Which steps? (tests red first; each waits for the one before it)
- FP1 (M) an upload field is answered with a file: create and update.
- FP2 (S) after FP1: the update writes what the create writes; both say what the filter removed.
- FP3 (M) after FP2: the field facts in detail.
- FP4 (M) after FP3: the frame, `forms_record_view`, and whether a record shows.
- FP5 (S) after FP4: the reply route.
- FP6 (S) after FP5: the `blog_post` prompt and the forms guide carry the whole road.
- FP7 (S) close-out after FP6: the lasting facts to `api/`, the live trial's list; this file and its three steps files deleted.
- Detail: `mcp-form-posting-steps.md` (FP1, FP2), `-steps-2.md` (FP3, FP4), `-steps-3.md` (FP5 to FP7).
- One worker at a time: every step changes `includes/api/resources/forms.php`.

## What is not covered?
- A picture of the page as the visitor sees it: the frame is facts and an address the person opens.
- A signature drawn through the API.
- Wider product and order tools: tried as jobs in a hunt first (`workflow/bug-hunt-areas-14.md`).

Related: docs/memory/api/mcp-form-guidance.md, docs/memory/api/api-form-facts.md, docs/memory/api/api-form-submission-writes.md
