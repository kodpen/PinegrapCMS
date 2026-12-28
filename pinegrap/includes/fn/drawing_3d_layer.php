<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A 3D drawing as a picture layer of a canvas: the layer's field drawing3d
 * (the recipe, the places of its things), what a person is told when nothing
 * is drawn, the Artifact Canvas's three actions, and the full sizes a
 * document still waits for (pg_drawing_3d_settle()). The address itself is
 * asked by includes/fn/drawing_3d.php alone; the editor's side is
 * assets/js/pg_image_editor_drawing3d.js.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/drawing_3d.php');

// The orders one person may send in a minute, and the bytes of one recipe.
if (!defined('PG_DRAWING_3D_PER_MINUTE')) {
    define('PG_DRAWING_3D_PER_MINUTE', 30);
}

if (!defined('PG_DRAWING_3D_SCENE_BYTES')) {
    define('PG_DRAWING_3D_SCENE_BYTES', 60000);
}

// ── The layer's field ────────────────────────────────────────────────────────

/**
 * A thing's names by language: its names where the catalogue carries them,
 * else its en and tr. Pure.
 *
 * @param stdClass $thing an entry of the catalogue's things
 * @return array language code => name
 */
function pg_drawing_3d_thing_names(stdClass $thing)
{
    $names = array();

    foreach (get_object_vars((($thing->names ?? null) instanceof stdClass) ? $thing->names : (object) array('en' => $thing->en ?? null, 'tr' => $thing->tr ?? null)) as $code => $name) {
        if (is_string($name) && ($name !== '') && (preg_match('/\A[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})?\z/', (string) $code) === 1)) {
            $names[$code] = mb_substr($name, 0, 80);
        }
    }

    return $names;
}

/**
 * The drawing's name by language: its first thing the catalogue knows
 * (pg_drawing_3d_thing_names()). Pure.
 *
 * @param mixed         $scene     the recipe, decoded as objects
 * @param stdClass|null $catalogue
 * @return stdClass|null language code => name
 */
function pg_drawing_3d_name($scene, $catalogue)
{
    $things = $catalogue->things ?? null;
    $items = $scene->items ?? null;

    foreach (is_array($items) ? $items : array() as $item) {
        $object = $item->object ?? null;
        $thing = (($things instanceof stdClass) && is_string($object) && ($object !== '')) ? ($things->{$object} ?? null) : null;

        if (!($thing instanceof stdClass)) {
            continue;
        }

        $names = pg_drawing_3d_thing_names($thing);

        if ($names) {
            return (object) $names;
        }
    }

    return null;
}

/**
 * The field drawing3d a finished drawing gives its layer. scene is the
 * recipe's JSON text, not an object: a document is read as arrays in many
 * places, where an empty {} comes back as [], which the address refuses.
 * Pure.
 *
 * @param string        $id
 * @param string        $kind      draft or final
 * @param mixed         $result    the answer's result
 * @param stdClass|null $catalogue for the name
 * @return array|null scene, kind, id, name, size, names, items, free,
 *                    beside; null without a recipe or with one too large to keep
 */
function pg_drawing_3d_field($id, $kind, $result, $catalogue = null)
{
    $scene = $result->scene ?? null;
    $text = ($scene instanceof stdClass) ? (string) json_encode($scene, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '';

    if (($text === '') || (strlen($text) > PG_DRAWING_3D_SCENE_BYTES)) {
        return null;
    }

    $field = array('scene' => $text, 'kind' => ($kind === 'final') ? 'final' : 'draft', 'id' => (string) $id);
    $name = pg_drawing_3d_name($scene, $catalogue);

    if ($name !== null) {
        $field['name'] = $name;
    }

    $field += pg_drawing_3d_words_field($result, $catalogue);

    foreach (array('items', 'free', 'beside') as $part) {
        $field[$part] = (($result->{$part} ?? null) instanceof stdClass) ? $result->{$part} : new stdClass();
    }

    return $field;
}

// ── What a person is told ────────────────────────────────────────────────────

/**
 * A moment's time of day in the reader's time zone and the site's clock.
 *
 * @param int $timestamp
 * @return string
 */
function pg_drawing_3d_clock($timestamp)
{
    $zone = pg_time_uses_user_zone(array()) ? (string) USER_TIMEZONE : '';

    if ($zone === '') {
        return pg_short_time_text($timestamp, 'time');
    }

    $date = new DateTime('@' . (int) $timestamp);
    $date->setTimezone(pg_timezone_object($zone));

    return $date->format(pg_short_time_pattern('time'));
}

/**
 * An answer about a drawing as the canvas reads it.
 *
 * @param array    $read    pg_drawing_3d_order()'s or _read()'s
 * @param array    $context pg_drawing_3d_call()'s; clock (function (time))
 * @return array id; state (running, done, refused, failed, used, busy, away,
 *               off); wait (seconds until it may be asked again, 0 for none);
 *               message and details, for a person; field, of a finished one
 */
function pg_drawing_3d_told(array $read, array $context = array())
{
    $body = $read['body'];
    $state = $read['result'];
    $told = array('id' => (string) $read['id'], 'state' => $state, 'wait' => max(0, (int) $read['wait']), 'message' => '', 'details' => '');

    if ($state === 'running') {
        return $told;
    }

    if ($state === 'done') {
        $field = pg_drawing_3d_field($told['id'], (string) ($body->kind ?? ''), $body->result ?? null, pg_drawing_3d_catalogue($context)['body']);

        if ($field !== null) {
            return $told + array('field' => $field);
        }

        $state = 'refused';
    }

    if ($state === 'refused') {
        $reason = $body->reason ?? '';

        return array('state' => 'refused', 'message' => lang('This drawing cannot be made.'), 'details' => is_string($reason) ? mb_substr($reason, 0, 1000) : '') + $told;
    }

    if ($state === 'used') {
        $clock = $context['clock'] ?? 'pg_drawing_3d_clock';

        $by = array('daily_site_drawings_used' => 'site', 'applications_share_used' => 'applications')[$body->reason ?? ''] ?? 'licence';

        return array('message' => pg_drawing_3d_used_text($by, (string) call_user_func($clock, (int) ($context['now'] ?? time()) + $told['wait']))) + $told;
    }

    // A call built wrong is a drawing that failed: asking again changes
    // nothing.
    if (in_array($state, array('failed', 'stopped', 'missing'), true) || ($read['fault'] !== '')) {
        return array('state' => 'failed', 'message' => ($read['fault'] !== '') ? lang('3D drawings cannot be made for now. Try again later.') : lang('The drawing was not finished.')) + $told;
    }

    return array('state' => in_array($state, array('off', 'busy'), true) ? $state : 'away', 'message' => lang('3D drawings cannot be made for now. Try again later.')) + $told;
}

// ── A finished drawing's pixels ──────────────────────────────────────────────

/**
 * The picture of a finished drawing: a final's original, else the picture.
 * One the address no longer has, a day old, is drawn anew from what the site
 * kept of its order.
 *
 * @param string $id
 * @param array  $context pg_drawing_3d_call()'s
 * @param int    $wait    the seconds one drawn anew is waited for, 0 to 10
 * @return array result (pg_drawing_3d_file()'s, or how far the drawing is),
 *               bytes, type (the media type)
 */
function pg_drawing_3d_picture($id, array $context = array(), $wait = 0)
{
    $answer = pg_drawing_3d_kept($id, $context)->answer ?? null;
    $read = array('result' => 'missing');

    if (is_array($answer->result->files ?? null)) {
        $read = pg_drawing_3d_answer_picture($id, $answer, $context);
    }

    if ($read['result'] !== 'missing') {
        return $read;
    }

    $read = pg_drawing_3d_read($id, $wait, $context);

    if ($read['result'] !== 'done') {
        return array('result' => $read['result'], 'bytes' => '', 'type' => '');
    }

    return pg_drawing_3d_answer_picture($id, $read['body'], $context);
}

/**
 * The picture among the files of a finished drawing's answer.
 *
 * @param string   $id
 * @param stdClass $answer
 * @param array    $context
 * @return array pg_drawing_3d_picture()'s
 */
function pg_drawing_3d_answer_picture($id, stdClass $answer, array $context)
{
    $files = array();

    foreach (is_array($answer->result->files ?? null) ? $answer->result->files : array() as $file) {
        if (($file instanceof stdClass) && is_string($file->what ?? null)) {
            $files[$file->what] = $file;
        }
    }

    $file = $files['original'] ?? $files['picture'] ?? null;

    if ($file === null) {
        return array('result' => 'failed', 'bytes' => '', 'type' => '');
    }

    $read = pg_drawing_3d_file((string) $id, $file, $context);

    return array('result' => $read['result'], 'bytes' => $read['bytes'], 'type' => is_string($file->type ?? null) ? $file->type : '');
}

// ── A document that still waits ──────────────────────────────────────────────

/**
 * The layers of a document, the open scene's and the closed scenes', that
 * wait for a full size. Pure.
 *
 * @param mixed $doc decoded as objects
 * @return stdClass[]
 */
function pg_drawing_3d_wanted($doc)
{
    $lists = array($doc->layers ?? null);
    $wanted = array();

    foreach (is_array($doc->scenes ?? null) ? $doc->scenes : array() as $scene) {
        $lists[] = $scene->layers ?? null;
    }

    foreach ($lists as $layers) {
        foreach (is_array($layers) ? $layers : array() as $layer) {
            $field = $layer->drawing3d ?? null;

            if (($field instanceof stdClass) && is_string($field->want ?? null) && ($field->want !== '') && is_string($field->scene ?? null)) {
                $wanted[] = $layer;
            }
        }
    }

    return $wanted;
}

/**
 * The full sizes a document waits for, put in their drafts' places before
 * the server uses it, in every scene. A refused or failed one leaves the
 * draft as the picture it is; one that is not ready in time, or that the
 * day has no room for, is waited for on.
 *
 * Nothing holds a session while it waits: with one open, only what is ready
 * at once is taken.
 *
 * @param mixed    $doc     decoded as objects; its layers are changed
 * @param callable $keep    keeps a picture: ($bytes, $type, $name) gives id
 *                          and url, or null; type is a media type
 * @param int      $seconds the most it waits, all drawings together
 * @param array    $context pg_drawing_3d_call()'s; session (whether one is
 *                          open)
 * @return int how many layers changed
 */
function pg_drawing_3d_settle($doc, $keep, $seconds = 20, array $context = array())
{
    $wanted = pg_drawing_3d_wanted($doc);

    if (!$wanted || !pg_drawing_3d_offered($context)) {
        return 0;
    }

    $left = ($context['session'] ?? (session_status() === PHP_SESSION_ACTIVE)) ? 0 : max(0, (int) $seconds);
    $orders = array();
    $changed = 0;

    // All are ordered first, so they are drawn while the first is waited for.
    foreach ($wanted as $layer) {
        $key = $layer->drawing3d->scene;
        $orders[$key] = $orders[$key] ?? pg_drawing_3d_order('final', $key, array(), 0, $context);
    }

    foreach ($orders as $key => $read) {
        while (($read['result'] === 'running') && ($left > 0)) {
            $wait = min(5, $left);
            $left -= $wait;
            $read = pg_drawing_3d_read($read['id'], $wait, $context);
        }

        $told = pg_drawing_3d_told($read, $context);
        $file = null;

        if ($told['state'] === 'done') {
            $picture = pg_drawing_3d_picture($told['id'], $context);
            $names = (array) ($told['field']['name'] ?? array());
            $file = ($picture['result'] === 'ok') ? call_user_func($keep, $picture['bytes'], $picture['type'], (string) ($names['en'] ?? reset($names))) : null;
        }

        foreach ($wanted as $layer) {
            if ((string) $layer->drawing3d->scene !== (string) $key) {
                continue;
            }

            if ($file !== null) {
                $change = $layer->drawing3d->change ?? null;
                $turn = $layer->drawing3d->turn ?? null;
                $loop = $layer->drawing3d->loop ?? null;
                $from = $layer->drawing3d->id ?? '';
                $layer->src = $file['url'];
                $layer->fileId = (int) $file['id'];
                $layer->drawing3d = (object) $told['field'];

                // Changed by hand and not drawn yet: the canvas orders it.
                if (is_string($change)) {
                    $layer->drawing3d->change = $change;
                }

                // The same thing in another size: its turning object stays.
                if ($turn instanceof stdClass) {
                    $layer->drawing3d->turn = $turn;
                }

                // Its movements; a loop of the draft is one of its full size.
                if ($loop instanceof stdClass) {
                    if (($loop->of ?? null) === $from) {
                        $loop->of = $told['id'];
                    }

                    $layer->drawing3d->loop = $loop;
                }

                $changed++;
            } elseif (in_array($told['state'], array('refused', 'failed'), true)) {
                unset($layer->drawing3d->want);
                $changed++;
            }
        }
    }

    return $changed;
}

// ── Words and pictures laid on a thing ───────────────────────────────────────
//
// A layer laid on a thing keeps on: { layer, item, n, fit }, and size and
// words where they are needed; assets/js/pg_image_editor_drawing3d.js says
// what each is. The functions here are the twins of the editor's, held by
// tests/drawing_3d_words_test.php; they read layers decoded as arrays.

/**
 * What the field keeps for them: size, the picture's in pixels, by which a
 * stretched drawing is known, and names, by its id each thing's name by
 * language words can be laid on, where there are several. Pure.
 *
 * @param mixed         $result    the answer's result
 * @param stdClass|null $catalogue
 * @return array size, names; each only where there is one
 */
function pg_drawing_3d_words_field($result, $catalogue)
{
    $size = array((int) ($result->width ?? 0), (int) ($result->height ?? 0));
    $field = (min($size) > 0) ? array('size' => $size) : array();
    $places = 0;
    $names = array();

    foreach (is_array($result->scene->items ?? null) ? $result->scene->items : array() as $item) {
        $id = $item->id ?? null;
        $write = is_string($id) ? ($result->items->{$id}->write ?? null) : null;

        if (!is_array($write) || !$write) {
            continue;
        }

        $places++;
        $object = $item->object ?? null;
        $thing = is_string($object) && ($object !== '') ? ($catalogue->things->{$object} ?? null) : null;
        $name = ($thing instanceof stdClass) ? pg_drawing_3d_thing_names($thing) : array();

        if ($name) {
            $names[$id] = (object) $name;
        }
    }

    return $field + ((($places > 1) && $names) ? array('names' => (object) $names) : array());
}

/**
 * A layer's tie to a thing. Pure.
 *
 * @param mixed $layer
 * @return array|null layer, item, n, fit; null without a well formed one
 */
function pg_drawing_3d_tie($layer)
{
    $on = is_array($layer) ? ($layer['on'] ?? null) : null;

    return (is_array($on) && is_string($on['layer'] ?? null) && is_string($on['item'] ?? null))
        ? array('n' => max(0, (int) ($on['n'] ?? 0)), 'fit' => !empty($on['fit'])) + $on : null;
}

/**
 * Place $n of a thing as the drawing's answer names it. Pure.
 *
 * @param mixed  $layer the drawing's
 * @param string $item
 * @param int    $n
 * @return array|null middle, width, height, angle, ground, ink
 */
function pg_drawing_3d_write($layer, $item, $n)
{
    $field = is_array($layer) ? ($layer['drawing3d'] ?? null) : null;

    if (!is_array($field) || !in_array($layer['type'] ?? '', array('image', 'frame'), true) || empty($layer['src']) || !is_string($field['scene'] ?? null) || empty($field['id'])) {
        return null;
    }

    $write = $field['items'][$item]['write'][$n] ?? null;
    $number = function ($value) {
        return is_int($value) || is_float($value);
    };

    return (is_array($write) && $number($write['middle'][0] ?? null) && $number($write['middle'][1] ?? null) && $number($write['width'] ?? null) && $number($write['height'] ?? null)
        && ($write['width'] > 0) && ($write['height'] > 0)) ? $write : null;
}

/**
 * An angle between -180 and 180. Pure.
 *
 * @param float $degrees
 * @return float
 */
function pg_drawing_3d_turn($degrees)
{
    return $degrees - 360 * floor(($degrees + 180) / 360);
}

/**
 * The box a picture layer's whole picture has, unturned: the layer's, or
 * the photo's of the frame a crop made (M.frameFit()). Pure.
 *
 * @param array $layer
 * @return array|null x, y, w, h
 */
function pg_drawing_3d_picture_box($layer)
{
    $box = array();

    foreach (array('x', 'y', 'w', 'h', 'pw', 'ph', 'zoom', 'fx', 'fy') as $key) {
        $box[$key] = is_numeric($layer[$key] ?? null) ? (float) $layer[$key] : 0.0;
    }

    if (($box['w'] <= 0) || ($box['h'] <= 0)) {
        return null;
    }

    if ($layer['type'] !== 'frame') {
        return array_slice($box, 0, 4);
    }

    // A device's screen holds no drawing: a crop makes a plain rectangle.
    if (($box['pw'] <= 0) || ($box['ph'] <= 0) || (($layer['shape'] ?? '') !== 'rect')) {
        return null;
    }

    $scale = max($box['w'] / $box['pw'], $box['h'] / $box['ph']) * max(1, min(8, $box['zoom'] ?: 1));
    $w = $box['pw'] * $scale;
    $h = $box['ph'] * $scale;

    return array(
        'x' => $box['x'] + ($box['w'] - $w) / 2 + max(-1, min(1, $box['fx'])) * ($w - $box['w']) / 2,
        'y' => $box['y'] + ($box['h'] - $h) / 2 + max(-1, min(1, $box['fy'])) * ($h - $box['h']) / 2,
        'w' => $w,
        'h' => $h,
    );
}

/**
 * Where a place of a thing stands on the canvas (M.drawing3dPlace(), which
 * says how a stretched, mirrored and cropped drawing is read). Pure.
 *
 * @param mixed  $layer the drawing's
 * @param string $item
 * @param int    $n
 * @param bool   $whole also what a crop cut away
 * @return array|null x, y, w, h, rot, ground, ink
 */
function pg_drawing_3d_place($layer, $item, $n = 0, $whole = false)
{
    $write = pg_drawing_3d_write($layer, $item, $n);
    $pic = $write ? pg_drawing_3d_picture_box($layer) : null;

    if (!$pic) {
        return null;
    }

    $size = $layer['drawing3d']['size'] ?? null;
    $size = (is_array($size) && (($size[0] ?? 0) > 0) && (($size[1] ?? 0) > 0)) ? $size : array($pic['w'], $pic['h']);
    $kx = $pic['w'] / $size[0];
    $ky = $pic['h'] / $size[1];
    $flip = !empty($layer['mirror']) && ($layer['type'] === 'image');
    $a = ($flip ? -1 : 1) * (float) ($write['angle'] ?? 0) * M_PI / 180;
    $wide = $write['width'] / 100 * $size[0];
    $high = $write['height'] / 100 * $size[1];
    $ux = $wide * cos($a) * $kx;
    $uy = $wide * sin($a) * $ky;
    $vx = -$high * sin($a) * $kx;
    $vy = $high * cos($a) * $ky;
    $w = hypot($ux, $uy);
    $h = abs($ux * $vy - $uy * $vx) / $w;
    $slant = abs($ux * $vx + $uy * $vy) / $w;
    $part = ($slant > 0) ? min(1, $w / (2 * $slant)) : 1;
    $cx = $pic['x'] + $pic['w'] * ($flip ? 100 - $write['middle'][0] : $write['middle'][0]) / 100;
    $cy = $pic['y'] + $pic['h'] * $write['middle'][1] / 100;
    $cos = $ux / $w;
    $sin = $uy / $w;
    $w -= $part * $slant;
    $h *= $part;
    $p = array(-$w / 2, $w / 2);
    $q = array(-$h / 2, $h / 2);
    $x = (float) $layer['x'];
    $y = (float) $layer['y'];
    $lw = (float) $layer['w'];
    $lh = (float) $layer['h'];

    // Each edge of the crop takes from the side that loses the least.
    foreach (($whole || ($layer['type'] !== 'frame')) ? array() : array(array(-1, 0, -$x), array(1, 0, $x + $lw), array(0, -1, -$y), array(0, 1, $y + $lh)) as $edge) {
        $nu = $edge[0] * $cos + $edge[1] * $sin;
        $nv = $edge[1] * $cos - $edge[0] * $sin;
        $over = $cx * $edge[0] + $cy * $edge[1] + max($p[0] * $nu, $p[1] * $nu) + max($q[0] * $nv, $q[1] * $nv) - $edge[2];

        if ($over <= 1e-6) {
            continue;
        }

        $du = (abs($nu) > 1e-9) ? $over / abs($nu) : INF;
        $dv = (abs($nv) > 1e-9) ? $over / abs($nv) : INF;

        if ($du * ($q[1] - $q[0]) <= $dv * ($p[1] - $p[0])) {
            $p[($nu > 0) ? 1 : 0] -= ($nu > 0) ? $du : -$du;
        } else {
            $q[($nv > 0) ? 1 : 0] -= ($nv > 0) ? $dv : -$dv;
        }

        if (($p[1] - $p[0] < 0.1 * $w) || ($q[1] - $q[0] < 0.1 * $h)) {
            return null;
        }
    }

    $mx = ($p[0] + $p[1]) / 2;
    $my = ($q[0] + $q[1]) / 2;
    $rot = is_numeric($layer['rot'] ?? null) ? (float) $layer['rot'] : 0.0;
    $b = $rot * M_PI / 180;
    $dx = $cx + $mx * $cos - $my * $sin - ($x + $lw / 2);
    $dy = $cy + $mx * $sin + $my * $cos - ($y + $lh / 2);
    $w = $p[1] - $p[0];
    $h = $q[1] - $q[0];

    return array(
        'x'      => $x + $lw / 2 + $dx * cos($b) - $dy * sin($b) - $w / 2,
        'y'      => $y + $lh / 2 + $dx * sin($b) + $dy * cos($b) - $h / 2,
        'w'      => $w,
        'h'      => $h,
        'rot'    => pg_drawing_3d_hundredth(pg_drawing_3d_turn(atan2($uy, $ux) * 180 / M_PI + $rot)),
        'ground' => (string) ($write['ground'] ?? ''),
        'ink'    => (string) ($write['ink'] ?? ''),
    );
}

/**
 * A number to two places, a half upwards as the editor rounds. Pure.
 *
 * @param float $value
 * @return float
 */
function pg_drawing_3d_hundredth($value)
{
    return floor($value * 100 + 0.5) / 100;
}

/**
 * A text's words before they were broken into lines: its own while they are
 * still those, else the text as it is. Pure.
 *
 * @param array $layer
 * @return string
 */
function pg_drawing_3d_words($layer)
{
    $text = (string) ($layer['text'] ?? '');
    $words = $layer['on']['words'] ?? null;
    $bare = function ($s) {
        return (string) preg_replace('/\s+/u', '', $s);
    };

    return (is_string($words) && ($bare($words) === $bare($text))) ? $words : $text;
}

/**
 * A layer fitted into a place (M.drawing3dLay()): a text in the lines that
 * give the largest letters, none larger than its on.size, in the middle;
 * anything else whole at its own shape. Pure but for $layout.
 *
 * @param array    $layer  changed in place
 * @param array    $place  pg_drawing_3d_place()
 * @param callable $layout a text layer => its laid out w, h, or null
 * @return bool false, and nothing changed, when it cannot be laid out
 */
function pg_drawing_3d_lay(&$layer, $place, $layout)
{
    $w = (float) ($layer['w'] ?? 0);
    $h = (float) ($layer['h'] ?? 0);
    $text = (($layer['type'] ?? '') === 'text');
    $words = $text ? pg_drawing_3d_words($layer) : '';

    if ($text) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_server_draw.php');

        $most = $layer['on']['size'] ?? 0;
        $probe = array('text' => $words, 'size' => (is_numeric($most) && ($most > 0)) ? min(2 * $place['h'], $most) : 2 * $place['h']) + $layer;
        $box = (trim($words) !== '') ? call_user_func($layout, $probe) : null;

        if (!$box || !($box['w'] > 0) || !($box['h'] > 0)) {
            return false;
        }

        $box = pg_picture_tr_language_wrapped($probe, $box, $layout, $place['w'], $place['h']);

        // The letters' widths are not quite in step with their size.
        for ($i = 0; $i < 6; $i++) {
            $share = min(1, $place['w'] / $box['w'], $place['h'] / $box['h']);

            if ($share > 1 - 1e-6) {
                break;
            }

            $probe['size'] = max(0.5, floor($probe['size'] * $share * 100) / 100);
            $box = call_user_func($layout, $probe);

            if (!$box) {
                return false;
            }
        }

        $layer['text'] = $probe['text'];
        $layer['size'] = $probe['size'];
        $w = $box['w'];
        $h = $box['h'];
    } elseif (($w <= 0) || ($h <= 0)) {
        return false;
    } else {
        $share = min($place['w'] / $w, $place['h'] / $h);
        $w = pg_drawing_3d_hundredth($w * $share);
        $h = pg_drawing_3d_hundredth($h * $share);
    }

    $layer = array(
        'x'   => pg_drawing_3d_hundredth($place['x'] + ($place['w'] - $w) / 2),
        'y'   => pg_drawing_3d_hundredth($place['y'] + ($place['h'] - $h) / 2),
        'w'   => $w,
        'h'   => $h,
        'rot' => $place['rot'],
    ) + $layer;

    if (pg_drawing_3d_tie($layer)) {
        $layer['on']['fit'] = true;
        unset($layer['on']['words']);

        if ($text && ($words !== $layer['text'])) {
            $layer['on']['words'] = $words;
        }
    }

    return true;
}

/**
 * How one place became another: both middles, the size and the turn. Pure.
 *
 * @param array $p
 * @param array $q
 * @return array from, to, s, r
 */
function pg_drawing_3d_move($p, $q)
{
    return array(
        'from' => array($p['x'] + $p['w'] / 2, $p['y'] + $p['h'] / 2),
        'to'   => array($q['x'] + $q['w'] / 2, $q['y'] + $q['h'] / 2),
        's'    => sqrt($q['w'] * $q['h'] / ($p['w'] * $p['h'])),
        'r'    => $q['rot'] - $p['rot'],
    );
}

/**
 * Whether two places are one. Pure.
 *
 * @param array $p
 * @param array $q
 * @return bool
 */
function pg_drawing_3d_same_place($p, $q)
{
    foreach (array('x', 'y', 'w', 'h', 'rot') as $key) {
        if (abs($p[$key] - $q[$key]) >= 1e-6) {
            return false;
        }
    }

    return true;
}

/**
 * A box carried by a move: its middle moved, its size scaled, its turn
 * added; a text's letters and its boxes corrected by hand for a language
 * too. Pure.
 *
 * @param array $layer
 * @param array $move pg_drawing_3d_move()
 * @return array the layer's fields that change
 */
function pg_drawing_3d_carried($layer, $move)
{
    $a = $move['r'] * M_PI / 180;
    $box = function ($x, $y, $w, $h) use ($move, $a) {
        $dx = $x + $w / 2 - $move['from'][0];
        $dy = $y + $h / 2 - $move['from'][1];
        $s = $move['s'];

        return array(
            'x' => pg_drawing_3d_hundredth($move['to'][0] + $s * ($dx * cos($a) - $dy * sin($a)) - $w * $s / 2),
            'y' => pg_drawing_3d_hundredth($move['to'][1] + $s * ($dx * sin($a) + $dy * cos($a)) - $h * $s / 2),
            'w' => pg_drawing_3d_hundredth($w * $s),
            'h' => pg_drawing_3d_hundredth($h * $s),
        );
    };
    $made = $box((float) $layer['x'], (float) $layer['y'], (float) $layer['w'], (float) $layer['h'])
        + array('rot' => pg_drawing_3d_hundredth(pg_drawing_3d_turn((float) ($layer['rot'] ?? 0) + $move['r'])));

    if (($layer['type'] ?? '') !== 'text') {
        return $made;
    }

    $size = (float) ($layer['size'] ?? 0) ?: 1.0;
    $made['size'] = max(0.5, pg_drawing_3d_hundredth($size * $move['s']));

    if (is_array($layer['corrections'] ?? null) && $layer['corrections']) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_server_draw.php');
        $made['corrections'] = $layer['corrections'];

        foreach (array_keys($layer['corrections']) as $code) {
            $fix = pg_picture_tr_language_correction($layer, (string) $code);

            if ($fix) {
                $moved = $box($fix['x'], $fix['y'], $fix['w'], $layer['h'] * $fix['size'] / $size);
                $made['corrections'][$code] = array('x' => $moved['x'], 'y' => $moved['y'], 'w' => $moved['w'], 'size' => max(0.5, pg_drawing_3d_hundredth($fix['size'] * $move['s'])));
            }
        }
    }

    return $made;
}

/**
 * Whether a layer stands as a box says, its middle and sides within $off
 * pixels, its letters and its turn as nearly. Pure.
 *
 * @param array $layer
 * @param array $box
 * @param float $off
 * @return bool
 */
function pg_drawing_3d_stands_as($layer, $box, $off)
{
    $sized = (($layer['type'] ?? '') === 'text')
        ? (abs(($layer['size'] ?? 0) - ($box['size'] ?? 0)) <= $off * 0.02 * ($box['size'] ?? 0))
        : ((abs($layer['w'] - $box['w']) <= $off) && (abs($layer['h'] - $box['h']) <= $off));

    return $sized && (abs($layer['x'] + $layer['w'] / 2 - $box['x'] - $box['w'] / 2) <= $off) && (abs($layer['y'] + $layer['h'] / 2 - $box['y'] - $box['h'] / 2) <= $off)
        && (abs(pg_drawing_3d_turn((float) ($layer['rot'] ?? 0) - (float) ($box['rot'] ?? 0))) <= $off * 0.1);
}

/**
 * What a text's fit depends on beside its place. Pure.
 *
 * @param array $layer
 * @return array
 */
function pg_drawing_3d_letters($layer)
{
    $letters = array(pg_drawing_3d_words($layer), empty($layer['bg']));

    foreach (array('font', 'weight', 'italic', 'spacing', 'lineHeight', 'align', 'pad', 'arc') as $key) {
        $letters[] = empty($layer[$key]) ? 0 : $layer[$key];
    }

    return $letters;
}

/**
 * After a change of one scene's layers (M.drawing3dKeepWords()): each layer
 * on a thing fitted anew where its place, its words or its letters changed,
 * carried with its place when it was moved, turned or sized by hand, and
 * let go where it stands when the thing, its place or the tie is gone. Pure
 * but for $layout.
 *
 * @param array    $was    the layers before the change
 * @param array    $layers after it
 * @param callable $layout as for pg_drawing_3d_lay(); a text it cannot lay
 *                         out is carried
 * @return array the layers
 */
function pg_drawing_3d_keep_words($was, $layers, $layout)
{
    $old = array();
    $now = array();

    foreach ($was as $layer) {
        $old[(string) ($layer['id'] ?? '')] = $layer;
    }

    foreach ($layers as $layer) {
        $now[(string) ($layer['id'] ?? '')] = $layer;
    }

    foreach ($layers as $i => $layer) {
        if (empty($layer['on'])) {
            continue;
        }

        $on = pg_drawing_3d_tie($layer);
        $att = is_string($layer['att'] ?? null) ? $layer['att'] : '';
        $before = $old[(string) ($layer['id'] ?? '')] ?? null;

        // A copy made with its drawing stands on that one's copy.
        if ($on && !$before && ($att !== $on['layer']) && pg_drawing_3d_write($now[$att] ?? null, $on['item'], $on['n'])) {
            $layer['on']['layer'] = $on['layer'] = $att;
        }

        $drawing = ($on && ($att === $on['layer'])) ? ($now[$att] ?? null) : null;
        $q = $drawing ? pg_drawing_3d_place($drawing, $on['item'], $on['n'], true) : null;

        if (!$q) {
            unset($layers[$i]['on']);
            continue;
        }

        $shown = pg_drawing_3d_place($drawing, $on['item'], $on['n']);
        $tie = pg_drawing_3d_tie($before);
        $tied = $tie && ($tie['layer'] === $on['layer']) && ($tie['item'] === $on['item']) && ($tie['n'] === $on['n']);
        $p = $tied ? pg_drawing_3d_place($old[$tie['layer']] ?? null, $tie['item'], $tie['n'], true) : null;

        if (!$p) {
            if ($on['fit'] && $shown && $before) {
                pg_drawing_3d_lay($layer, $shown, $layout);
            } elseif ($on['fit'] && $shown && ((abs($layer['x'] + $layer['w'] / 2 - $shown['x'] - $shown['w'] / 2) > 0.5) || (abs($layer['y'] + $layer['h'] / 2 - $shown['y'] - $shown['h'] / 2) > 0.5))) {
                $layer['on']['fit'] = false;
                unset($layer['on']['words']);
            }

            $layers[$i] = $layer;
            continue;
        }

        $same = pg_drawing_3d_same_place($p, $q);
        $carried = pg_drawing_3d_carried($before, pg_drawing_3d_move($p, $q));

        if (!pg_drawing_3d_stands_as($layer, $before, 1e-6) && ($same || !pg_drawing_3d_stands_as($layer, $carried, 0.5))) {
            $layer['on']['fit'] = false;
            unset($layer['on']['words']);
            $layers[$i] = $layer;
            continue;
        }

        if (!$same && isset($carried['corrections'], $layer['corrections'])) {
            $layer['corrections'] = $carried['corrections'];
        }

        unset($carried['corrections']);

        if ((($layer['type'] ?? '') === 'text') && ($p['ink'] !== '') && ($p['ink'] !== $q['ink']) && (strtolower((string) ($layer['color'] ?? '')) === strtolower($p['ink'])) && (preg_match('/\A#[0-9a-f]{6}\z/i', $q['ink']) === 1)) {
            $layer['color'] = $q['ink'];
        }

        $seen = pg_drawing_3d_place($old[$tie['layer']], $tie['item'], $tie['n']);

        // The same room elsewhere: the same letters, only moved.
        if ($on['fit'] && $shown && (!$seen || (abs($seen['w'] - $shown['w']) > 1e-6) || (abs($seen['h'] - $shown['h']) > 1e-6)
            || (pg_drawing_3d_letters($layer) != pg_drawing_3d_letters($before)) || (($layer['text'] ?? '') !== ($before['text'] ?? ''))) && pg_drawing_3d_lay($layer, $shown, $layout)) {
            $layers[$i] = $layer;
            continue;
        }

        if (!$same) {
            if ($on['fit'] && $shown && $seen) {
                $carried = pg_drawing_3d_carried($before, pg_drawing_3d_move($seen, $shown));
                unset($carried['corrections']);
            }

            $layer = $carried + $layer;
        }

        $layers[$i] = $layer;
    }

    return $layers;
}

/**
 * The room of a translated text on a thing, in its own turned frame
 * (M.drawing3dRoom()): its place. A text moved by hand inside it takes the
 * place too, turned otherwise its own box; one that left it is read as any
 * text. Pure.
 *
 * @param array $layers
 * @param array $layer the text
 * @return array|null x, y, w, h, tight (smaller than its floor rather than
 *                    past the room)
 */
function pg_drawing_3d_room($layers, $layer)
{
    $on = pg_drawing_3d_tie($layer);
    $drawing = null;

    foreach (($on && (($layer['att'] ?? '') === $on['layer'])) ? $layers : array() as $other) {
        $drawing = (is_array($other) && ((string) ($other['id'] ?? '') === $on['layer'])) ? $other : $drawing;
    }

    $place = $drawing ? pg_drawing_3d_place($drawing, $on['item'], $on['n']) : null;

    if (!$place) {
        return null;
    }

    $box = pg_picture_tr_room_box($layer);
    $a = $place['rot'] * M_PI / 180;
    $local = function ($x, $y) use ($place, $a) {
        $dx = $x - $place['x'] - $place['w'] / 2;
        $dy = $y - $place['y'] - $place['h'] / 2;

        return array($dx * cos($a) + $dy * sin($a), $dy * cos($a) - $dx * sin($a));
    };

    foreach (pg_picture_tr_room_corners($box) as $corner) {
        list($x, $y) = $local($corner[0], $corner[1]);

        if ((abs($x) >= $place['w'] / 2 + 0.5) || (abs($y) >= $place['h'] / 2 + 0.5)) {
            return null;
        }
    }

    if (abs(pg_drawing_3d_turn($box['rot'] - $place['rot'])) > 0.05) {
        return array('x' => $box['x'], 'y' => $box['y'], 'w' => $box['w'], 'h' => $box['h'], 'tight' => true);
    }

    list($x, $y) = $local($box['x'] + $box['w'] / 2, $box['y'] + $box['h'] / 2);

    return array(
        'x'     => pg_drawing_3d_hundredth($box['x'] + $box['w'] / 2 - $x - $place['w'] / 2),
        'y'     => pg_drawing_3d_hundredth($box['y'] + $box['h'] / 2 - $y - $place['h'] / 2),
        'w'     => pg_drawing_3d_hundredth($place['w']),
        'h'     => pg_drawing_3d_hundredth($place['h']),
        'tight' => true,
    );
}

// ── The Artifact Canvas's side ───────────────────────────────────────────────

/**
 * What the canvas is told of 3D drawings: the panel's language, for the
 * names of things. null while they are not offered: nothing of them shows.
 *
 * @return array|null
 */
function pg_image_editor_drawing3d_config()
{
    return pg_drawing_3d_offered() ? array('lang' => defined('SOFTWARE_LANGUAGE') ? (string) SOFTWARE_LANGUAGE : 'en') : null;
}

/**
 * The part "3D drawing" of a picture's panel: labels.
 *
 * @return array key => translated text
 */
function pg_image_editor_strings_drawing3d()
{
    return array(
        'drawing3dPart'    => lang('3D drawing'),
        'drawing3dWrite'   => lang('Write on it'),
        'drawing3dWriteNamed' => lang('{name}: write on it'),
        'drawing3dDraft'   => lang('Draft'),
        'drawing3dDrawing' => lang('Drawing…'),
        'drawing3dFinal'   => lang('Drawing in full size…'),
        'drawing3dFull'    => lang('Full size'),
        'drawing3dDetails' => lang('Details'),
        'drawing3dAgain'   => lang('Draw again'),
        'drawing3dAway'    => lang('3D drawings cannot be made for now. Try again later.'),
        'drawing3dFailed'  => lang('The drawing was not finished.'),
    ) + pg_image_editor_strings_drawing3d_things();
}

/**
 * An answer of the canvas's 3D actions.
 *
 * @param array $told pg_drawing_3d_told()'s
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_drawing3d_answer($told)
{
    return array(array('status' => 'success', 'drawing' => $told), 200);
}

/**
 * Action drawing3d_order: a drawing ordered, a draft waited for a moment, a
 * full size answered at once with its id. Any signed-in user of the canvas,
 * as a free photo.
 *
 *   { kind: draft|final, scene: JSON text, change?: JSON text }
 *     -> { status, drawing: pg_drawing_3d_told()'s }
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_drawing3d_order($request, $user)
{
    $kind = (($request['kind'] ?? '') === 'final') ? 'final' : 'draft';
    $read = array('id' => '', 'result' => 'busy', 'wait' => 60, 'body' => new stdClass(), 'fault' => '');

    if (!function_exists('waf_rate_exceeded') || !waf_rate_exceeded('drawing_3d|' . (int) $user['id'], 'drawing_3d', PG_DRAWING_3D_PER_MINUTE, 60)) {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        // Text, never the request's arrays: an empty {} would go out as [].
        $text = function ($name) use ($request) {
            return (is_string($request[$name] ?? null) && (strlen($request[$name]) <= PG_DRAWING_3D_SCENE_BYTES)) ? $request[$name] : '';
        };
        $read = pg_drawing_3d_order($kind, $text('scene'), isset($request['change']) ? array('change' => $text('change')) : array(), ($kind === 'draft') ? 5 : 0);
    }

    return pg_image_editor_drawing3d_answer(pg_drawing_3d_told($read));
}

/**
 * Action drawing3d_read: how far an ordered drawing is, waited for up to
 * five seconds.
 *
 *   { id: string } -> { status, drawing: pg_drawing_3d_told()'s }
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_drawing3d_read($request, $user)
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    return pg_image_editor_drawing3d_answer(pg_drawing_3d_told(pg_drawing_3d_read($request['id'] ?? null, 5)));
}

/**
 * Action drawing3d_picture: a finished drawing's picture, its bytes.
 *
 *   { id: string } -> the picture
 *
 * @return array array(payload, HTTP status)
 */
function pg_image_editor_action_drawing3d_picture($request, $user)
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    $picture = is_string($request['id'] ?? null) ? pg_drawing_3d_picture($request['id']) : array('result' => 'missing');

    if ($picture['result'] !== 'ok') {
        return pg_image_editor_refusal(lang('The drawing was not finished.'));
    }

    return array(array('data' => $picture['bytes'], 'type' => $picture['type']), 200);
}
