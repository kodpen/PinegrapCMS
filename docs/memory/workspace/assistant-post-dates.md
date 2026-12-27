---
name: assistant-post-dates
description: Which blog post is the last one for an assistant (#21874): read_posts orders by the date the site's own list is ordered by, not by the record's id; live, scheduled and draft marks, the query's cost
---

## Which post does an assistant name as the last one?
- The first of `read_posts`: the live posts newest first by the date the site's own list of them is ordered by (`includes/workspace/ai_post_dates.php`). Before PR #21857 it was the record with the highest id, so on a site whose posts were stored out of order (imported, a template's) the oldest was offered for a deletion.
- `find_post_homes` and `draft_post` name no last post.

## Where does that date come from?
- `ws_ai_pd_lists()` reads the orders of every public list of the form: the designed list widgets (`order_by_field`, `order_by_2_field`) and the classic form list view pages. `ws_ai_pd_pick()` takes, in this order: a date field a list is ordered by first, the moment sent, a date field that only breaks a tie ("most read"), else the moment sent. Of equals the more used one.
- Only an order that runs down counts: a list of coming events runs up and names no newest one.
- A post without that date stands last, as on the list. Equal dates: the moment sent, then the id.
- Not the feed's date (`ws_flow_records_date()`), which is the later of sent and live.

## What does the answer say?
- `date` on each post, `mark` "Live" (`drafts`: "Scheduled" or "Draft"), and `order`: which date it is, that the first is the last post and a scheduled or draft one never is.
- The drafts and the sent posts that do not show share the room by half, so many drafts never hide the scheduled ones (`ws_ai_draft_reads_shared()`).
- "Live" is what the page shows now: a list and record view with no "date at most today" filter shows a post of a coming date, and it is live there.

## What does the order cost?
- One query over the form's own records, the date read by the index `form_id_form_field_id`; the live filter stands in the query (`api_form_visible_clause()`), so scheduled posts never use up the rows. With 5,000 posts: 35 ms the query, 90 ms the whole read; with 15 posts 55 ms (sandbox, 2026-12-27).
- Only the posts taken are read whole, by `forms.submission_get` in the asker's rights.

## What still goes by id?
- `forms.submissions` of the Site API and MCP (`sort=newest`), so Claude's own list of a form's records, and `read_module` form_submissions.

Tests: `tests/workspace_ai_post_dates_test.php`. Related: [[assistant-post-change]], [[workspace-ai-post-tools]], [[assistant-reads-drafts]]
