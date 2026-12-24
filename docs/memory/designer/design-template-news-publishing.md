---
name: design-template-news-publishing
description: News template publishing: who may submit, the three-row live rule, scheduling and search, where a draft could leak, search noise, structured data and feeds, author HTML, signed-in tips, e-mails.
---

## Who may submit, and how is an author let in?
- A member with view rights on `contributors` (Users, Private Content Access). Editors: role ≤ 2, or edit rights on `private` (inherited by `contributors`) plus "Reach the data submitted through forms" for Change Status.
- Tips and contact messages sit in `public` (visitors must send them), so a role-3 editor needs `public` ticked under Content and Forms (edit rights, `check_edit_access()`) to open a tip in the panel or answer in the inbox; the staff note says so.
- `my_account.staff_page_id = {{tab:my_articles}}` shows the author desk card, the only link there: the footer and the account menu are also seen by readers (403); `login_region.staff_page_id = {{tab:staff}}` the "Newsroom desk" link.

## What makes a piece public?
- Every public list, the ticker, most read and the article view carry: status = Live on the site; publish_date >= `2000-01-01 00:00:00`; publish_date <= current date and time.
- The second row: `prepare_sql_operation()` compiles `IFNULL(x,'') <= 'now'`, true for an empty time (API, import, a panel save). The desk list "Live, but no publication time" shows them; a test guards each row.
- Renaming a status option in the panel breaks the filters; change both.

## How does scheduling work?
- A future publish_date holds the piece back ("Scheduled to go live"). Lists, feeds and the sitemap compare with now per request (kept copies: `platform/record-live-time.md`); site search adds it at the next hourly index run (#19344).

## Where could a draft leak?
- Closed: lists, ticker and feeds by the live rule (feeds and the sitemap merge the detail view's filters); the article page by its record filters (404 + noindex); desk, My Articles and `submission` by private folders plus `submitter_only` / viewer filter; mail pages by `submitter_only`.
- A piece taken off the site leaves the search at once (`pg_search_items_open()`); pages that listed its headline match it until indexed again.
- Uploaded photos (cover, byline; folder `public`) open for readers once the piece is live ([[designer-form-uploads-for-readers]]); before that only the newsroom opens them, as the staff note says. Staff photos and tip files (`private`) stay closed.
- Search noise: the index takes each page's whole text with its widgets, so a headline in the strip or most read matches every page that showed it (follow-up: index no list output).

## What do the structured data and the feeds reveal?
- BlogPosting `author` is the byline (`schema_author = field:byline`; empty: the account's name); `datePublished` is the desk-arrival time. The desk note says so (#4584).
- RSS feeds order and date items by `submitted_timestamp`: a piece set live days later has the old pubDate. Open: #18887.

## What can an author's rich HTML still do?
- Sanitizing keeps `class` and `style`; `.pn-body{position:relative;contain:paint}` keeps a `stretched-link` or a fixed overlay inside the body box. An `<img>` from another site still loads for the editor.

## Is a signed-in tip anonymous?
- No: the record stores the member, the confirmation goes to the account's address, and the desk and `email_tip_new` show its username (`submitter`). The tips page says so. Signed out, no account is made.

## Which e-mails go when?
- Submit: `email_article_new` to the site address (with the note), `email_article_received` to the author. Tips: `email_tip_new`, `email_tip_received`.
- A message under the piece on `submission`: `email_desk_message` to the author and every watcher. Conversations: `email_reply`.
- Reader comments are held; approving one (`edit_comment.php`) mails `email_reply` to the author (unless they wrote it) and to watchers, the commenter too ([[comments-moderation-counters]]).
- No "published" e-mail (no status-change hook): the editor writes "It is live" under the piece.
