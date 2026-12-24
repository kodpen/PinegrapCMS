---
name: record-update-time-and-video
description: News and Magazine articles: the office field "Updated at" (when it shows, the modified date search engines get) and the "Video address" field (YouTube, Vimeo); adding both to a running site by hand
---

## When does an article say it was updated?
- When the editor filled the office field "Updated at" (`updated_at`) and that time is later than the publication (#19355). A plain save changes nothing a reader sees.

## How does an article carry a video?
- By its "Video address" field (`video`): a YouTube or Vimeo address, drawn as the service's player on the article page (#19356). Rich text goes on printing no player (`platform/starter-blog-players.md`).
