---
name: workspace-flows-assist-ready
description: "Ready instructions" over the assist box's instruction and the nine flow templates with the box (gallery group "Ready flows with an assistant"): what each does, when one is offered (AB20, #13942)
---

## Where is it?
- `includes/workspace/flow_templates_assist.php`: `ws_assist_ready_instructions()`, `ws_flow_templates_assist($fill, $days)` (pure, joined at the end of `ws_flow_templates()`), `ws_flow_templates_assist_fill($viewer)` (passed as `assist` by `ws_flow_templates_for()`). Tests `tests/workspace_flow_assist_ready_test.php`.
- The menu: `assets/js/workspace_flow_assist_ready.js` (`PGWsFlowAssistReady.attach()`, bundled in `workspace_flow.min.js`), called by `assistReady()` under the instruction field.

## What is "Ready instructions"?
- A ghost button "Ready instructions" on the instruction's name line (Job tab), beside the field's "Add a value". It opens a list of five rows with a sign: Update a blog post, Write the missing translation, Correct the SEO title and description, Draft a reply to a comment, Propose a redirect for an address not found; under them "The chosen text is written into the instruction; then change it by hand."
- A pick replaces the instruction. A text of the person's own (not empty, not a ready text as written) is replaced only after "Replace the instruction you wrote with this ready text?".
- The texts are `lang()` sentences that name no site, served as `ready` (`ws_step_assist_form()`).
- Four texts need a job "Over a list": workspace-flows-assist-ready-needs.md.

## Which templates, and when is each offered?
- Category `assist` "Ready flows with an assistant" (`ws_flow_template_categories()`). None while `assist` is null: no jobs' tables, the site's jobs off or its highest level "Reads", a role the site leaves out, or no assistant the person may use (Pinegrap AI first).
- `assist_blog_upkeep` Daily blog upkeep: working days 09:00, the first collection with review dates (`review_due`), Blog and collection records; a summary e-mail (a notify when the person has no address) on Made changes.
- `assist_translations` Complete missing translations: Mondays 09:00, Pages with "Translation missing"; only while the site has a target language.
- `assist_translate_announce` Translate and announce a new post: daily 10:00, a collection with "New since the flow was published" and "Translation missing"; on Made changes "New on the blog: …titles" goes to the channel.
- `assist_seo_weekly` Weekly SEO correction: Mondays 10:00, Pages with SEO problems, Page information.
- `assist_comment_replies` Reply drafts for comments: hourly, Comments "Unanswered".
- `assist_not_found` Addresses not found: Mondays 11:00, "Asked for at least N times", Redirects.
- `assist_event_page` Event form and page (AB26, #13993): started by hand, one job, the event's details typed into its instruction; Creating forms and fields and New page propose (the page needs the box's template page, chosen after).
- `assist_product_texts` Refresh product descriptions: monthly, one job, Products and stock, for who reads products.
- `assist_page_review` Page review day: the event `content.review_due`, one job, Page text, Blog and collection records and Review dates. The event comes for a page and for a record, whose words are in the records area.
- A template is left out while an area it proposes in is not ready (`ws_assist_area_rows()`) or its source is not among the person's `ws_assist_sources()`.

## How is the box set?
- The areas it needs at "Proposes", every other area "Reads"; none applies. Daily blog upkeep and Event form and page also make (`makes`) and end with one sentence: a free photo where the picture is missing. Refresh product descriptions puts none: a stock photo shows another product. "No card when there is nothing to do" on. The setup asks the report channel, the start's time and the summary's address.

## Why do two of them start on a time?
- The drawing shows "Event: record published" and "Event: new comment"; the catalogue has neither, so those two run daily and hourly.
