---
name: agent-canvas-chart-colour
description: Which colour the chart canvas operation gives its marks: the channel's colour for one series at a tone that reads on the board, the guide's palette otherwise
---

## Which colour does a chart take?
- Owner (2026-11-14, to the coordinator): "chartlarda birden fazla renk kullanılmayacaksa chart göstergeleri kanalın rengini alabilir mi?" A one-series chart (bar or line of one series, area, sparkline, figure tile) takes the colour of the channel it is drawn in (`ws_canvas_chart_channel_tone()`). Confirmed to the architect ("Evet, alsın"): `workflow/decisions-made-workspace-27.md`. Live pages follow the same rule through `ws_canvas_chart_tone()` (`agent-page-libraries.md`).
- `ws_canvas_chart_tone()`: the channel colour when it reaches 3:1 on the board, else its own hue lightened (dark board) or darkened (light) in OKLab until it does, else the guide's first series colour; no channel colour gives the guide's first too.
- Several series and the donut keep the guide's palette. The colour is written into the layers: a later change of the channel's colour does not repaint an old canvas; drawing it again does.
