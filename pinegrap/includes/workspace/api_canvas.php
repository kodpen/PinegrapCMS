<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - canvases an agent draws by writing SVG, in the external API
 * and MCP: make one in a channel (POST /workspace/channels/{id}/canvases)
 * or open one from a design file (.pptx) of the channel, read any canvas of
 * a message (GET /workspace/messages/{id}/canvas) and the site's look a
 * canvas may take (GET /workspace/canvas/styles), and search stock photos
 * and place one with its credit (canvas_photos.php).
 * The document is the image editor's (canvas_svg.php builds it as Import
 * does), so people open it in the editor with its layers; its picture is
 * blank until a member's browser draws it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL') && !defined('PG_INIT_LOADED')) {
    exit;
}

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas.php');

/**
 * The canvas routes, merged into ws_api_routes().
 *
 * @return array[]
 */
function ws_canvas_api_routes()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_guide.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_layouts.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_photos.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/photo_route.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_empty_frames.php');

    return array(
        array(
            'id'          => 'workspace.channels.canvases.create',
            'method'      => 'POST',
            'path'        => '/workspace/channels/{id}/canvases',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_canvases_create',
            'dry_run'     => true,
            'status'      => 201,
            'returns'     => ws_api_canvas_words_returns() + array('message' => 'WorkspaceMessage', 'canvas' => ws_api_canvas_returns(), 'layers_kept' => 'boolean', 'layers_why' => 'string', 'design' => array('pages' => 'integer[]', 'count' => 'integer', 'truncated' => 'boolean', 'texts' => 'integer', 'pictures' => 'integer', 'shapes' => 'integer', 'fonts' => array(array('family' => 'string', 'stand_in' => 'string')), 'left' => 'object')),
            'summary'     => 'Draw a canvas in a channel from SVG',
            'description' => 'Posts a canvas into a channel as the application\'s message: a picture people open in the image editor with its layers. Give exactly one of svg (sanitized, at most 1 MB, each side 16 to 8000), template (GET /workspace/canvas/templates, with fill), layout (a ready layout, with fill and theme), chart or design (a .pptx in the channel). Only an agent of the channel draws (403 forbidden). A refusal is 422 on its parameter. canvas.picture is pending until drawn. Draw by the drawing guide: GET /workspace/canvas/guide.',
            'details'     => 'Posts a canvas into a channel as a message of the application: the SVG becomes a picture people see and open in the image editor, its layers editable. Only an agent of the channel draws one: an application with a row in GET /workspace/channels/{id}/agents (or Claude, where Claude may be asked), in a channel the owner may post in. The SVG is sanitized (scripts, outside addresses and events go), at most 1 MB; the artboard is its root\'s width and height (the view box when they are missing, 300 x 150 when both are), each side 16 to 8000 pixels, the drawing one layer covering it, or with layers split a layer per top-level element as the image editor\'s Break apart makes them (each where it was drawn, named by its element\'s id; a group stays one layer; definitions and style rules kept for the layers that use them): a text becomes a text layer when the editor can hold it (one colour, no outline, a font the editor offers, lines as tspans under one another), a picture whose address is a file of the site - one a message of the channel carries, or with files:read one any visitor may fetch - a picture layer; anything else stays an svg layer. With layers words: the art as one layer, its texts and the pictures of the site\'s files, at any depth, apart as text and picture layers (the art is cut only where something drawn later covers one). With words the answer has texts (how many became text layers), texts_left (text, reason) and pictures_left (picture, reason): write those again as text or picture layers where it matters. Reasons: filter, mask, clip, blend (on it or on a group of it), path (on a path), slant (skewed, stretched or mirrored), font (not offered), part (a part of it has a look of its own), line (letters placed one by one), fill, stroke or style (a look the layer lacks), rtl (written right to left), long (over 2000 letters), covered (something over it that cannot be parted from it), reused (drawn through a use or a pattern), file (a picture whose file is out of reach, which is not drawn). A picture inside it must be an address, not data. The canvas\'s picture is blank in the background colour until a member\'s browser draws it: canvas.picture is pending until then. Where the server\'s ImageMagick draws the whole canvas as the image editor would (shapes, SVG through librsvg, pictures of the site\'s files, icons, text in a font the server holds), it is drawn at once and canvas.picture answers drawn; a member\'s browser that shows it draws it again. Or, instead of svg, template: a copy of a canvas template a person marked in Files (GET /workspace/canvas/templates), with fill giving the words and pictures of its named layers; background and layers are ignored then. Or layout: a ready layout shipped with Pinegrap (figures_chart, report_page, comparison, slide; listed under layouts of GET /workspace/canvas/templates) drawn by the drawing guide in theme light or dark, with fill giving the words of its named text layers and chart_values the numbers of its bars. Or chart: a chart drawn from data by the drawing guide (the chart parameter). Or design: a design file (.pptx made in PowerPoint, Canva or Keynote) that a message of this channel carries, opened as the Artifact Canvas opens it: each page asked for in pages (every page when left out, at most 30) becomes a scene in page order, the first one open, a single page a canvas without scenes; the board is the slide size (1920 pixels wide), texts become text layers, pictures picture layers kept as files beside the canvas, shapes drawn layers, and a font the canvas lacks is replaced; the answer\'s design says what came in (pages, texts, pictures, shapes), which fonts were replaced (family, stand_in) and what was left out by kind (chart, table, diagram, media and the like). Refusals: nothing left to draw, over 1 MB, a picture as data or a background that is no colour 422 validation_failed on svg or background; not exactly one of svg, template, layout and chart, without drawing, 422 on svg; a template that is not one 422 on template; a fill that does not fit 422 on fill; a chart that does not fit 422 on chart; a message that carries no .pptx of this channel, or a file the reader cannot read, 422 on design; a page the file lacks or more than 30 pages 422 on pages; not an agent of the channel 403 forbidden. layers_kept is false when the canvas was posted but its layers were not kept: the message carries an empty picture, and layers_why says why. Or drawing: a 3D draft (POST /files/drawings/3d-drafts) as the ground, alone or under an svg that paints no ground of its own; the canvas takes the draft\'s board, layers is then words when left out, and operations, of POST /workspace/messages/{id}/canvas, are made on it at once, so that a price stands on its tag; its full size is waited for at most 15 seconds and kept as a file beside the canvas, a draft stands in until then; 403 drawing_off while the site makes no 3D drawings, 422 on drawing for a draft that is not this application\'s or not finished. Claude draws only in the channel or discussion of a request it is working on (403 forbidden elsewhere), under that request\'s message (422 on parent_id). ' . ws_canvas_guide_short()
                . ' chart: ' . ws_canvas_chart_op_text()
                . ' layout: figures_chart is three figures over a bar chart, report_page two figures, a summary and a bar chart, comparison two things side by side, slide a title, three points and a bar chart.'
                . ' fill: a picture\'s file is given by its id, its address, or {file_id} or {file}: a file of this channel, or with files:read a public file of the site. The 422 on fill names the template\'s layers. chart_values gives as many numbers as the layout\'s chart_values says: the bars, the value axis and the last value are drawn from them.',
            'mcp_with'    => array('drawing_3d' => array('description' => 'drawing: a 3D draft.')),
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'svg', 'in' => 'body', 'type' => 'string', 'max_length' => 1048576, 'description' => 'A whole <svg> element with the SVG namespace.'),
                array('name' => 'chart', 'in' => 'body', 'type' => 'object', 'description' => 'Instead of svg: a chart drawn by the drawing guide: kind bar, stacked_bar, line, area, donut, sparkline or figure_tile; theme dark or light (light); board card (the default), slide, square, portrait or story; title, subtitle, note; labels and values, or series of up to five {name, values}; highlight (a label); format en or tr. A sparkline or figure tile takes label, value and values, a tile also delta and vs.'),
                array('name' => 'template', 'in' => 'body', 'type' => 'int', 'min' => 1, 'description' => 'Instead of svg: the file id of a canvas template (GET /workspace/canvas/templates); the canvas is a copy of it.'),
                array('name' => 'layout', 'in' => 'body', 'type' => 'enum', 'values' => array_keys(ws_canvas_layouts()), 'description' => 'Instead of svg or template: a ready layout drawn by the drawing guide: figures_chart (1200 x 675), report_page (1080 x 1350), comparison (1200 x 675) or slide (1920 x 1080). Its named layers are listed under layouts of GET /workspace/canvas/templates; fill them with fill.'),
                array('name' => 'theme', 'in' => 'body', 'type' => 'enum', 'values' => ws_canvas_layout_themes(), 'description' => 'With layout: the board palette of the drawing guide, light (the default) or dark.'),
                array('name' => 'fill', 'in' => 'body', 'type' => 'object', 'description' => 'With template or layout: name => value for its named layers: words for a text layer (at most 2000 letters), a file for a picture layer (its id, address, {file_id} or {file}). A name it does not have, or a layer neither text nor picture: 422 on fill. With a layout, chart_values is a list of numbers, one a bar from the left.'),
                array('name' => 'text', 'in' => 'body', 'type' => 'string', 'max_length' => 4000, 'description' => 'Words beside the canvas. Tags are written as tokens, as in a message.'),
                array('name' => 'name', 'in' => 'body', 'type' => 'string', 'max_length' => 120, 'description' => 'The name of the canvas\'s file; Canvas when left out. Always a PNG.'),
                array('name' => 'background', 'in' => 'body', 'type' => 'string', 'max_length' => 11, 'description' => 'The artboard\'s colour as #rrggbb, or transparent; white when left out.'),
                array('name' => 'layers', 'in' => 'body', 'type' => 'enum', 'values' => array('words', 'split', 'one'), 'description' => 'words: the art whole, its texts and site pictures as layers of their own; split: a layer per top-level element (texts as text layers, site pictures as picture layers); one (the default): the drawing as one layer.'),
                array('name' => 'parent_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'description' => 'The message the canvas answers, of this channel.'),
                array('name' => 'design', 'in' => 'body', 'type' => 'int', 'min' => 1, 'description' => 'Instead of svg: the id of a message of this channel that carries a design file (.pptx); its pages become the scenes of the canvas.'),
                array('name' => 'pages', 'in' => 'body', 'type' => 'list', 'of' => 'integer', 'max_items' => 30, 'description' => 'With design: the page numbers to open, from 1; every page when left out (at most 30).'),
                array('name' => 'drawing', 'in' => 'body', 'type' => 'string', 'max_length' => 104, 'needs' => 'drawing_3d', 'description' => 'A finished 3D draft as the ground, alone or under svg: its id.'),
                array('name' => 'operations', 'in' => 'body', 'type' => 'list', 'more_fields' => true, 'of' => array('op' => 'string'), 'max_items' => 18, 'needs' => 'drawing_3d', 'description' => 'With drawing: canvas edit operations made on it at once.'),
            ),
        ),

        array(
            'id'          => 'workspace.messages.canvas.get',
            'method'      => 'GET',
            'path'        => '/workspace/messages/{id}/canvas',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_canvas_get',
            'returns'     => ws_api_canvas_returns(),
            'summary'     => 'Read the canvas of a message',
            'description' => 'The canvas a message carries: its artboard, the address of its picture (pending until the server or a member\'s browser has drawn it), its newest version and who made each version kept, and its layers from the bottom up - id, kind, box, name (null when none), grp, a text layer\'s text and colour, an svg layer\'s markup, a data layer\'s description. A canvas of two scenes or more lists them in scenes in playing order; its layers are the open scene\'s. A message whose picture is no canvas, or was changed outside the editor since, answers 404 not_found.',
            'details'     => 'A Tabler icon\'s svg layer names it in tabler. A layer\'s grp lists the groups it is in, the outermost first ([] outside groups); a group\'s members lie next to each other. The canvas may be drawn by an agent or by a person in the image editor. An agent that sees pictures looks at the picture too. A canvas of two scenes or more is a presentation; each scene gives its id, name, whether it is open, its number of layers, background, duration in ms and the transition into the next one. scenes is empty for a canvas of one scene. A layer\'s keys are its animation keys in time order (null without): t in ms, x and y moved from where it rests, scale and opacity multiplied, rot added in degrees, ease into that key; groups lists the open scene\'s groups with their layers, own opacity and own keys, which move the members as one; motion is the open scene\'s length in ms (duration), its repeats (loop, 0 forever) and the picture\'s base move. Keys are set with POST /workspace/messages/{id}/canvas/motion. A layer\'s attached names the layer it moves with (its id) or group:<id>, null when none. A video layer\'s clip gives start (on the open scene), from and to (in its file), speed, sound (a sound track) and muted, null for another layer. sounds lists the canvas\'s sounds over the whole timeline: id, name, start, from, to, volume, muted. empty_frames lists the picture frames of every scene that hold no picture yet (layer, name, scene: null on a canvas of one scene), hidden ones and those outside the artboard left out: each is drawn as a grey shape with the words Your picture, and warnings says so in a sentence.',
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id'           => 'workspace.messages.canvas.edit',
            'method'       => 'POST',
            'also_accepts' => array('PATCH'),
            'path'         => '/workspace/messages/{id}/canvas',
            'scope'        => 'workspace:write',
            'handler'      => 'ws_api_canvas_edit',
            'dry_run'      => true,
            'returns'      => ws_api_canvas_returns() + ws_api_canvas_words_returns(),
            'summary'      => 'Edit a canvas in place',
            'description'  => 'Changes a canvas of the channel (an agent\'s or a person\'s) with operations applied in order to its newest version, all or none. Layer ids and version come from GET /workspace/messages/{id}/canvas; 409 conflict when somebody saved since: read again. The edit is a new version. Only an agent of the channel edits (403 forbidden). A refusal is 422, naming the operation (from 0). Draw by the drawing guide: GET /workspace/canvas/guide.',
            'details'      => 'Changes a canvas of the channel - an agent\'s or a person\'s - with operations applied in order to its newest version, all or none: add (svg; x, y, w, h, rot optional: a new layer on top, its own size made to fit and centred when no box is given; layers split: a layer per top-level element, placed where that one layer would have been, or words: its texts and pictures apart from the art, as POST /workspace/channels/{id}/canvases describes, the answer with texts, texts_left and pictures_left), replace (layer, svg: an svg layer\'s drawing, its box kept), remove (layer), text (layer, text; color #rrggbb optional: a text layer\'s words), box (layer; any of x, y, w, h, rot: move, resize or turn a layer), svg (svg; background and layers optional: the whole canvas anew; on a canvas of two scenes or more only the open scene, the drawing fitted to the board it keeps and centred, the other scenes kept), style (layer and the look to change: a text\'s font, size, weight, italic, align, color, bg, lineHeight, spacing; a shape\'s color, fill none, solid or soft, stroke, dash solid, dashed or dotted, radius; an icon\'s color; any layer\'s opacity 0 to 1; the looks gradient, glass, blend, texture, shadow, soft, inner, duotone, arc, hollow, echo, splice and marks with the ranges of Looks in GET /workspace/canvas/guide, null taking one away), order (layer, to front, back, above or below, target for above and below), name (layer, name: 1 to 80 letters no other layer has) and lock (layer, locked true or false; the only change a locked layer takes besides its name); size (preset square 1080 x 1080, portrait 1080 x 1350, story 1080 x 1920, share 1200 x 630 or banner 1920 x 600, or width and height of 16 to 8000: the board keeps its middle, every layer of every scene stays where it is on it), background (background #rrggbb or transparent, gradient (linear, radial or blobs) and texture as in Looks: the open scene\'s) scene (action add with copy, name and duration optional: a new scene after the open one, empty or a copy of it, opened; choose (scene): open it; remove (scene), never the only one; transition (scene optional, the open one; kind none, fade, slide, zoom or wipe; ms 100 to 2000): the move into the next scene; duration (scene optional; duration 1000 to 60000 ms); rename (scene optional; name up to 80 letters no other scene has, \'\' for none); move (scene optional; position from 1 in playing order)), group (members: two layers or more named by id or name; the items they make in the group they share - a layer, or a whole group inside it - become one group on the place of the topmost, its id the first free g1, g2 ... as grp in the read shows) and ungroup (group: a group\'s id; its layers stay in place, in the groups around it); a group of one layer left ends, and order and remove keep a group\'s members next to each other, as the image editor does, and ' . ws_canvas_chart_op_text() . ' Also ' . ws_canvas_data_op_text() . ' With 3D drawings (403 drawing_off while the site makes none): add type drawing3d (drawing, the id of a draft of POST /files/drawings/3d-drafts; cover true over the whole board beneath the other layers, or x, y and w for a cut-out), on for an added text or picture ({drawing or layer, item, n}: it is fitted on that thing of the drawing and follows it) and redraw (layer, drawing: a draft made with message_id from that layer as it is now, in its place, its box, looks and the words on its things kept); at most 3 drawings a call, each full size waited for at most 15 seconds. A canvas holds at most 30 scenes; a scene is named by its id or its name; the layer operations work on the open scene. add also takes type: text (text; font from GET /workspace/canvas/fonts, size, weight, italic, align, color, bg, lineHeight, spacing), picture (file_id or file, the address of a file of this channel, or with files:read of a public file), shape (shape rectangle or ellipse with x, y, w, h, or line with x1, y1, x2, y2; color, fill, stroke, dash, radius) or icon (icon, a Bootstrap Icons name such as bar-chart, or a Tabler icon written tabler:<name> such as tabler:chart-bar; color; a Tabler icon also stroke, its line width 0.5 to 3, 2 when left out; a Tabler icon is an svg layer whose color and stroke a style changes); a text also takes preset heading, subheading or body, a text style of GET /workspace/canvas/styles sized to the board, under the look the operation gives; the look\'s defaults are the image editor\'s, a layer without x and y is centred; and name and lock for any type. A layer is named by its id, or by its name when one layer alone has it. Layer ids and the version come from GET /workspace/messages/{id}/canvas. version is the newest version you read: when somebody saved since, the call answers 409 conflict; read again and redo. The edit is a new version made by the agent, kept with the original and the last ten; its picture is pending again until a member\'s browser draws it, or drawn at once where the server draws it. The message counts as changed, so changed_since on GET /workspace/channels/{id}/messages and changed in GET /workspace/sync bring it again with file.canvas at the new version, and once more each time its picture is drawn. A person whose canvas an agent edited is told. Only an agent of the channel edits, as for POST /workspace/channels/{id}/canvases (403 forbidden). Claude edits only in the channel of a request it is working on. A refused operation answers 422 validation_failed on operations, its message naming the operation by its place (from 0); a locked layer is not changed. It also takes the animation operations of POST /workspace/messages/{id}/canvas/motion: key, key_move, key_remove, attach, detach, follow and detach_sound. PATCH is accepted as well. ' . ws_canvas_guide_short(),
            'mcp_with'     => array('drawing_3d' => array('operations' => '3D: add type drawing3d (drawing; cover, or x, y, w), text or picture with on {drawing or layer, item}, redraw (layer, drawing: a draft made from it).')),
            'params'       => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'version', 'in' => 'body', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'The newest version you read.'),
                array('name' => 'operations', 'in' => 'body', 'type' => 'list', 'more_fields' => true, 'of' => array('op' => 'string', 'layer' => 'string', 'type' => 'string', 'svg' => 'string', 'text' => 'string', 'color' => 'string', 'background' => 'string', 'layers' => 'string', 'x' => 'number', 'y' => 'number', 'w' => 'number', 'h' => 'number', 'rot' => 'number',
                    'font' => 'string', 'size' => 'number', 'weight' => 'integer', 'italic' => 'boolean', 'align' => 'string', 'bg' => 'string', 'lineHeight' => 'number', 'spacing' => 'number', 'opacity' => 'number',
                    'shape' => 'string', 'fill' => 'string', 'stroke' => 'number', 'dash' => 'string', 'radius' => 'number', 'x1' => 'number', 'y1' => 'number', 'x2' => 'number', 'y2' => 'number',
                    'icon' => 'string', 'file' => 'string', 'file_id' => 'integer', 'name' => 'string', 'lock' => 'boolean', 'locked' => 'boolean', 'to' => 'string', 'target' => 'string',
                    'preset' => 'string', 'width' => 'integer', 'height' => 'integer', 'action' => 'string', 'scene' => 'string', 'copy' => 'boolean', 'kind' => 'string', 'ms' => 'integer', 'duration' => 'integer', 'position' => 'integer', 'members' => 'string[]', 'group' => 'string',
                    'theme' => 'string', 'board' => 'string', 'format' => 'string', 'title' => 'string', 'subtitle' => 'string', 'note' => 'string', 'labels' => 'string[]', 'values' => 'number[]', 'series' => array(array('name' => 'string', 'values' => 'number[]')), 'highlight' => 'integer', 'label' => 'string', 'value' => 'string', 'delta' => 'string', 'vs' => 'string', 'data' => 'object',
                    'drawing' => 'string', 'cover' => 'boolean', 'on' => 'object'), 'max_items' => 20, 'required' => true, 'description' => '{op, ...} in order. A layer is named by its id or name; layer operations work on the open scene. add (svg, or type text, picture with file_id or file, shape rectangle or ellipse, or line with x1, y1, x2, y2, or icon (Bootstrap Icons or tabler:<name>); x, y, w, h, rot; layers split or words; name, lock), replace (layer, svg), remove (layer), text (layer, text, color), box (layer; x, y, w, h, rot), svg (svg; background, layers), style (layer and the look\'s fields), order (layer, to front, back, above or below, target), name (layer, name), lock (layer, locked), size (preset, or width and height), background (#rrggbb or transparent), scene (action add, choose, remove, transition (kind, ms), duration, rename (name) or move (position)), group (members), ungroup (group), chart (as a new canvas takes it), data (layer, data; add type data).'),
            ),
        ),

        array(
            'id'          => 'workspace.messages.canvas.motion',
            'method'      => 'POST',
            'path'        => '/workspace/messages/{id}/canvas/motion',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_canvas_motion',
            'dry_run'     => true,
            'returns'     => ws_api_canvas_returns(),
            'summary'     => 'Animate a canvas: keys, Attach to, Follow, Detach sound',
            'description' => 'The image editor\'s Animate tool on the open scene: key, key_move, key_remove (a layer\'s or a group\'s keys at t in ms), attach and detach (a layer moving with another layer or a group), follow (a layer moved along points tracked on a video) and detach_sound (a video\'s sound as a sound of its own). keys, groups, attached, clip, sounds and motion show in GET /workspace/messages/{id}/canvas. Answers the canvas; a new version as an edit makes, 409 conflict for a stale version.',
            'details'     => 'Applied in order, all or none, with the same rules as POST /workspace/messages/{id}/canvas, which takes these operations too. A key holds x and y (how far the layer has moved from where it rests, -16000 to 16000), scale (0.05 to 10, multiplied), rot (degrees added, -3600 to 3600), opacity (0 to 1, multiplied) and ease (linear, out, in, in-out, back or bounce: how it moves into that key from the one before; a new key without one is linear, so the layer passes through its keys at an even pace). A time lands on 10 ms; a key within 5 ms of t is the one changed. The first key set away from 0 brings a key at rest at 0, so the layer moves from where it was put; before the first key and after the last the layer holds. A layer\'s keys add to its In, Loop and Out motion; a group\'s keys are kept on each of its layers. A locked layer, or a group with one, is refused, and a redaction never moves. attach (layer, to: a layer by id or name, or group:<id>) makes the layer take its target\'s move, turn and size at every moment on top of its own motion; at rest it stays where it is, and a move, size or turn of the target at rest, in this or a later edit, carries it. Refused: the layer itself, a group it is in, a target that follows it, a locked layer, an erased or adjusted area. detach (layer) lets it go where it stands. follow (layer, video, points) does what Follow writes once its tracker has found the boxed area in the video: points are 2 to 1800 of {t, x, y}, t the open scene\'s ms rising (the first where the video shows and the layer keeps its place), x and y the centre in the video\'s own pixels. The layer moves as the point moved, through the video\'s box, turn and mirror, in linear keys thinned to within a pixel; its keys inside that span are replaced, size, turn and opacity kept. The server reads no frames: the points are the caller\'s. Follow covers at least 200 ms, up to the first of the video\'s, the layer\'s and the scene\'s end. detach_sound (layer: a video with a sound track at 1x speed) puts its sound in sounds with the same file and times and mutes the clip; nothing is cut from the file. At most 20 sounds. Refusals: 422 validation_failed on operations, naming the operation by its place (from 0); any other operation 422 on operations.',
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'version', 'in' => 'body', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'The newest version you read.'),
                array('name' => 'operations', 'in' => 'body', 'type' => 'list', 'of' => array('op' => 'string', 'layer' => 'string', 'group' => 'string', 't' => 'integer', 'new_t' => 'integer', 'x' => 'number', 'y' => 'number', 'scale' => 'number', 'rot' => 'number', 'opacity' => 'number', 'ease' => 'string', 'to' => 'string', 'video' => 'string', 'points' => array(array('t' => 'integer', 'x' => 'number', 'y' => 'number'))), 'max_items' => 20, 'required' => true, 'description' => 'Objects of {op, ...}, applied in order: key (layer or group, t; any of x, y, scale, rot, opacity, ease), key_move (layer or group, t, new_t), key_remove (layer or group; t, or every key without it), attach (layer, to: a layer or group:<id>), detach (layer), follow (layer, video, points {t, x, y} in the video\'s pixels), detach_sound (layer: a video). A layer by its id or name, a group by its id from grp.'),
            ),
        ),

        array(
            'id'          => 'workspace.messages.canvas.save',
            'method'      => 'POST',
            'path'        => '/workspace/messages/{id}/canvas/save',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_canvas_save',
            'dry_run'     => true,
            'status'      => 201,
            'returns'     => array('saved' => 'boolean', 'file_id' => 'integer?', 'file_name' => 'string?', 'file_url' => 'string?', 'layers_kept' => 'boolean?', 'warnings' => 'string[]', 'proposal' => 'WorkspaceProposal'),
            'summary'     => 'Save a canvas into Files',
            'description' => 'Saves a drawn canvas of the channel as a new file in a Files folder, in the name of the person the application acts for. By the agent\'s tier: 2 or above saves at once (saved true, file_id, file_name, file_url); 1 makes a card the person saves (saved false). A png keeps the layers, its words translated with the site; jpeg, webp and avif are flat (layers_kept). A pending picture: 409 conflict. Only an application\'s agent of the channel saves (403 forbidden). Hourly limit: 429. A bad folder or format: 422 validation_failed on changes.',
            'details'     => 'It is a change of the file kind, as POST /workspace/channels/{id}/changes proposes it with type file, action create, so it follows the tier the channel allows the agent; within tier 2 or above the channel is told by a decision naming the file. The picture must be drawn: a canvas whose picture is pending (canvas.picture of GET /workspace/messages/{id}/canvas) answers 409 conflict until the server or a member\'s browser has drawn it. format is one of the formats the server writes (jpeg and png always, webp and avif where the server has a library for them; png when left out). A png opens again in the Artifact Canvas with its layers and scenes, and its text layers enter the site\'s translation; jpeg, webp and avif are flat copies without them, so a picture for a translated page is saved as png. layers_kept in the answer is true when the saved file opens with its layers, false for a flat copy, null while the save waits on its card. warnings says how many picture frames of the canvas are still empty: they are saved as grey shapes. pptx writes the canvas as a PowerPoint presentation, a slide per scene (a canvas of one scene is one slide), the open scene from the drawn picture and every other scene drawn by the server, so a server that cannot draw them refuses a presentation of several scenes (422 on changes) and a scene it cannot draw fails the save; the .pptx opens again in the Artifact Canvas as the canvas. name is the canvas\'s file name when left out, its extension the format\'s, and a name already taken gets a number. Claude proposes in its answer instead. The 422 refusals: no folder with that id, a folder in the recycle bin or one the person may not add files to, or a format this server does not write.',
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'folder_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'The folder of Files the picture is saved into.'),
                array('name' => 'name', 'in' => 'body', 'type' => 'string', 'max_length' => 120, 'description' => 'The new file\'s name; the canvas\'s when left out. The extension is the format\'s.'),
                array('name' => 'format', 'in' => 'body', 'type' => 'enum', 'values' => array('png', 'jpeg', 'webp', 'avif', 'pptx'), 'description' => 'png (the default; keeps the layers, needed for a translated page), jpeg, or webp and avif where the server writes them; pptx for a presentation of a slide per scene in playing order, each slide one picture of its scene, named by the scene\'s name.'),
                array('name' => 'description', 'in' => 'body', 'type' => 'string', 'max_length' => 255, 'description' => 'The file\'s description in Files.'),
                array('name' => 'text', 'in' => 'body', 'type' => 'string', 'max_length' => 4000, 'description' => 'Words beside the save in the channel; the person it is saved for is mentioned either way.'),
            ),
        ),

        array(
            'id'          => 'workspace.canvas.templates',
            'method'      => 'GET',
            'path'        => '/workspace/canvas/templates',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_canvas_templates',
            'returns'     => array(
                'templates' => array(array('id' => 'integer', 'name' => 'string', 'width' => 'integer', 'height' => 'integer', 'background' => 'string', 'layers' => array(array('name' => 'string', 'kind' => 'string', 'text' => 'string?')))),
                'layouts'   => array(array('name' => 'string', 'title' => 'string', 'use' => 'string', 'themes' => array('string'), 'width' => 'integer', 'height' => 'integer', 'chart_values' => 'integer', 'layers' => array(array('name' => 'string', 'kind' => 'string', 'text' => 'string?')))),
            ),
            'summary'     => 'List the canvas templates and ready layouts',
            'description' => 'The canvases people marked as templates in Files: each with its file id (the template to give to POST /workspace/channels/{id}/canvases), file name, size, background and named layers from the bottom up (name, kind, a text layer\'s words); only text and picture layers are filled. Beside them, layouts: the ready layouts drawn by the drawing guide (GET /workspace/canvas/guide), each with its name (the layout for the same route), title, use, themes, size, chart_values (how many bars; 0: no chart) and named layers.',
            'details'     => 'A template is marked with Save as template in the image editor. The layouts are shipped with Pinegrap; their named layers come with their words. A layer\'s kind is text, picture, shape, icon, svg or another of the editor\'s kinds; layers other than text and picture stay as drawn. A layout\'s title is in the site\'s language (the canvas file\'s name when none is given); use says what it is for; themes are light and dark.',
            'params'      => array(),
        ),

        array(
            'id'          => 'workspace.canvas.guide',
            'method'      => 'GET',
            'path'        => '/workspace/canvas/guide',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_canvas_guide',
            'returns'     => array('text' => 'string', 'values' => 'object'),
            'summary'     => 'Read the drawing guide for canvases',
            'description' => 'The guide to follow before drawing a canvas: board sizes, the grid, the type scale, spacing, a dark and a light board palette with the colours of a chart series, and the rules of each chart kind (bar, stacked bar, line, area, donut, sparkline, figure tile). text is the guide to read; values holds the same numbers and colours as data. The same for every site and caller.',
            'params'      => array(),
        ),

        array(
            'id'          => 'workspace.canvas.fonts',
            'method'      => 'GET',
            'path'        => '/workspace/canvas/fonts',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_canvas_fonts',
            'returns'     => array('fonts' => array(array('font' => 'string', 'family' => 'string', 'source' => 'string'))),
            'summary'     => 'List the fonts a canvas text may use',
            'description' => 'The fonts the image editor offers for a text layer, each with the value to give as font in a canvas edit: the editor\'s system stacks (sans, serif, hand, display, mono), then the families the site\'s styles load and the Google Fonts catalogue, as g:<family>. source is system, site or google.',
            'params'      => array(),
        ),

        array(
            'id'          => 'workspace.canvas.styles',
            'method'      => 'GET',
            'path'        => '/workspace/canvas/styles',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_canvas_styles',
            'returns'     => array(
                'colors'      => array(array('color' => 'string', 'name' => 'string')),
                'text_styles' => array(array('preset' => 'string', 'label' => 'string', 'size_share' => 'number', 'weight' => 'integer', 'lineHeight' => 'number')),
                'font_pairs'  => array(array('id' => 'string', 'head' => 'object', 'line' => 'object')),
            ),
            'summary'     => 'Read the site\'s colours and text styles for a canvas',
            'description' => 'The site\'s look a canvas may take, as the image editor offers it: colors, the site colours (the palette colours of the site\'s visual designs, then their colour variables, at most twelve, each #rrggbb with its name); text_styles, the Text panel\'s heading, subheading and body, each given as preset to an add of type text; font_pairs, a heading font and a line font that go together, each part with its font (g:<family>), weight, size_share, lineHeight and sample words.',
            'details'     => 'colors is empty when the designs set no colour. A text style\'s size is size_share of the board\'s shorter side, never under 12 pixels, centred, as the Text panel\'s "Add a heading", "Add a subheading" and "Add body text" make it. A font pair\'s parts are two text layers: give each part\'s font, weight and lineHeight, and size_share times the shorter side as size. The colours are the same for every caller of the site.',
            'params'      => array(),
        ),

        array(
            'id'          => 'workspace.canvas.photos',
            'method'      => 'GET',
            'path'        => '/workspace/canvas/photos',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_canvas_photos',
            'returns'     => array('source' => 'string', 'page' => 'integer', 'more' => 'boolean', 'photos' => array(array('id' => 'string', 'preview' => 'string', 'width' => 'integer', 'height' => 'integer', 'author' => 'string', 'license' => 'string', 'credit' => 'string'))),
            'summary'     => 'Search stock photos for a canvas',
            'description' => 'A page of stock photos from a source the image editor\'s Import offers: openverse (free photos of Openverse, Pixabay and any other source whose photos the site may keep a copy of) or unsplash (where the site has its Unsplash access key on Connections, else 422 on source). Each photo has its id (to place with POST /workspace/messages/{id}/canvas/photo), a preview address, its size, author, license (cc0, pdm, unsplash or the source\'s own, such as pixabay) and the credit line it keeps on the canvas; more says a next page is there.',
            'details'     => 'The free photos (openverse) are searched with words (q, else 422 on q); Unsplash without words lists its popular photos. The free photos come through the Kodpen API, which is sent the words and no name of the site, or on Openverse itself while that does not answer; they end with page 25, and a page past the last one is empty. Unsplash is asked itself, with the site\'s key. A busy source (its rate limit) or one that does not answer is 503 service_unavailable.',
            'params'      => array(
                array('name' => 'source', 'in' => 'query', 'type' => 'enum', 'values' => ws_canvas_photo_sources(), 'required' => true, 'description' => 'openverse for the free photos, or unsplash.'),
                array('name' => 'q', 'in' => 'query', 'type' => 'string', 'max_length' => 200, 'description' => 'The words to search for; Unsplash lists its popular photos without them.'),
                array('name' => 'page', 'in' => 'query', 'type' => 'int', 'min' => 1, 'max' => 50, 'default' => 1, 'description' => 'The page, from 1.'),
            ),
        ),

        array(
            'id'          => 'workspace.messages.canvas.photo',
            'method'      => 'POST',
            'path'        => '/workspace/messages/{id}/canvas/photo',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_canvas_photo_place',
            'dry_run'     => true,
            'returns'     => ws_api_canvas_returns() + array('photo' => array('layer' => 'string', 'source' => 'string', 'id' => 'string', 'credit' => 'string')),
            'summary'     => 'Place a stock photo on a canvas',
            'description' => 'Puts a photo of GET /workspace/canvas/photos on a canvas of the channel as a picture layer with its credit line, a new version as an edit makes. A free photo (source openverse) is downloaded and kept as a file beside the canvas\'s file; an Unsplash photo keeps Unsplash\'s address and is counted as a download. Answers the canvas and photo (the new layer\'s id and the credit). 409 conflict for a stale version.',
            'details'     => 'The photo is read again from its source, so its licence and credit are the source\'s own; an id the source does not know, or a photo the site may not keep, is 422 on photo. The downloaded file is within the channel\'s upload size and checked as a picture (PNG, JPEG, GIF or WebP; the last two kept as PNG), then held to the site\'s upload cap as a File Manager upload is. The layer is sized as an added picture (at most 40 % of the board, centred) unless x, y, w, h are given; name names it. The read gives the credit on the layer as credit. Who may edit, the version and the refusals are those of POST /workspace/messages/{id}/canvas; a source that is busy or does not answer is 503.',
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'version', 'in' => 'body', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'The newest version you read.'),
                array('name' => 'source', 'in' => 'body', 'type' => 'enum', 'values' => ws_canvas_photo_sources(), 'required' => true, 'description' => 'openverse or unsplash, as searched.'),
                array('name' => 'photo', 'in' => 'body', 'type' => 'string', 'max_length' => PG_PHOTO_ROUTE_ID, 'required' => true, 'description' => 'The photo\'s id from GET /workspace/canvas/photos.'),
                array('name' => 'x', 'in' => 'body', 'type' => 'int', 'min' => -16000, 'max' => 16000, 'description' => 'Left edge on the board, in pixels.'),
                array('name' => 'y', 'in' => 'body', 'type' => 'int', 'min' => -16000, 'max' => 16000, 'description' => 'Top edge on the board, in pixels.'),
                array('name' => 'w', 'in' => 'body', 'type' => 'int', 'min' => 1, 'max' => 16000, 'description' => 'Width in pixels.'),
                array('name' => 'h', 'in' => 'body', 'type' => 'int', 'min' => 1, 'max' => 16000, 'description' => 'Height in pixels.'),
                array('name' => 'name', 'in' => 'body', 'type' => 'string', 'max_length' => 80, 'description' => 'The layer\'s name, one no other layer has.'),
            ),
        ),
    );
}

/**
 * What an answer adds for an SVG taken with layers words
 * (ws_canvas_words_report()).
 *
 * @return array
 */
function ws_api_canvas_words_returns()
{
    return array(
        'texts'         => 'integer?',
        'texts_left'    => array(array('text' => 'string', 'reason' => 'string')),
        'pictures_left' => array(array('picture' => 'string', 'reason' => 'string')),
    );
}

/**
 * The canvas as the routes answer it, declared inline.
 *
 * @return array
 */
function ws_api_canvas_returns()
{
    return array(
        'message_id' => 'integer',
        'file_id'    => 'integer',
        'name'       => 'string',
        'url'        => 'string',
        'api_url'    => 'string',
        'artboard'   => array('width' => 'integer', 'height' => 'integer', 'background' => 'string'),
        'picture'    => 'string',
        'version'    => 'integer',
        'layers'     => array(array(
            'id'     => 'string',
            'type'   => 'string',
            'kind'   => 'string?',
            'name'   => 'string?',
            'x'      => 'number',
            'y'      => 'number',
            'w'      => 'number',
            'h'      => 'number',
            'rot'    => 'number',
            'locked' => 'boolean',
            'grp'    => 'string[]',
            'text'   => 'string?',
            'color'  => 'string?',
            'markup' => 'string?',
            'tabler' => 'string?',
            'data'   => 'object?',
            'credit' => 'string?',
            'keys'   => array(array('t' => 'integer', 'x' => 'number', 'y' => 'number', 'scale' => 'number', 'rot' => 'number', 'opacity' => 'number', 'ease' => 'string')),
            'attached' => 'string?',
            'clip'     => array('start' => 'number', 'from' => 'number', 'to' => 'number', 'speed' => 'number', 'sound' => 'boolean', 'muted' => 'boolean'),
            'drawing3d' => 'object?',
        )),
        'groups'     => array(array(
            'id'      => 'string',
            'layers'  => 'string[]',
            'opacity' => 'number',
            'keys'    => array(array('t' => 'integer', 'x' => 'number', 'y' => 'number', 'scale' => 'number', 'rot' => 'number', 'opacity' => 'number', 'ease' => 'string')),
        )),
        'motion'     => array('duration' => 'integer', 'loop' => 'integer', 'base' => 'string'),
        'sounds'     => array(array('id' => 'string', 'name' => 'string', 'start' => 'number', 'from' => 'number', 'to' => 'number', 'volume' => 'number', 'muted' => 'boolean')),
        'scenes'     => array(array(
            'id'         => 'string',
            'name'       => 'string?',
            'open'       => 'boolean',
            'layers'     => 'integer',
            'background' => 'string',
            'duration'   => 'integer',
            'transition' => array('kind' => 'string', 'ms' => 'integer'),
        )),
        'empty_frames' => array(array('layer' => 'string', 'name' => 'string?', 'scene' => 'string?')),
        'warnings'   => 'string[]',
        'versions'   => array(array(
            'version'    => 'integer',
            'source'     => 'string',
            'user_id'    => 'integer?',
            'agent_id'   => 'integer?',
            'agent'      => 'string?',
            'created_at' => 'datetime?',
        )),
    );
}

/**
 * The agent a version's document names as its maker (doc.by), for a
 * version an agent made; null otherwise. Pure.
 *
 * @param mixed $doc decoded as arrays
 * @return array|null id, kind, handle
 */
function ws_canvas_doc_agent($doc)
{
    $by = (is_array($doc) && isset($doc['by']) && is_array($doc['by'])) ? $doc['by'] : null;

    if (!$by || !isset($by['handle']) || !is_string($by['handle']) || ($by['handle'] === '')) {
        return null;
    }

    return array('id' => (int) ($by['id'] ?? 0), 'kind' => (string) ($by['kind'] ?? ''), 'handle' => $by['handle']);
}

/**
 * A layer as an agent reads it: what it is, its box, the groups it is in
 * (grp, the outermost first), a text layer's text
 * and colour, an svg layer's markup, a data layer's description, a stock
 * photo's credit line, its animation keys (null without), the target it
 * is attached to and a video's timing (null without). Pure but for lang().
 *
 * @param mixed $layer decoded as arrays
 * @return array|null
 */
function ws_canvas_layer_read($layer)
{
    if (!is_array($layer) || !isset($layer['id'], $layer['type'])) {
        return null;
    }

    $number = function ($key) use ($layer) {
        return (isset($layer[$key]) && is_numeric($layer[$key])) ? $layer[$key] + 0 : 0;
    };
    $type = (string) $layer['type'];

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_files.php');

    return array(
        'id'     => (string) $layer['id'],
        'type'   => $type,
        'kind'   => (isset($layer['kind']) && is_string($layer['kind'])) ? $layer['kind'] : null,
        'name'   => (isset($layer['name']) && is_string($layer['name']) && ($layer['name'] !== '')) ? $layer['name'] : null,
        'x'      => $number('x'),
        'y'      => $number('y'),
        'w'      => $number('w'),
        'h'      => $number('h'),
        'rot'    => $number('rot'),
        'locked' => !empty($layer['locked']),
        'grp'    => function_exists('ws_canvas_group_path') ? ws_canvas_group_path($layer) : array(),
        'text'   => (($type === 'text') && isset($layer['text'])) ? (string) $layer['text'] : null,
        'color'  => (($type === 'text') && isset($layer['color']) && is_string($layer['color'])) ? $layer['color'] : null,
        'markup' => (($type === 'svg') && isset($layer['markup'])) ? (string) $layer['markup'] : null,
        'tabler' => (($type === 'svg') && isset($layer['tabler']) && is_string($layer['tabler'])) ? $layer['tabler'] : null,
        'data'   => (($type === 'data') && isset($layer['data']) && is_array($layer['data'])) ? $layer['data'] : null,
        'credit' => (($type === 'image') && isset($layer['credit']) && function_exists('ws_canvas_photo_credit_line')) ? (ws_canvas_photo_credit_line($layer['credit']) ?: null) : null,
        'keys'   => ws_canvas_key_list($layer['anim']['keys'] ?? null) ?: null,
        'attached' => (ws_canvas_attach_of($layer) !== '') ? ws_canvas_attach_of($layer) : null,
        'clip'     => ws_canvas_clip_read($layer),
        'drawing3d' => ws_canvas_layer_drawing3d($layer),
    );
}

/**
 * What a read tells of a 3D drawing's layer: its things and its free sides
 * (ws_canvas_design3d_told()); null for any other layer. Pure.
 *
 * @param array $layer decoded as arrays
 * @return array|null
 */
function ws_canvas_layer_drawing3d($layer)
{
    if (!is_string($layer['drawing3d']['scene'] ?? null)) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_ai_design3d.php');

    return ws_canvas_design3d_told($layer['drawing3d']);
}

/**
 * A canvas's document and versions as an agent reads them: the artboard,
 * whether its picture is drawn, the newest version's number, who made each
 * version (the person it was made for; for an agent's version also the
 * agent's id and handle from its document), the layers, the groups with
 * their own keys, the animation's length and the sounds. Pure but for the
 * site's address the sounds are checked against.
 *
 * @param mixed   $doc      the newest version's document, decoded as arrays
 * @param array[] $versions file_versions rows, oldest first, each with an
 *                          agent's document decoded as doc when it is one
 * @return array artboard, picture, version, layers (the open scene's),
 *               groups and motion (the open scene's), sounds, scenes,
 *               empty_frames (every scene's), warnings, versions
 */
function ws_canvas_read($doc, $versions)
{
    $board = (array) ($doc['artboard'] ?? array());
    $layers = array();
    $made = array();

    foreach ((array) ($doc['layers'] ?? array()) as $layer) {
        $read = ws_canvas_layer_read($layer);

        if ($read !== null) {
            $layers[] = $read;
        }
    }

    foreach ($versions as $row) {
        $agent = ((string) $row['source'] === 'agent') ? ws_canvas_doc_agent($row['doc'] ?? null) : null;

        $made[] = array(
            'version'    => (int) $row['version_no'],
            'source'     => (string) $row['source'],
            'user_id'    => ((int) $row['user_id'] > 0) ? (int) $row['user_id'] : null,
            'agent_id'   => ($agent && ($agent['id'] > 0)) ? $agent['id'] : null,
            'agent'      => $agent ? $agent['handle'] : null,
            'created_at' => (int) $row['created_at'],
        );
    }

    $last = end($versions);

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_keys.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_board.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_empty_frames.php');
    $empty = ws_canvas_empty_frames($doc);

    return array(
        'artboard' => array(
            'width'      => (int) ($board['width'] ?? 0),
            'height'     => (int) ($board['height'] ?? 0),
            'background' => (isset($board['background']) && is_string($board['background'])) ? $board['background'] : '#ffffff',
        ),
        // A person's save may carry the mark of the agent's document it
        // opened; only an agent's version waits for a browser.
        'picture'  => ws_canvas_doc_pending($doc, $last ? (string) $last['source'] : 'agent') ? 'pending' : 'drawn',
        'version'  => $last ? (int) $last['version_no'] : 0,
        'layers'   => $layers,
        'groups'   => ws_canvas_key_groups_read($doc['layers'] ?? null),
        'motion'   => ws_canvas_board_motion(is_array($doc) ? $doc : array()),
        'sounds'   => ws_canvas_sounds_read($doc),
        'scenes'   => ws_canvas_board_scenes_read($doc),
        'empty_frames' => $empty,
        'warnings' => ws_canvas_empty_frames_warnings($empty),
        'versions' => $made,
    );
}

/**
 * The canvas of a message as the API gives it, or null when its picture is
 * no canvas (or was changed outside the editor since).
 *
 * @param array       $message   ws_messages row
 * @param object|null $made      the document just written, answered with no
 *                               versions when it could not be kept
 * @param bool        $raw_times keeps a version's created_at as the moment
 *                               it is kept as, for a caller that formats
 *                               the times itself (api_canvases.php)
 * @return array|null
 */
function ws_api_canvas_present($message, $made = null, $raw_times = false)
{
    $file_id = (int) $message['file_id'];
    $doc = ($file_id > 0) ? ws_canvas_open_doc($file_id) : null;
    $doc = $doc ?: $made;

    if (!$doc) {
        return null;
    }

    $versions = ($doc === $made) ? array() : pg_file_versions_rows($file_id);
    $agents = array();

    if ($versions) {
        foreach ((array) db_items("SELECT version_no, doc_json FROM file_versions WHERE file_id = '" . $file_id . "' AND source = 'agent'") as $row) {
            $agents[(int) $row['version_no']] = json_decode((string) $row['doc_json'], true);
        }
    }

    foreach ($versions as $i => $row) {
        $versions[$i]['doc'] = $agents[(int) $row['version_no']] ?? null;
    }

    $read = ws_canvas_read(json_decode(json_encode($doc), true), $versions);
    $stored = (string) db_value("SELECT name FROM files WHERE id = '" . $file_id . "'");

    if (!$raw_times) {
        foreach ($read['versions'] as $i => $version) {
            $read['versions'][$i]['created_at'] = api_time($version['created_at']);
        }
    }

    return array(
        'message_id' => (int) $message['id'],
        'file_id'    => $file_id,
        'name'       => (string) $message['file_name'],
        'url'        => URL_SCHEME . HOSTNAME_SETTING . PATH . encode_url_path($stored),
        'api_url'    => ws_api_file_url($message['id']),
    ) + $read;
}

/**
 * The agent a canvas is drawn by in this channel, or the refusal: Claude's
 * application where Claude may be asked (ws_api_channel_or_404() has
 * checked that), else an application agent allowed in the channel (in a
 * discussion, also through the channel it is about; paused agents never).
 * A person's own device draws in the panel's editor, not here.
 *
 * The live page routes (api_page.php) ask the same, in their own words.
 *
 * @param array       $channel
 * @param string|null $refused the refusal's words; the canvas's when null
 * @return array id, kind, handle (the document's by)
 */
function ws_api_canvas_agent($channel, $refused = null)
{
    $device = function_exists('api_current_device') ? api_current_device() : null;
    $refused = ($refused !== null) ? $refused : lang('A canvas is drawn here only by an agent of the channel.');

    if (ws_api_device_writes_as_person($device)) {
        api_fail(403, 'forbidden', $refused);
    }

    if (ws_api_is_claude()) {
        // Only in the channel of a request Claude is working on.
        ws_api_claude_write_hold($channel);

        $row = function_exists('ws_agent_claude_row') ? ws_agent_claude_row() : null;

        return array('id' => $row ? (int) $row['id'] : 0, 'kind' => 'claude', 'handle' => $row ? (string) $row['handle'] : 'claude');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_queue.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_tools.php');

    // The rows that reach the channel, as the request was made: in a
    // discussion with no row of its own, the channel it is about.
    $found = ws_channel_tools_agent_of(ws_agent_reach_rows($channel), ws_api_app_id());

    if ($found === null) {
        api_fail(403, 'forbidden', $refused);
    }

    return $found;
}

function ws_api_canvases_create($params)
{
    $viewer = ws_api_viewer();

    // Claude in a talk with an assistant: the talk's own routes draw there.
    if (function_exists('ws_api_claude_talk_canvas_stop')) {
        ws_api_claude_talk_canvas_stop((int) $params['id']);
    }

    $channel = ws_api_channel_or_404($viewer, $params['id']);

    if (!ws_can_post_channel($viewer, $channel)) {
        api_fail(403, 'forbidden', lang('You cannot post in that channel.'));
    }

    $agent = ws_api_canvas_agent($channel);

    // The document lives in the file's versions: without the table there is
    // no canvas to keep, only a blank picture.
    if (!pg_file_versions_ready()) {
        api_fail(503, 'service_unavailable', lang('The database has to be updated first.'));
    }

    $public = api_has_scope(api_current_scopes(), 'files:read');
    $template = (int) ($params['template'] ?? 0);
    $words = array();
    $layout = (string) ($params['layout'] ?? '');
    $given = (int) ($template > 0) + (int) ($layout !== '') + (int) (isset($params['svg']) && ((string) $params['svg'] !== ''));

    $chart = $params['chart'] ?? null;
    $given += (int) ($chart !== null);
    $design = (int) ($params['design'] ?? 0);
    $given += (int) ($design > 0);
    $source = null;
    $drawing = (string) ($params['drawing'] ?? '');
    $three = null;
    $pixels = array();

    // A 3D drawing stands alone or under an svg (api_canvas_drawing3d.php).
    if (($given !== 1) && !(($drawing !== '') && ($given === 0))) {
        api_fail_validation(lang('Give svg, template, layout, chart or design, one of them.'), 'svg');
    }

    if (($drawing !== '') && ($given === 1) && ((string) ($params['svg'] ?? '') === '')) {
        api_fail_validation(lang('A 3D drawing goes alone or under an svg: leave out drawing, or the template, layout, chart or design.'), 'drawing');
    }

    if (($drawing === '') && !empty($params['operations'])) {
        api_fail_validation(lang('operations goes with drawing: it says what is made on the new canvas.'), 'operations');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_files.php');

    if ($drawing !== '') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_canvas_drawing3d.php');
        $three = ws_api_canvas_drawings($channel, $drawing, $params['operations'] ?? array(), (int) ($params['parent_id'] ?? 0));
        $made = ws_api_canvas_drawing_made($params, $three, ws_canvas_split_resolver((int) $channel['id'], $public), ws_canvas_write_file_resolver((int) $channel['id'], $public));
        $words = $made['words'] ?? array();
        $doc = $made['doc'];
    } elseif ($design > 0) {
        list($source, $read) = ws_api_canvas_design_read($channel, $design, $params['pages'] ?? null);
        $doc = ws_canvas_design_canvas($read, $source['path'], $source['name'], 0, $viewer);
    } elseif ($chart !== null) {
        $checked = is_array($chart) ? ws_canvas_chart_check($chart) : array('error' => 'chart_kind');

        if ($checked['error'] !== '') {
            api_fail_validation(ws_canvas_edit_error_text($checked['error']), 'chart');
        }

        $drawn = ws_canvas_chart_svg($checked['chart'], ws_canvas_chart_channel_tone($channel));
        $made = ws_canvas_from_svg($drawn['svg'], $drawn['background'], true, ws_canvas_split_resolver((int) $channel['id'], $public));

        if ($made['error'] !== '') {
            api_fail_validation(ws_canvas_from_svg_error_text($made['error']), 'chart');
        }

        $doc = $made['doc'];
    } elseif ($layout !== '') {
        $doc = ws_api_canvas_from_layout($layout, (string) ($params['theme'] ?? 'light'), $params['fill'] ?? null);
    } elseif ($template > 0) {
        $doc = ws_api_canvas_from_template($template, $params['fill'] ?? null, (int) $channel['id'], $public);
    } else {
        $mode = ws_canvas_split_mode($params['layers'] ?? null);
        $made = ($mode === null) ? array('error' => 'layers') : ws_canvas_from_svg($params['svg'] ?? '', (string) ($params['background'] ?? ''), ($mode === 'words') ? 'words' : ($mode === 'split'), ws_canvas_split_resolver((int) $channel['id'], $public));
        $words = $made['words'] ?? array();

        if ($made['error'] !== '') {
            api_fail_validation(ws_canvas_from_svg_error_text($made['error']), in_array($made['error'], array('background', 'layers'), true) ? $made['error'] : 'svg');
        }

        $doc = $made['doc'];
    }
    $doc->by = (object) $agent;

    if (ws_canvas_doc_json($doc) === '') {
        api_fail_validation(pg_image_editor_canvas_layers_why_text(pg_image_editor_canvas_unkept_why($doc)), 'svg');
    }

    $text = (string) ($params['text'] ?? '');
    $app_id = ws_api_writer_app_id();
    $name = ws_canvas_file_name((($layout !== '') && ((string) ($params['name'] ?? '') === '')) ? ws_canvas_layout_words($layout)['title'] : ((($source !== null) && ((string) ($params['name'] ?? '') === '')) ? pg_file_name_stem($source['name']) : ($params['name'] ?? '')));
    $png = ws_canvas_blank_png($doc->artboard->width, $doc->artboard->height, $doc->artboard->background);

    // The checks ws_message_send_file_bytes() makes, made first so that a
    // dry run meets the same refusals.
    $upload = ws_upload_check($viewer, $channel, $name, $png);

    if (!$upload['ok']) {
        api_fail_validation($upload['error'], 'svg');
    }

    $checked = ws_message_send_check($viewer, $channel, $text, array('app_id' => $app_id, 'file_id' => PHP_INT_MAX));

    if (!$checked['ok']) {
        api_fail_validation($checked['error'], 'text');
    }

    $parent_id = (int) ($params['parent_id'] ?? 0);
    $refused = ws_message_parent_check($channel, $parent_id);

    if ($refused !== '') {
        api_fail_validation($refused, 'parent_id');
    }

    // Claude's canvas answers the message of the request it works on.
    ws_api_claude_write_hold($channel, $parent_id);

    api_dry_run_stop('created', 'workspace_canvas', array(
        'channel_id' => (int) $channel['id'],
        'artboard'   => array('width' => (int) $doc->artboard->width, 'height' => (int) $doc->artboard->height, 'background' => (string) $doc->artboard->background),
        'layers'     => count($doc->layers),
        'parent_id'  => ($parent_id > 0) ? $parent_id : null,
        'warnings'   => ws_canvas_empty_frames_warnings(ws_canvas_empty_frames($doc)),
    ) + $words);

    // Read before anything is posted: without them there is no canvas.
    if ($three !== null) {
        $pixels = ws_api_canvas_drawing_pixels($doc, $three);
        ws_api_canvas_drawing_count($three, 1 + ws_canvas_design3d_count($params['operations'] ?? array()));
    }

    $result = ws_message_send_file_bytes($viewer, $channel, $text, $name, $png, array('app_id' => $app_id, 'parent_id' => $parent_id));

    if (!$result['ok']) {
        api_fail_validation($result['error'], 'text');
    }

    $row = ws_message($result['message_id']);

    // The words posted with it ask as a message's do: a person's, or an
    // application's, which wake only the registry's agents.
    if (function_exists('ws_message_ask_written')) {
        ws_api_assistants_carry_on(ws_message_ask_written($viewer, $channel, $row['id'], (string) $row['body'], ws_message_by_app($app_id)));
    }

    // A design file's pictures become files beside the canvas's file now
    // that it has a folder; the document is made again pointing at them.
    if ($source !== null) {
        $doc = ws_api_as_owner(function () use (&$read, $source, $row, $viewer) {
            return ws_canvas_design_canvas($read, $source['path'], $source['name'], (int) $row['file_id'], $viewer);
        });
        $doc->by = (object) $agent;
    }

    // The version keeps the document beside the blank picture, which the
    // server draws at once where it can.
    $why = '';

    if ($pixels && !ws_api_canvas_drawing_files($doc, $pixels, $row, $viewer)) {
        $why = 'failed';
    } elseif (pg_image_editor_canvas_keep((int) $row['file_id'], $doc, (int) $viewer['id'], 'agent', false, 0, $why)) {
        ws_canvas_draw_now($row);
    }

    $answer = array(
        'message' => ws_api_message_present($viewer, $row, ws_refs_resolve($viewer, ws_tokens($row['body']))),
        'canvas'  => ws_api_canvas_present($row, $doc),
        'layers_kept' => ($why === ''),
        'layers_why'  => pg_image_editor_canvas_layers_why_text($why),
    );

    if ($source !== null) {
        $answer['design'] = ws_canvas_design_report($read);
    }

    api_ok($answer + $words, 201);
}

/**
 * The design file a canvas is opened from (design: a message of the
 * channel carrying a .pptx) and its pages read, or the refusal.
 *
 * @param array $channel
 * @param int   $design the message's id
 * @param mixed $pages
 * @return array array(source: name and path, read)
 */
function ws_api_canvas_design_read($channel, $design, $pages)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_design.php');
    $source = ws_canvas_design_source($channel, $design);

    if ($source === null) {
        api_fail_validation(lang('design is a message of this channel that carries a design file (.pptx).'), 'design');
    }

    $read = ws_canvas_design_read($source['path'], $pages);

    if ($read['error'] === 'pages') {
        api_fail_validation(lang('pages lists page numbers of the design file, from 1.'), 'pages');
    }

    if ($read['error'] === 'scenes') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_board.php');
        api_fail_validation(lang(array('string' => 'A canvas holds at most {var:1} scenes.', 'vars' => ws_canvas_board_scene_max())), 'pages');
    }

    if ($read['error'] !== '') {
        api_fail_validation($read['error'], 'design');
    }

    return array($source, $read['read']);
}

/**
 * A canvas document from a template with its fill, marked pending for a
 * browser to draw, or the refusal.
 *
 * @param int   $template the template's file id
 * @param mixed $fill
 * @param int   $channel_id
 * @param bool  $public the agent may read Files
 * @return object decoded as objects
 */
function ws_api_canvas_from_template($template, $fill, $channel_id, $public)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_template_fill.php');
    $doc = ws_canvas_template_doc($template);

    if ($doc === null) {
        api_fail_validation(lang('That is not a canvas template: see GET /workspace/canvas/templates.'), 'template');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_layer_write.php');
    $filled = ws_canvas_template_fill($doc, $fill, ws_canvas_write_file_resolver($channel_id, $public));

    if ($filled['error'] !== '') {
        api_fail_validation(ws_canvas_template_fill_error_text($filled), 'fill');
    }

    $made = json_decode(json_encode($filled['doc']));
    $made->picture = 'pending';

    return $made;
}

/**
 * A canvas document from a ready layout with its fill, marked pending for
 * a browser to draw, or the refusal.
 *
 * @param string $layout a key of ws_canvas_layouts()
 * @param string $theme
 * @param mixed  $fill
 * @return object decoded as objects
 */
function ws_api_canvas_from_layout($layout, $theme, $fill)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_layouts.php');

    if (!isset(ws_canvas_layouts()[$layout])) {
        api_fail_validation(lang('That is not a ready layout: see layouts of GET /workspace/canvas/templates.'), 'layout');
    }

    if (!in_array($theme, ws_canvas_layout_themes(), true)) {
        api_fail_validation(lang('theme is light or dark.'), 'theme');
    }

    $filled = ws_canvas_layout_fill($layout, $theme, $fill);

    if ($filled['error'] !== '') {
        api_fail_validation(ws_canvas_layout_fill_error_text($filled), 'fill');
    }

    $made = json_decode(json_encode($filled['doc']));
    $made->picture = 'pending';

    return $made;
}

function ws_api_canvas_templates($params)
{
    ws_api_viewer();

    $list = array();

    foreach (pg_canvas_templates_rows() as $row) {
        $list[] = array('id' => $row['id'], 'name' => $row['name']) + $row['summary'];
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_layouts.php');
    api_ok(array('templates' => $list, 'layouts' => ws_canvas_layouts_list()));
}

function ws_api_canvas_guide($params)
{
    ws_api_viewer();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_guide.php');
    api_ok(array('text' => ws_canvas_guide_text(), 'values' => ws_canvas_guide_values()));
}

function ws_api_canvas_styles($params)
{
    ws_api_viewer();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_styles.php');
    api_ok(ws_canvas_styles_read());
}

function ws_api_canvas_fonts($params)
{
    ws_api_viewer();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_layer_write.php');
    api_ok(array('fonts' => ws_canvas_write_fonts()));
}

/**
 * The message as its drawing is read and written: the message's own
 * drawing, or the drawing a canvas carries beside its live page
 * (canvas_parts.php), as GET /workspace/canvases/{id} and the card take it.
 * A drawing added beside a page keeps its own file, so it is named by that
 * file, not by the page.
 *
 * @param array $message ws_messages row
 * @return array the row with the drawing's file as its file_id
 */
function ws_api_canvas_message($message)
{
    $part = function_exists('ws_canvas_part_message') ? ws_canvas_part_message($message, 'drawing') : null;

    if (!$part) {
        return $message;
    }

    if ((int) $part['file_id'] !== (int) $message['file_id']) {
        $part['file_name'] = pg_row_own_name((string) db_value("SELECT name FROM files WHERE id = '" . (int) $part['file_id'] . "'"), (int) $part['file_id']);
    }

    return $part;
}

function ws_api_canvas_get($params)
{
    $viewer = ws_api_viewer();

    // Claude in a talk with an assistant: the talk's own routes read there.
    $asked = ((int) $params['id'] > 0) ? ws_message((int) $params['id']) : null;

    if ($asked && function_exists('ws_api_claude_talk_canvas_stop')) {
        ws_api_claude_talk_canvas_stop((int) $asked['channel_id']);
    }

    $message = ws_api_canvas_message(ws_api_message_or_404($viewer, $params['id']));
    $canvas = ws_api_canvas_present($message);

    if ($canvas === null) {
        api_fail_not_found(lang('Canvas'));
    }

    api_ok($canvas);
}

/**
 * The canvas of a message as an agent of its channel edits it: the message,
 * its channel and the newest document, or the refusal.
 *
 * @param array $viewer
 * @param int   $id
 * @return array message, channel, agent, doc (decoded as arrays), version
 */
function ws_api_canvas_edit_target($viewer, $id)
{
    // Claude in a talk with an assistant: the talk's own routes edit there.
    $asked = ((int) $id > 0) ? ws_message((int) $id) : null;

    if ($asked && function_exists('ws_api_claude_talk_canvas_stop')) {
        ws_api_claude_talk_canvas_stop((int) $asked['channel_id']);
    }

    $message = ws_api_canvas_message(ws_api_message_or_404($viewer, $id));
    $channel = ws_api_channel_or_404($viewer, $message['channel_id']);

    if (!ws_can_post_channel($viewer, $channel)) {
        api_fail(403, 'forbidden', lang('You cannot post in that channel.'));
    }

    $agent = ws_api_canvas_agent($channel);
    $doc = ((int) $message['file_id'] > 0) ? ws_canvas_open_doc((int) $message['file_id']) : null;
    $newest = $doc ? pg_file_versions_newest((int) $message['file_id']) : null;

    if (!$doc || !$newest) {
        api_fail_not_found(lang('Canvas'));
    }

    return array(
        'message' => $message,
        'channel' => $channel,
        'agent'   => $agent,
        'doc'     => json_decode(json_encode($doc), true),
        'version' => (int) $newest['version_no'],
    );
}

function ws_api_canvas_edit($params)
{
    $viewer = ws_api_viewer();
    $target = ws_api_canvas_edit_target($viewer, $params['id']);

    if ((int) $params['version'] !== $target['version']) {
        api_fail(409, 'conflict', lang(array('string' => 'The canvas changed since: its newest version is {var:1}. Read it again.', 'vars' => $target['version'])));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_files.php');
    $operations = $params['operations'] ?? null;
    $three = null;

    // A 3D drawing added or drawn again, words on its things.
    if (ws_api_canvas_edit_three_d($operations)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_canvas_drawing3d.php');
        $three = ws_api_canvas_drawings($target['channel'], '', $operations);
    }

    $edited = ws_canvas_edit_apply($target['doc'], $operations, ws_canvas_split_resolver((int) $target['channel']['id'], api_has_scope(api_current_scopes(), 'files:read')), ws_canvas_write_file_resolver((int) $target['channel']['id'], api_has_scope(api_current_scopes(), 'files:read')), ws_canvas_chart_channel_tone($target['channel']), ws_canvas_data_table_resolver($viewer), $three);

    if ($edited['error'] !== '') {
        $where = ($edited['index'] >= 0) ? lang(array('string' => 'Operation {var:1}', 'vars' => $edited['index'])) . ': ' : '';

        $why = ws_canvas_edit_error_text($edited['error']);

        api_fail_validation($where . (($three !== null) ? ws_api_canvas_drawing_said($why, $three['request']) : $why), 'operations');
    }

    $doc = ws_api_canvas_edited_doc($target, $edited['doc']);
    $message = $target['message'];

    api_dry_run_stop('updated', 'workspace_canvas', array(
        'message_id' => (int) $message['id'],
        'version'    => $target['version'] + 1,
        'layers'     => count($doc->layers),
        'warnings'   => ws_canvas_empty_frames_warnings(ws_canvas_empty_frames($doc)),
    ) + ($edited['words'] ?? array()));

    $placing = ($three !== null) ? ws_canvas_design3d_count($operations) : 0;

    if ($placing > 0) {
        $pixels = ws_api_canvas_drawing_pixels($doc, $three);
        $newest = pg_file_versions_newest((int) $message['file_id']);

        // Asked again before a file is made: the full size took its time.
        if (!$newest || ((int) $newest['version_no'] !== $target['version'])) {
            ws_api_canvas_keep_failed((int) $message['file_id'], $target['version'], '');
        }

        ws_api_canvas_drawing_count($three, $placing);

        if (!ws_api_canvas_drawing_files($doc, $pixels, $message, $viewer)) {
            ws_api_canvas_drawing_count($three, -$placing);
            ws_api_canvas_drawing_fail(array('error' => ws_canvas_design3d_lost(), 'code' => 'away'), $three['request']);
        }
    }

    ws_api_canvas_edit_keep($viewer, $target, $doc);
    api_ok(ws_api_canvas_present($message) + ($edited['words'] ?? array()));
}

/**
 * Whether operations have to do with a 3D drawing: nothing of 3D is loaded
 * for the others. Pure.
 *
 * @param mixed $operations
 * @return bool
 */
function ws_api_canvas_edit_three_d($operations)
{
    foreach (is_array($operations) ? $operations : array() as $op) {
        if (is_array($op) && ((($op['op'] ?? '') === 'redraw') || (($op['type'] ?? '') === 'drawing3d') || array_key_exists('on', $op))) {
            return true;
        }
    }

    return false;
}

/**
 * The animation route: only the animation operations, then the edit's own
 * path (the version, the checks, the dry run and the keeping).
 *
 * @param array $params
 * @return void
 */
function ws_api_canvas_motion($params)
{
    foreach (is_array($params['operations'] ?? null) ? array_values($params['operations']) : array() as $i => $op) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_keys.php');

        if (!is_array($op) || !in_array((string) ($op['op'] ?? ''), ws_canvas_motion_ops(), true)) {
            api_fail_validation(lang(array('string' => 'Operation {var:1}', 'vars' => $i)) . ': ' . lang('Only key, key_move, key_remove, attach, detach, follow and detach_sound go to this route; other changes go to POST /workspace/messages/{id}/canvas.'), 'operations');
        }
    }

    ws_api_canvas_edit($params);
}

/**
 * An edited document signed by the agent, or the refusal of one that
 * cannot be kept. Never returns on a refusal.
 *
 * @param array $target ws_api_canvas_edit_target()
 * @param array $edited the document, decoded as arrays
 * @return object decoded as objects
 */
function ws_api_canvas_edited_doc($target, $edited)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_edit.php');
    $doc = ws_canvas_edit_doc_object($edited);

    if ($doc === null) {
        api_fail_validation(pg_image_editor_canvas_layers_why_text(pg_image_editor_canvas_unkept_why($doc)), 'operations');
    }

    $doc->by = (object) $target['agent'];

    if (ws_canvas_doc_json($doc) === '') {
        api_fail_validation(pg_image_editor_canvas_layers_why_text(pg_image_editor_canvas_unkept_why($doc)), 'operations');
    }

    return $doc;
}

/**
 * An agent's edit kept as the canvas's new version: pruned, drawn where the
 * server draws, its author told, the message touched. The edit and a
 * placed stock photo share it.
 *
 * @param array  $viewer
 * @param array  $target ws_api_canvas_edit_target()
 * @param object $doc    ws_api_canvas_edited_doc()
 * @return void
 */
function ws_api_canvas_edit_keep($viewer, $target, $doc)
{
    $message = $target['message'];

    $why = '';

    if (!pg_image_editor_canvas_keep((int) $message['file_id'], $doc, (int) $viewer['id'], 'agent', false, $target['version'], $why)) {
        ws_api_canvas_keep_failed((int) $message['file_id'], $target['version'], $why);
    }

    pg_file_versions_prune((int) $message['file_id']);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_draw.php');
    ws_canvas_draw_now($message);

    // A person's canvas: its author hears that an agent changed it.
    if (($message['sender_kind'] === 'user') && ((int) $message['sender_id'] !== (int) $viewer['id'])) {
        ws_notify((int) $message['sender_id'], 'canvas_edited', array('channel_id' => (int) $message['channel_id'], 'message_id' => (int) $message['id'], 'actor_id' => 0));
    }

    // The message carries a new version, pending or drawn by the server:
    // open conversations and a client reading the channel's changes fetch
    // it again, as after Pinegrap AI's edit (canvas_ai.php). The server's
    // drawing touches it too, but only when it draws.
    ws_message_touch((int) $message['id']);
}

/**
 * The refusal of an agent's version that was not kept: 409 conflict when
 * somebody saved the canvas while the change was being made (a person in
 * the Artifact Canvas, another agent), else 503 with the reason. Never
 * returns.
 *
 * @param int    $file_id
 * @param int    $version the version the change was made against
 * @param string $why     pg_image_editor_canvas_keep()'s reason
 * @return void
 */
function ws_api_canvas_keep_failed($file_id, $version, $why)
{
    $newest = pg_file_versions_newest((int) $file_id);
    $now = $newest ? (int) $newest['version_no'] : 0;

    if ($now !== (int) $version) {
        api_fail(409, 'conflict', lang(array('string' => 'The canvas changed since: its newest version is {var:1}. Read it again.', 'vars' => $now)));
    }

    api_fail(503, 'service_unavailable', pg_image_editor_canvas_layers_why_text($why));
}

/**
 * The Unsplash access key a source needs: '' for the free photos; for Unsplash
 * the site's key, or the refusal when it is not set up. Never returns on a
 * refusal; the key itself is never in an answer.
 *
 * @param string $source
 * @return string
 */
function ws_api_canvas_photo_key($source)
{
    if ($source !== 'unsplash') {
        return '';
    }

    $key = pg_unsplash_key();

    if ($key === '') {
        api_fail_validation(lang('Unsplash is not set up on this site: its access key is typed on Connections, Unsplash.'), 'source');
    }

    return $key;
}

// The refusal of a source that is busy or did not answer; nothing for ''.
function ws_api_canvas_photo_down($error)
{
    if ($error === 'busy') {
        api_fail(503, 'service_unavailable', lang('The photo source is busy. Try again later.'));
    }

    if ($error !== '') {
        api_fail(503, 'service_unavailable', lang('The photo source did not answer. Try again later.'));
    }
}

function ws_api_canvas_photos($params)
{
    $source = (string) $params['source'];
    $key = ws_api_canvas_photo_key($source);
    $q = trim((string) ($params['q'] ?? ''));
    $page = max(1, (int) ($params['page'] ?? 1));

    if (($source === 'openverse') && ($q === '')) {
        api_fail_validation(lang('q is the words to search the free photos for.'), 'q');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_photos.php');
    $found = ws_canvas_photo_search($source, $q, $page, $key);
    ws_api_canvas_photo_down($found['error']);

    $photos = array();

    foreach ($found['photos'] as $record) {
        $photos[] = ws_canvas_photo_answer($source, $record);
    }

    api_ok(array('source' => $source, 'page' => $page, 'more' => (bool) $found['more'], 'photos' => $photos));
}

/**
 * A picture add operation on the target's document with the photo as its
 * picture: the box and name given, the rest the editor's defaults. Pure.
 *
 * @param array $target  ws_api_canvas_edit_target()
 * @param array $params
 * @param array $picture ws_canvas_photo_picture()
 * @return array ws_canvas_edit_apply()'s
 */
function ws_api_canvas_photo_apply($target, $params, $picture)
{
    $op = array('op' => 'add', 'type' => 'picture', 'file' => 'photo');

    foreach (array('x', 'y', 'w', 'h', 'name') as $key) {
        if (isset($params[$key])) {
            $op[$key] = $params[$key];
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_edit.php');

    return ws_canvas_edit_apply($target['doc'], array($op), null, function () use ($picture) {
        return $picture;
    });
}

function ws_api_canvas_photo_place($params)
{
    $viewer = ws_api_viewer();
    $target = ws_api_canvas_edit_target($viewer, $params['id']);

    if ((int) $params['version'] !== $target['version']) {
        api_fail(409, 'conflict', lang(array('string' => 'The canvas changed since: its newest version is {var:1}. Read it again.', 'vars' => $target['version'])));
    }

    $source = (string) $params['source'];
    $key = ws_api_canvas_photo_key($source);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_photos.php');
    $found = ws_canvas_photo_find($source, (string) $params['photo'], $key);

    if ($found['error'] === 'missing') {
        api_fail_validation(lang('photo is the id of a photo of that source, from GET /workspace/canvas/photos.'), 'photo');
    }

    ws_api_canvas_photo_down($found['error']);
    $record = $found['record'];

    // The box and the name are checked on the photo's own size before
    // anything is downloaded or written.
    $checked = ws_api_canvas_photo_apply($target, $params, ws_canvas_photo_picture($source, $record, array()));

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_edit.php');

    if ($checked['error'] !== '') {
        api_fail_validation(ws_canvas_edit_error_text($checked['error']), (strpos($checked['error'], 'name') === 0) ? 'name' : 'x');
    }

    $message = $target['message'];

    api_dry_run_stop('updated', 'workspace_canvas', array(
        'message_id' => (int) $message['id'],
        'version'    => $target['version'] + 1,
        'layers'     => count($checked['doc']['layers']),
        'warnings'   => ws_canvas_empty_frames_warnings(ws_canvas_empty_frames($checked['doc'])),
        'photo'      => array('source' => $source, 'id' => $record['id']),
    ));

    if ($source === 'openverse') {
        $folder = (int) db_value("SELECT folder FROM files WHERE id = '" . (int) $message['file_id'] . "'");
        $file = ws_api_as_owner(function () use ($record, $folder, $viewer) {
            return ws_canvas_photo_keep($record, $folder, $viewer);
        });

        if ($file === null) {
            api_fail(503, 'service_unavailable', lang('The photo could not be downloaded and kept. Try again later.'));
        }
    } else {
        ws_canvas_photo_unsplash_track($record, $key);
        $file = array();
    }

    $picture = ws_canvas_photo_picture($source, $record, $file);
    $edited = ws_api_canvas_photo_apply($target, $params, $picture);

    if ($edited['error'] !== '') {
        api_fail_validation(ws_canvas_edit_error_text($edited['error']), 'x');
    }

    ws_api_canvas_edit_keep($viewer, $target, ws_api_canvas_edited_doc($target, $edited['doc']));

    $layers = $edited['doc']['layers'];
    $layer = end($layers);

    api_ok(ws_api_canvas_present($message) + array('photo' => array(
        'layer'  => (string) $layer['id'],
        'source' => $source,
        'id'     => (string) $record['id'],
        'credit' => ws_canvas_photo_credit_line($picture['credit']),
    )));
}

/**
 * The canvas document a call's SVG makes, signed by the agent, or the
 * refusal. Never returns on a refusal.
 *
 * @param array $params  svg, background, layers
 * @param array $channel
 * @param array $agent   id, kind, handle
 * @param array $words   filled with ws_canvas_words_report() for layers words
 * @return object decoded as objects
 */
function ws_api_canvas_svg_doc($params, $channel, $agent, &$words = array())
{
    $public = api_has_scope(api_current_scopes(), 'files:read');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_files.php');
    $mode = ws_canvas_split_mode($params['layers'] ?? null);
    $made = ($mode === null) ? array('error' => 'layers') : ws_canvas_from_svg($params['svg'] ?? '', (string) ($params['background'] ?? ''), ($mode === 'words') ? 'words' : ($mode === 'split'), ws_canvas_split_resolver((int) $channel['id'], $public));
    $words = $made['words'] ?? array();

    if ($made['error'] !== '') {
        api_fail_validation(ws_canvas_from_svg_error_text($made['error']), in_array($made['error'], array('background', 'layers'), true) ? $made['error'] : 'svg');
    }

    $doc = $made['doc'];
    $doc->by = (object) $agent;

    if (ws_canvas_doc_json($doc) === '') {
        api_fail_validation(pg_image_editor_canvas_layers_why_text(pg_image_editor_canvas_unkept_why($doc)), 'svg');
    }

    return $doc;
}

/**
 * Draws the canvas of a message anew from SVG, as the agent of its
 * channel: the version the call was made against is checked, then the
 * document is kept as the next version and its picture drawn. The
 * canvas's own address writes through here (api_canvases.php); the caller
 * has checked that the person may post in the channel. Never returns on a
 * refusal.
 *
 * @param array $viewer
 * @param array $message ws_messages row carrying the drawing
 * @param array $channel
 * @param array $params  version, svg, background, layers
 * @return array ws_canvas_words_report() for layers words, else empty
 */
function ws_api_canvas_new_version($viewer, $message, $channel, $params)
{
    $agent = ws_api_canvas_agent($channel);
    $newest = pg_file_versions_newest((int) $message['file_id']);
    $version = $newest ? (int) $newest['version_no'] : 0;

    if ((int) $params['version'] !== $version) {
        api_fail(409, 'conflict', lang(array('string' => 'The canvas changed since: its newest version is {var:1}. Read it again.', 'vars' => $version)));
    }

    $words = array();
    $doc = ws_api_canvas_svg_doc($params, $channel, $agent, $words);

    api_dry_run_stop('updated', 'workspace_canvas', array(
        'message_id' => (int) $message['id'],
        'version'    => $version + 1,
        'layers'     => count($doc->layers),
        'warnings'   => ws_canvas_empty_frames_warnings(ws_canvas_empty_frames($doc)),
    ) + $words);

    $why = '';

    if (!pg_image_editor_canvas_keep((int) $message['file_id'], $doc, (int) $viewer['id'], 'agent', false, $version, $why)) {
        ws_api_canvas_keep_failed((int) $message['file_id'], $version, $why);
    }

    pg_file_versions_prune((int) $message['file_id']);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_draw.php');
    ws_canvas_draw_now($message);

    // A person's canvas: its author hears that an agent changed it.
    if (($message['sender_kind'] === 'user') && ((int) $message['sender_id'] !== (int) $viewer['id'])) {
        ws_notify((int) $message['sender_id'], 'canvas_edited', array('channel_id' => (int) $message['channel_id'], 'message_id' => (int) $message['id'], 'actor_id' => 0));
    }

    ws_message_touch((int) $message['id']);

    return $words;
}

function ws_api_canvas_save($params)
{
    $viewer = ws_api_viewer();
    $target = ws_api_canvas_edit_target($viewer, $params['id']);
    $agent = ws_api_proposal_agent(true);
    $message = $target['message'];
    $channel = $target['channel'];

    if (!ws_proposals_ready()) {
        api_fail(503, 'service_unavailable', lang('The database has to be updated first.'));
    }

    $state = ws_canvas_message_state((int) $message['file_id']);

    if ($state && !empty($state['pending'])) {
        api_fail(409, 'conflict', lang('The canvas has no picture to save yet: a member of the channel opens it and the picture is drawn.'));
    }

    $format = (string) ($params['format'] ?? 'png');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_save.php');
    $name = ws_canvas_save_name($params['name'] ?? null, (string) $message['file_name'], $format);
    $change = ws_canvas_save_change((int) $message['id'], (int) $params['folder_id'], $name, $format);

    if ((string) ($params['description'] ?? '') !== '') {
        $change['fields']['description'] = (string) $params['description'];
    }

    ws_api_proposal_scopes(array($change));

    // The person the file is saved for is told, whatever the text says.
    $text = trim((string) ($params['text'] ?? ''));
    $text = ($text !== '') ? $text : lang(array('string' => 'Save the canvas into Files as {var:1}.', 'vars' => $name));
    $mention = '<@user:' . (int) $viewer['id'] . '>';

    if (strpos($text, $mention) === false) {
        $text = $mention . ' ' . $text;
    }

    $app_id = ws_api_writer_app_id();
    $checked = ws_message_send_check($viewer, $channel, $text, array('app_id' => $app_id));

    if (!$checked['ok']) {
        api_fail_validation($checked['error'], 'text');
    }

    $rows = ws_api_proposal_rows(array($change), $viewer, $channel['id'], 0);
    $at_once = ws_agent_tier_allows(ws_channel_agent_tier_of((int) $channel['id'], $agent), ws_changes_tier(array($change)));

    ws_api_proposal_limit($agent, $viewer);

    $warnings = ws_canvas_empty_frames_warnings(ws_canvas_empty_frames($target['doc']));

    api_dry_run_stop($at_once ? 'created' : 'proposed', 'workspace_canvas_save', array(
        'message_id' => (int) $message['id'],
        'folder_id'  => (int) $params['folder_id'],
        'name'       => $name,
        'format'     => $format,
        'at_once'    => $at_once,
        'warnings'   => $warnings,
    ));

    $result = ws_proposal_store($viewer, $agent, array('channel' => $channel), $text, $rows, $app_id);

    if (!$result['ok']) {
        ws_api_proposal_store_failed($result);
    }

    ws_api_log(lang(array('string' => 'A canvas save proposed in #{var:1}', 'vars' => $channel['name'])));

    // Within the agent's tier the save is applied at once (agent_tiers.php);
    // the decision under it names the file in the channel.
    ws_agent_apply_within_tier($viewer, (int) $result['request_id'], $agent, $channel);

    $file_id = (int) db_value("SELECT record_id FROM ws_ai_changes WHERE request_id = '" . (int) $result['request_id'] . "' AND status = 'applied' LIMIT 1");
    $stored = ($file_id > 0) ? (string) db_value("SELECT name FROM files WHERE id = '" . $file_id . "'") : '';

    api_ok(array(
        'saved'     => ($stored !== ''),
        'file_id'   => ($stored !== '') ? $file_id : null,
        'file_name' => ($stored !== '') ? $stored : null,
        'file_url'  => ($stored !== '') ? URL_SCHEME . HOSTNAME_SETTING . PATH . encode_url_path($stored) : null,
        'layers_kept' => ($stored !== '') ? ws_canvas_save_layers_kept($file_id) : null,
        'warnings'  => $warnings,
        'proposal'  => ws_api_proposal_present($viewer, ws_api_proposal_or_404($result['request_id'])),
    ), 201);
}
