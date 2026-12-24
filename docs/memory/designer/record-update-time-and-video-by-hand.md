---
name: record-update-time-and-video-by-hand
description: How a running News, Magazine or other designed site adds "Updated at" and a video to its articles by hand in the Page Design Studio; template updates never change a running site
module: record_video_update
---

## Does a running site get the two fields?
- No. A template is copied when it is opened; a running site keeps its own form, pages and articles, which its owner may have edited. There is no upgrade step. The field kinds themselves come with the update, so both can be added by hand ([[record-update-time-and-video]]).

## How is "Updated at" added?
1. Page Design Studio, the page that holds the article form (News: Submit an Article). Add a Date and time field, name `updated_at`, and switch on "Hide from the visitor (staff only)".
2. In its Form Field section switch on "Tells when the record was updated" and choose the publication field under "Later than".
3. On the article page, inside the article's widget and beside the publication time: a box with the word "Updated:" and a text element. Bind the text to the new field, turn on "Hide when empty" for the box and "Value of the box around it" for the text.
4. The same beside the time in the lists, there with the format `relative` ("5 minutes ago").
5. Publish. Editors fill the field on Edit Submitted Form.

## How is a video added?
1. On the same form: a text box, name `video`, label "Video". In its Form Field section switch on "Address of a video". Its label is what the play button says.
2. Publish once, so Bind Data knows the field.
3. On the article page an empty box where the video should stand. Bind Data, Text: "Video: player", and "Hide when empty". The button brings its own 16:9 shape.
4. To let it take the photo's place, as the templates do: on the photo, "Show only when a value" is empty, with the value `video__player`.
5. Publish. Place it only where the page's filters show approved records: it stands on every page that shows the record.

Related: docs/memory/designer/widget-hide-if-empty.md, docs/memory/designer/widget-fill-filters.md
