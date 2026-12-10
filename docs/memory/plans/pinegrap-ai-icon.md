---
name: pinegrap-ai-icon
description: Plan (owner 2026-12-10): Pinegrap AI gets its own picture, the mascot's helmet crop, in the Workspace and on the dashboard's Assistant card instead of the sparkle; steps PA1-PA2
priority: 6
---

## What is asked?
- Pinegrap AI shows a sparkle (`bi-stars`) on a tone square in the Workspace and a chip-and-sparkle `assets/images/ws-ai.svg` elsewhere. Owner: it looks like every other AI product.
- Owner (2026-12-10): its picture is the mascot's helmet crop (`assets/images/pinegrap-mascot.svg`) on the mascot's space background, with light motion. No other drawing is wanted.

## What is the picture?
- Finished files in `docs/memory/plans/pinegrap-ai-icon/`, copied unchanged: `pinegrap-ai.svg` (eyes blink, slight float, antenna light pulses, space colours drift within the logo's blue to pink; CSS inside, stopped by `prefers-reduced-motion`) and `pinegrap-ai-static.svg` (no motion). Rounded square, 512 viewBox.
- Now: `now-sparkle.png`. After: `pa1-workspace.png`, `pa2-dashboard.png`.

## Where does which file go?
- Animated only where Pinegrap AI stands once on a screen: the channel members row, the agent card, the dashboard's Assistant card. Static where it repeats: message avatars, "Who has seen it", mentions, proposals, run records.
- Shown as it is: never on a tone square, never clipped to a circle.

## Which steps?
- PA1 (S) Pinegrap AI's picture in the Workspace. Screen step, picture `pa1-workspace.png`.

- PA2 (S) Pinegrap AI's picture on the dashboard's Assistant card. Screen step, picture `pa2-dashboard.png`. Same file as DD3 of `assistant-daily-digest.md` (`assets/js/pg_dash_cards_assistant.js`): given out with DD3 as one task, or after it has landed.

## PA1: what does it do?
- Copies the two SVG files to `assets/images/pinegrap-ai.svg` and `assets/images/pinegrap-ai-static.svg`.
- Pinegrap AI's own avatar URL becomes the static file: the `ai` entry of the assistants list (`includes/workspace/delegation.php`, `'avatar' => …ws-ai.svg`), the mention data in `includes/workspace/ai.php`, and the app row `includes/workspace/messages.php` builds when `ws_ai_is_app()`.
- `ws-ai.svg` stays the picture of every other agent and the fallback (`agent_shown.php`, `proposals.php`, `mcp_catalogue.php`, `ws_assistant_avatar()` for keys that are not Pinegrap AI). Claude keeps `ws-assistant.svg`.
- `agentFace()` in `assets/js/workspace.js` (and its use in `workspace_channel_activity.js`): for Pinegrap AI (key `ai`, or the app id of `ws_ai_config()`) it returns an `img` of the picture at the face's size with `alt=""` (the name is beside it), the animated file in the members row and the agent card, the static one elsewhere. Other agents keep the tone square with `bi-stars` / `bi-robot`.
- Sandbox: the channel, light and dark, 1,440 and 390 px; "Screen check" shows the members row and a Pinegrap AI message.

## PA2: what does it do?
- The Assistant card's avatar (`pg-dash-ai-avatar`, a gradient circle with `bi-stars`): when the card speaks as Pinegrap AI it shows `pinegrap-ai.svg` (animated) at 2rem, rounded square, no gradient behind it. When it speaks as Claude it keeps what it has now.
- The gradient rule in `assets/css/pg_dash.src.css` goes when no speaker uses it any more.
- Opens the dashboard on a sandbox, light and dark, and fills "Screen check".

## What does not change?
- The mascot, logo, favicon, Claude's and other agents' pictures, the visitor chat's robot (`chat.php`).

## What waits for the owner?
- Nothing. No schema, no setting, no text.

## Notes for the worker
- 97 KB each (the whole mascot, cropped). Trim paths outside the crop only if a 512 px render is identical. Keep the `papinegrapai-` / `papinegrapaistatic-` class and id prefixes.

## Close-out
- The architect deletes this file and its folder once PA1 and PA2 have landed, and writes one line in `workspace/` memory: Pinegrap AI's picture, which file goes where.

Related: docs/memory/plans/assistant-daily-digest.md
