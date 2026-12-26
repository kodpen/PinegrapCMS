---
name: workspace-flows-template-post-place
description: Setting type "place" of the flow templates' setup panel, "Where the post goes": when it is asked, which places it offers, how the server and the API check it
---

## When is "Where the post goes" asked?
- A template whose "Write a post" box names the setting `array('place', 'home')`: the content calendar and "Launch a product". Asked only while the person has two places for posts or more; with one the box takes it by itself (`ws_step_post_box_home()`), and `ws_flow_template_places()` drops the setting.
- Before it, "Publish now" on such a site was refused with a sentence to choose the place in the box (#21367).

## Which places are offered?
- The box's own list, `ws_step_post_box_form($viewer)['posts']`: only where the person may write. The canvas has read it, so `ws_flow_js_config()` hands it over (`posts`, `posts_why`) and the gallery reads nothing more; the API reads it itself.

## What checks the answer?
- `ws_flow_template_answers_check()`: one of the places offered (an id may be negative), else 422 with the field `place`. Publishing checks the box again.
- Over the API `places` of a template lists them (id, name), empty when nothing is asked; the answer is `answers.place`.

## Tests?
- `test_flow_ways_the_place_for_a_post`.

Related: `workspace-flows-template-setup.md`, `workspace-flows-template-two-ways.md`
