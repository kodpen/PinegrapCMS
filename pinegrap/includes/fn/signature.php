<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: signature fields - capturing one, binding it to the
// document it was drawn under, sealing the record and reading it back.
//
// Loaded by functions.php through require_once, never on its own. What this
// produces is an ordinary electronic signature: it is not a qualified signature
// and does not carry the legal weight of one. Its value is entirely in the
// record around the drawing, which is what the rest of this file is about.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The drawing cannot be larger than this once decoded, and cannot carry more
// points than this. Both are ceilings against a hostile client, not limits a
// person signing with a finger will ever reach: a full-width signature encodes
// to roughly 15-40 KB and a slow, careful signature produces a few thousand
// points.
define('PG_SIGNATURE_MAX_BYTES', 524288);
define('PG_SIGNATURE_MAX_POINTS', 20000);

// Characters a typed name may have, and what stands before the name in the
// field's posted value: a drawing is posted as a PNG data URL, a typed name as
// this word and the name.
define('PG_SIGNATURE_NAME_MAX', 100);
define('PG_SIGNATURE_TYPED_PREFIX', 'typed:');

// Whether the installation has the signature field at all. The table and the
// enum value arrive together in one upgrade step, but code can land before the
// database does (see the upgrade bridge rule), and a field screen that offers a
// type the column cannot store would save a text box without saying so.
function pg_signature_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = false;

        if (pg_schema_has('form_signatures')) {
            $column = db_item("SHOW COLUMNS FROM form_fields WHERE Field = 'type'");

            $ready = (is_array($column) && isset($column['Type']) && (stripos($column['Type'], "'signature'") !== false));
        }
    }

    return $ready;
}

// The document the signature is bound to, as one hash.
//
// What is hashed is the form as it stood at the moment of signing - every field
// definition in the order it was shown, the label and, for an information field,
// its content, because that is where a contract or an offer is written - plus
// the answers given and the sentence the person agreed to. Editing the contract
// afterwards, reordering the form or changing an answer all produce a different
// hash, and the stored one no longer matches.
//
// The signature's own value is excluded: it is what is being bound, and it does
// not exist yet when the hash is taken.
function pg_signature_document_hash($page_id, $fields, $values, $consent_text)
{
    $document = array(
        'page_id' => (int) $page_id,
        'fields' => array(),
        'values' => array(),
        'consent' => (string) $consent_text,
    );

    foreach ((array) $fields as $field) {
        if (!is_array($field) || !isset($field['id'])) {
            continue;
        }

        $document['fields'][] = array(
            'id' => (int) $field['id'],
            'name' => isset($field['name']) ? (string) $field['name'] : '',
            'label' => isset($field['label']) ? (string) $field['label'] : '',
            'type' => isset($field['type']) ? (string) $field['type'] : '',
            'required' => isset($field['required']) ? (int) $field['required'] : 0,
            'information' => isset($field['information']) ? (string) $field['information'] : '',
        );
    }

    foreach ((array) $values as $field_id => $value) {
        $document['values'][(string) (int) $field_id] = is_array($value) ? array_map('strval', $value) : (string) $value;
    }

    // Order must not depend on the order the caller happened to build the array
    // in, or the same submission hashes differently on a later read.
    ksort($document['values']);

    return hash('sha256', json_encode($document, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

// The seal over a stored record. Anything that can be edited in the database and
// would change what the signature means goes in; the row's own id does not,
// because it is assigned after the fact and carries no meaning.
//
// ENCRYPTION_KEY is the site's key and never leaves the server, so a seal cannot
// be recomputed by someone who only has the database. $key is another key, for
// the re-seal that carries a record over to a new one.
function pg_signature_seal($record, $key = null)
{
    $material = array(
        (int) (isset($record['form_id']) ? $record['form_id'] : 0),
        (int) (isset($record['form_field_id']) ? $record['form_field_id'] : 0),
        (int) (isset($record['file_id']) ? $record['file_id'] : 0),
        (int) (isset($record['page_id']) ? $record['page_id'] : 0),
        (string) (isset($record['document_hash']) ? $record['document_hash'] : ''),
        (string) (isset($record['consent_text']) ? $record['consent_text'] : ''),
        (string) (isset($record['strokes']) ? $record['strokes'] : ''),
        (int) (isset($record['signed_at']) ? $record['signed_at'] : 0),
        (string) (isset($record['ip_address']) ? $record['ip_address'] : ''),
        (string) (isset($record['user_agent']) ? $record['user_agent'] : ''),
        (int) (isset($record['user_id']) ? $record['user_id'] : 0),
        (string) (isset($record['image_hash']) ? $record['image_hash'] : ''),
        (string) (isset($record['stamp_digest']) ? $record['stamp_digest'] : ''),
        (int) (isset($record['stamp_time']) ? $record['stamp_time'] : 0),
        (string) (isset($record['stamp_authority']) ? $record['stamp_authority'] : ''),
        (string) (isset($record['stamp_token']) ? $record['stamp_token'] : ''),
    );

    if ($key === null) {
        $key = defined('ENCRYPTION_KEY') ? ENCRYPTION_KEY : '';
    }

    return hash_hmac('sha256', implode("\n", $material), (string) $key);
}

// True when the stored record still seals to the value it was written with.
// hash_equals because the comparison runs against an attacker-supplied database
// value, and a length-sensitive comparison leaks how far a forgery got.
function pg_signature_verify($record)
{
    if (!is_array($record) || empty($record['seal'])) {
        return false;
    }

    return hash_equals((string) $record['seal'], pg_signature_seal($record));
}

// The signature stored for one field of one submission, or false.
function pg_signature_record($form_id, $form_field_id)
{
    if (!pg_signature_ready()) {
        return false;
    }

    $record = db_item("SELECT *
        FROM form_signatures
        WHERE (form_id = '" . e((int) $form_id) . "')
        AND (form_field_id = '" . e((int) $form_field_id) . "')
        LIMIT 1");

    return (is_array($record) && !empty($record)) ? $record : false;
}

// Whether this field of this submission has already been signed. Asked before a
// form is shown for editing and before a value is written; the unique key on the
// table is what actually enforces it.
function pg_signature_exists($form_id, $form_field_id)
{
    return (pg_signature_record($form_id, $form_field_id) !== false);
}

// Removes the signature records of a submitted form. Called wherever a
// submission is deleted, because the table has no foreign key to forms and the
// drawn PNG is removed with the form's other files.
function pg_signature_delete($form_id)
{
    if (!pg_signature_ready()) {
        return false;
    }

    return db("DELETE FROM form_signatures WHERE form_id = '" . e((int) $form_id) . "'");
}

// The drawing, decoded from what the browser sent and re-encoded from its
// pixels.
//
// Re-encoding is the point: a data URL is attacker-controlled, and a file that
// is a valid PNG to the decoder while also being valid PHP or HTML to something
// else stops being both once it has been through GD. The dimensions are checked
// first so a decompression bomb is refused before any memory is spent on it.
//
// A value that carries a typed name (PG_SIGNATURE_TYPED_PREFIX) has no picture
// in it: the picture is drawn here from the name.
//
// Returns the PNG bytes, or false.
function pg_signature_png_from_data_url($data_url)
{
    if (is_string($data_url) && (strpos($data_url, PG_SIGNATURE_TYPED_PREFIX) === 0)) {
        return pg_signature_typed_png(substr($data_url, strlen(PG_SIGNATURE_TYPED_PREFIX)));
    }

    if (!is_string($data_url) || (strpos($data_url, 'data:image/png;base64,') !== 0)) {
        return false;
    }

    $encoded = substr($data_url, strlen('data:image/png;base64,'));

    // Four base64 characters carry three bytes; refuse before decoding rather
    // than after, so an oversized payload never becomes a string in memory.
    if (strlen($encoded) > (int) (PG_SIGNATURE_MAX_BYTES * 4 / 3) + 8) {
        return false;
    }

    $binary = base64_decode($encoded, true);

    if (($binary === false) || (strlen($binary) > PG_SIGNATURE_MAX_BYTES)) {
        return false;
    }

    $size = @getimagesizefromstring($binary);

    if (!is_array($size) || !isset($size[2]) || ($size[2] !== IMAGETYPE_PNG)) {
        return false;
    }

    if (($size[0] < 1) || ($size[1] < 1) || ($size[0] > 4000) || ($size[1] > 2000)) {
        return false;
    }

    if (function_exists('pg_image_ensure_memory')) {
        pg_image_ensure_memory($size[0], $size[1]);
    }

    // Without GD the pixels cannot be drawn again, so nothing is taken.
    $image = function_exists('imagecreatefromstring') ? @imagecreatefromstring($binary) : false;

    if ($image === false) {
        return false;
    }

    imagesavealpha($image, true);

    ob_start();
    $written = @imagepng($image, null, 9);
    $png = ob_get_clean();

    pg_image_destroy($image);

    return ($written && is_string($png) && ($png !== '')) ? $png : false;
}

// The stroke data, reduced to what it is allowed to be: a list of strokes, each
// a list of points, each point [x, y, t] with an optional pressure.
//
// It is stored because it is the only part of a signature that a pasted image
// cannot have - the timing and the shape of the hand's movement. It is rebuilt
// here rather than stored as it arrived so that the column cannot be used to
// carry something else into a later reader.
//
// Returns a JSON string, or '' when there is nothing usable.
function pg_signature_clean_strokes($raw)
{
    $strokes = is_string($raw) ? json_decode($raw, true) : $raw;

    if (!is_array($strokes)) {
        return '';
    }

    $clean = array();
    $points = 0;

    foreach ($strokes as $stroke) {
        if (!is_array($stroke)) {
            continue;
        }

        $line = array();

        foreach ($stroke as $point) {
            if (!is_array($point) || (count($point) < 3)) {
                continue;
            }

            if ($points >= PG_SIGNATURE_MAX_POINTS) {
                break 2;
            }

            $entry = array(
                round((float) $point[0], 2),
                round((float) $point[1], 2),
                (int) $point[2],
            );

            if (isset($point[3])) {
                $entry[] = round((float) $point[3], 3);
            }

            $line[] = $entry;
            $points++;
        }

        if (!empty($line)) {
            $clean[] = $line;
        }
    }

    return empty($clean) ? '' : json_encode($clean);
}

// A typed name as it is drawn and recorded: composed letters, no invisible
// characters, single spaces, none at the ends. '' for anything that is not
// UTF-8 text. Pure.
function pg_signature_typed_name_clean($name)
{
    if (!is_string($name) || !mb_check_encoding($name, 'UTF-8')) {
        return '';
    }

    if (class_exists('Normalizer')) {
        $composed = Normalizer::normalize($name, Normalizer::FORM_C);
        $name = is_string($composed) ? $composed : $name;
    }

    $name = preg_replace('/\p{Cf}+/u', '', $name);

    return trim((string) preg_replace('/[\s\p{Z}\p{Cc}]+/u', ' ', (string) $name));
}

// Why a cleaned name (pg_signature_typed_name_clean()) cannot be signed with:
// 'empty' (nothing, or no letter in it), 'long', 'letters' (a character the
// picture cannot show), or '' when it can. Pure.
//
// The characters are the ones pg_signature_typed_font() has a glyph for; a
// missing one would be drawn as an empty box. Scripts written from right to
// left or with joined letters are outside it because GD does neither. "#" and
// ";" are left out because GD reads "&#65;" and "&auml;" as the characters they
// name, and the picture would then show another name than the one recorded.
function pg_signature_typed_name_problem($name)
{
    $name = (string) $name;

    if (!preg_match('/\p{L}/u', $name)) {
        return 'empty';
    }

    if (mb_strlen($name, 'UTF-8') > PG_SIGNATURE_NAME_MAX) {
        return 'long';
    }

    $letters = '(?=\p{L})[A-Za-z\x{AA}\x{BA}\x{C0}-\x{24F}\x{370}-\x{3E1}\x{3F0}-\x{45F}'
        . '\x{490}-\x{49B}\x{49E}-\x{4A7}\x{4AA}-\x{4B7}\x{4BA}\x{4BB}\x{4C0}-\x{4C4}\x{4C7}\x{4C8}\x{4CB}\x{4CC}\x{4CF}-\x{4F9}'
        . '\x{531}-\x{556}\x{561}-\x{587}\x{10D0}-\x{10FA}\x{1E00}-\x{1EFB}\x{1F00}-\x{1FFF}]';
    $others = '[0-9 .,\'"&\/()+@_\x{2018}\x{2019}\x{201C}\x{201D}\x{2013}\x{2014}-]';

    return preg_match('/^(?:' . $letters . '|' . $others . ')+$/uD', $name) ? '' : 'letters';
}

// The font a typed name is drawn with. The italic serif reads as a hand more
// than the panel's own fonts do, and it has the Turkish, Greek and Cyrillic
// letters those lack or have only in part.
function pg_signature_typed_font()
{
    return PG_FUNCTIONS_DIR . '/includes/dompdf/vendor/dompdf/dompdf/lib/fonts/DejaVuSerif-Italic.ttf';
}

// Whether this server can draw a typed name: GD can be built without FreeType.
function pg_signature_typing_ready()
{
    return function_exists('imagettftext') && function_exists('imagettfbbox') && is_file(pg_signature_typed_font());
}

// The picture of a typed name, cropped to the writing like a drawn one, on a
// transparent ground in the ink the pad draws with. The name is remembered with
// the picture for pg_signature_recorded_strokes().
//
// Returns the PNG bytes, or false when the name cannot be signed with.
function pg_signature_typed_png($name)
{
    $name = pg_signature_typed_name_clean($name);

    if ((pg_signature_typed_name_problem($name) !== '') || !pg_signature_typing_ready()) {
        return false;
    }

    $font = pg_signature_typed_font();
    $size = 36;
    $margin = 12;
    $box = @imagettfbbox($size, 0, $font, $name);

    if (!is_array($box)) {
        return false;
    }

    $left = min($box[0], $box[6]);
    $top = min($box[5], $box[7]);
    $width = max($box[2], $box[4]) - $left + (2 * $margin);
    $height = max($box[1], $box[3]) - $top + (2 * $margin);

    if (function_exists('pg_image_ensure_memory')) {
        pg_image_ensure_memory($width, $height);
    }

    $image = @imagecreatetruecolor($width, $height);

    if ($image === false) {
        return false;
    }

    imagealphablending($image, false);
    imagefill($image, 0, 0, imagecolorallocatealpha($image, 255, 255, 255, 127));
    imagealphablending($image, true);
    imagesavealpha($image, true);

    $drawn = @imagettftext($image, $size, 0, $margin - $left, $margin - $top, imagecolorallocate($image, 17, 17, 17), $font, $name);

    ob_start();
    $written = is_array($drawn) && @imagepng($image, null, 9);
    $png = ob_get_clean();

    pg_image_destroy($image);

    if (!$written || !is_string($png) || ($png === '')) {
        return false;
    }

    pg_signature_typed_drawn($png, $name);

    return $png;
}

// The name a picture was drawn from in this request, '' for a picture that was
// not drawn here. With $name the picture is remembered under it first.
function pg_signature_typed_drawn($png, $name = null)
{
    static $names = array();

    $key = hash('sha256', (string) $png);

    if ($name !== null) {
        $names[$key] = (string) $name;
    }

    return isset($names[$key]) ? $names[$key] : '';
}

// What the strokes column holds for a typed name, in place of the strokes. A
// drawing is a list of strokes, so the two never read as each other. JSON
// escapes every letter outside ASCII, so the column holds exactly the text the
// seal was taken over. Pure.
function pg_signature_typed_strokes($name)
{
    return (string) json_encode(array('method' => 'typed', 'name' => (string) $name));
}

// The name a stored signature was typed with, read from its strokes column; ''
// for a drawing, for a record without strokes and for anything else. Pure.
function pg_signature_typed_name($strokes)
{
    $stored = is_string($strokes) ? json_decode($strokes, true) : null;

    if (!is_array($stored) || !isset($stored['method'], $stored['name'])
        || ($stored['method'] !== 'typed') || !is_string($stored['name'])) {
        return '';
    }

    return $stored['name'];
}

// What is recorded in the strokes column beside a picture. The picture decides:
// one drawn here from a name is recorded with that name whatever strokes were
// posted, so the record cannot name somebody else or pass for a drawing.
function pg_signature_recorded_strokes($png, $strokes)
{
    $name = pg_signature_typed_drawn($png);

    return ($name !== '') ? pg_signature_typed_strokes($name) : (string) $strokes;
}

// How a signature was given, in words, for every screen that shows one; '' for
// a drawn one, which is what a reader takes a signature to be. Not escaped.
function pg_signature_method_note($record)
{
    $name = pg_signature_typed_name(isset($record['strokes']) ? $record['strokes'] : '');

    if ($name === '') {
        return '';
    }

    return lang(array('string' => 'Not drawn: signed by typing the name {var:1}', 'vars' => array($name)));
}

// The same words for a caller that has only the name of the signature's file
// (a form's ^^field^^ token), '' when the file is no typed signature. The name
// pg_signature_file_name() gave says which record to read; the record counts
// only when its file is this one, so a renamed or copied picture says nothing.
function pg_signature_file_method_note($file_name)
{
    if (!preg_match('/^signature_(\d+)_(\d+)_[0-9a-f]{16}/', (string) $file_name, $ids)) {
        return '';
    }

    $record = pg_signature_record($ids[1], $ids[2]);
    $note = $record ? pg_signature_method_note($record) : '';

    if ($note === '') {
        return '';
    }

    $stored = db_value("SELECT name FROM files WHERE id = '" . e((int) $record['file_id']) . "' LIMIT 1");

    return ((string) $stored === (string) $file_name) ? $note : '';
}

// What the visitor is told about a typed name that was refused, '' for one that
// was not. $problem comes from pg_signature_typed_name_problem().
function pg_signature_typed_name_message($problem)
{
    switch ($problem) {
        case 'empty':
            return lang('Type your name with letters.');

        case 'long':
            return lang(array('string' => 'The name can have at most {var:1} characters.', 'vars' => PG_SIGNATURE_NAME_MAX));

        case 'letters':
            return lang('Some characters of this name cannot be written here. Type it in Latin letters, or draw your signature.');
    }

    return '';
}

// The sentence a form marks a refused signature with ($value is what was
// posted): the reason a typed name was refused, the same words
// pg_signature_field() prints under the box, so the list of errors at the top
// of the form does not give another one. Plain text without markup. Pure.
function pg_signature_refusal_message($value)
{
    $message = '';

    if (is_string($value) && (strpos($value, PG_SIGNATURE_TYPED_PREFIX) === 0)) {
        $name = pg_signature_typed_name_clean(substr($value, strlen(PG_SIGNATURE_TYPED_PREFIX)));
        $message = pg_signature_typed_name_message(pg_signature_typed_name_problem($name));
    }

    return ($message !== '') ? $message : lang('The signature could not be read. Please clear the box and sign again.');
}

// Writes the signature: the drawing as a file, the evidence as a row.
//
// The file is written first. A row pointing at a file that was never created
// would describe a signature nobody can see; a file with no row is an orphan in
// the media folder and nothing more.
//
// $context carries page_id, document_hash, consent_text and strokes. The rest -
// when, who, from where - is taken here and not from the caller: a value the
// request could influence is not evidence of anything.
//
// Returns the new file id, or false.
function pg_signature_store($form_id, $form_field_id, $png, $context = array())
{
    if (!pg_signature_ready() || !is_string($png) || ($png === '')) {
        return false;
    }

    // Refused here as well as by the unique key: reaching the INSERT would mean
    // a file has already been written for a signature that cannot be recorded.
    if (pg_signature_exists($form_id, $form_field_id)) {
        return false;
    }

    // Not into the Recycle Bin, whose purge would delete the drawing.
    $folder_id = pg_cf_upload_folder(db_value("SELECT upload_folder_id FROM form_fields WHERE id = '" . e((int) $form_field_id) . "'"));

    $file_name = pg_signature_file_name($form_id, $form_field_id);
    $file_path = FILE_DIRECTORY_PATH . '/' . $file_name;

    // Temp file plus rename, the same as every other writer of a media file: a
    // half-written signature is worse than none, because it looks like one.
    $temp_path = $file_path . '.' . (function_exists('getmypid') ? getmypid() : uniqid()) . '.tmp';

    // A full disk leaves the bytes that fitted.
    if (@file_put_contents($temp_path, $png) === false) {
        @unlink($temp_path);
        return false;
    }

    if (!@rename($temp_path, $file_path)) {
        @unlink($temp_path);
        return false;
    }

    $size = @getimagesize($file_path);
    $width = (is_array($size) && isset($size[0])) ? (int) $size[0] : 0;
    $height = (is_array($size) && isset($size[1])) ? (int) $size[1] : 0;

    // attachment = 1 is what an uploaded form file carries, and a signature is
    // one. optimized = 1 because GD has just written this PNG: offering to
    // optimise it would promise a saving that is not there.
    $dimension_columns = '';
    $dimension_values = '';

    if (db_item("SHOW COLUMNS FROM files WHERE Field = 'image_width'")) {
        $dimension_columns = ', image_width, image_height';
        $dimension_values = ", '" . e($width) . "', '" . e($height) . "'";
    }

    $inserted = db("INSERT INTO files (name, folder, type, size, user, timestamp, design, attachment, optimized" . $dimension_columns . ")
        VALUES (
            '" . e($file_name) . "',
            '" . e($folder_id) . "',
            'png',
            '" . e(strlen($png)) . "',
            '" . e((int) (defined('USER_ID') ? USER_ID : 0)) . "',
            '" . e(time()) . "',
            '0',
            '1',
            '1'" . $dimension_values . ")");

    if ($inserted === false) {
        @unlink($file_path);
        return false;
    }

    $file_id = (int) mysqli_insert_id(db::$con);

    $signed_at = time();
    $image_hash = hash('sha256', $png);
    $document_hash = (string) (isset($context['document_hash']) ? $context['document_hash'] : '');

    // What a third party is asked to vouch for. Every part of it is printed on
    // the receipt, so whoever holds the receipt and the image file can rebuild
    // this value and check the token against it without asking this site
    // anything. A digest only we could reproduce would prove nothing to them.
    $stamp_digest = pg_signature_stamp_digest($document_hash, $image_hash, $signed_at);
    $stamp = pg_signature_request_stamp($stamp_digest);

    $record = array(
        'form_id' => (int) $form_id,
        'form_field_id' => (int) $form_field_id,
        'file_id' => $file_id,
        'image_hash' => $image_hash,
        'page_id' => (int) (isset($context['page_id']) ? $context['page_id'] : 0),
        'document_hash' => $document_hash,
        'consent_text' => (string) (isset($context['consent_text']) ? $context['consent_text'] : ''),
        'strokes' => pg_signature_recorded_strokes($png, isset($context['strokes']) ? $context['strokes'] : ''),
        'signed_at' => $signed_at,
        'ip_address' => function_exists('waf_client_ip') ? (string) waf_client_ip() : (string) (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : ''),
        'user_agent' => pg_signature_record_text(isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '', 255),
        'user_id' => (int) (defined('USER_ID') ? USER_ID : 0),
        'stamp_digest' => ($stamp === false) ? '' : $stamp_digest,
        'stamp_time' => ($stamp === false) ? 0 : (int) $stamp['time'],
        'stamp_authority' => ($stamp === false) ? '' : (string) $stamp['authority'],
        'stamp_token' => ($stamp === false) ? '' : (string) $stamp['token'],
    );

    $record['seal'] = pg_signature_seal($record);

    $written = db("INSERT INTO form_signatures (
            form_id, form_field_id, file_id, image_hash, page_id, document_hash,
            consent_text, strokes, signed_at, ip_address, user_agent, user_id,
            stamp_digest, stamp_time, stamp_authority, stamp_token, seal
        ) VALUES (
            '" . e($record['form_id']) . "',
            '" . e($record['form_field_id']) . "',
            '" . e($record['file_id']) . "',
            '" . e($record['image_hash']) . "',
            '" . e($record['page_id']) . "',
            '" . e($record['document_hash']) . "',
            '" . e($record['consent_text']) . "',
            '" . e($record['strokes']) . "',
            '" . e($record['signed_at']) . "',
            '" . e($record['ip_address']) . "',
            '" . e($record['user_agent']) . "',
            '" . e($record['user_id']) . "',
            '" . e($record['stamp_digest']) . "',
            '" . e($record['stamp_time']) . "',
            '" . e($record['stamp_authority']) . "',
            '" . e($record['stamp_token']) . "',
            '" . e($record['seal']) . "')");

    if ($written === false) {
        db("DELETE FROM files WHERE id = '" . e($file_id) . "'");
        @unlink($file_path);
        return false;
    }

    return $file_id;
}

// A text from outside the site (the browser string, the authority's
// address) as the record stores it: valid UTF-8, at most $limit characters.
// The seal is taken over this value and the utf8mb4 column keeps it as it
// is; a byte cut or a byte that is not UTF-8 is dropped by the database
// (sql_mode is not strict), and the stored record then no longer matches
// its seal. Pure.
function pg_signature_record_text($text, $limit)
{
    $text = (string) $text;

    if (!mb_check_encoding($text, 'UTF-8')) {
        $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
    }

    return mb_substr($text, 0, (int) $limit, 'UTF-8');
}

// The name the drawing is stored under. files.name is the public address of the
// file, so it has to be unique and it has to be ASCII (see the IIS rule).
function pg_signature_file_name($form_id, $form_field_id)
{
    $name = 'signature_' . (int) $form_id . '_' . (int) $form_field_id . '_' . substr(bin2hex(random_bytes(8)), 0, 16) . '.png';

    return function_exists('get_unique_name') ? get_unique_name(array('name' => $name, 'type' => 'file')) : $name;
}

// The field as the visitor sees it.
//
// Emitted by the generated page layout as a call rather than as literal markup,
// so the pad can be improved without every custom form page having to have its
// layout regenerated. Takes the field row the layout already has, or an id.
//
// touch-action:none on the canvas is not decoration: without it a drag on a
// phone scrolls the page and nothing can be drawn at all.
//
// Beside the pad stands the way to sign without a pointer: a text box for the
// name. Only the name is posted, in the same value input a drawing uses
// (PG_SIGNATURE_TYPED_PREFIX), and the server draws the picture. The script
// shows the button, as nothing here works without it; the box itself has no
// name attribute.
//
// $form_id is the record the pad is drawn for on its sender's edit form, whose
// liveform is kept under that record.
function pg_signature_field($field, $form_id = 0)
{
    if (!is_array($field)) {
        $field = db_item("SELECT * FROM form_fields WHERE id = '" . e((int) $field) . "' LIMIT 1");
    }

    if (!is_array($field) || empty($field['id'])) {
        return '';
    }

    $id = (int) $field['id'];
    $label = isset($field['label']) ? (string) $field['label'] : '';
    $required = !empty($field['required']);

    // A form redisplayed after an error carries what was drawn before. The
    // visitor's custom form keeps its liveform under the page id and the
    // control panel's add screen under 'add_submitted_form' with the page id as
    // index; whichever holds a value for this field is used.
    $value = '';
    $strokes = '';

    if (class_exists('liveform')) {
        $page_id = isset($field['page_id']) ? (int) $field['page_id'] : (int) db_value("SELECT page_id FROM form_fields WHERE id = '" . e($id) . "'");

        $forms = array(
            new liveform((string) $page_id),
            new liveform('add_submitted_form', $page_id),
        );

        if ((int) $form_id > 0) {
            $forms = array(new liveform('edit_submitted_form', $form_id));
        }

        foreach ($forms as $form) {
            $stored = $form->get_field($id);

            if (is_array($stored) && isset($stored['value']) && is_string($stored['value']) && ($stored['value'] !== '')) {
                $value = $stored['value'];

                $stored_strokes = $form->get_field($id . '_strokes');

                if (is_array($stored_strokes) && isset($stored_strokes['value']) && is_string($stored_strokes['value'])) {
                    $strokes = $stored_strokes['value'];
                }

                break;
            }
        }
    }

    $typing = pg_signature_typing_ready();
    $typed = $typing && (strpos($value, PG_SIGNATURE_TYPED_PREFIX) === 0);
    $name = $typed ? pg_signature_typed_name_clean(substr($value, strlen(PG_SIGNATURE_TYPED_PREFIX))) : '';
    $message = $typed ? pg_signature_typed_name_message(pg_signature_typed_name_problem($name)) : '';
    $element = 'pg_signature_' . $id;
    $button = 'font:inherit;color:inherit;padding:.15rem .6rem;border:1px solid #868e96;border-radius:.25rem;background:transparent;cursor:pointer';

    $typed_box = $typing ? '
    <div data-pg-signature-typed style="display:' . ($typed ? 'block' : 'none') . '">
        <label for="' . $element . '_name" style="display:block;margin-bottom:.25rem">' . h(lang('Your name')) . '</label>
        <input type="text" id="' . $element . '_name" data-pg-signature-name value="' . h($name) . '" maxlength="' . PG_SIGNATURE_NAME_MAX . '" autocomplete="name"' . ($required ? ' aria-required="true"' : '') . ' aria-describedby="' . $element . '_hint' . (($message !== '') ? ' ' . $element . '_problem' : '') . '"' . (($message !== '') ? ' aria-invalid="true"' : '') . ' style="display:block;box-sizing:border-box;width:100%;font:inherit;color:#111111;background:#ffffff;padding:.5rem .75rem;border:1px solid #868e96;border-radius:.25rem">
        ' . (($message !== '') ? '<div id="' . $element . '_problem" data-pg-signature-problem role="alert" style="margin-top:.35rem;font-weight:bold">' . h($message) . '</div>' : '') . '
        <small id="' . $element . '_hint" style="display:block;margin-top:.35rem">' . h(lang('The name you type is written as your signature.')) . '</small>
    </div>' : '';

    return '
<div class="form-group pg-signature" role="group" aria-labelledby="' . $element . '_label"
    data-pg-signature
    data-pg-empty-text="' . h(lang('Not signed yet')) . '"
    data-pg-signed-text="' . h(lang('Signed')) . '"
    data-pg-type-text="' . h(lang('Type your name instead')) . '"
    data-pg-draw-text="' . h(lang('Draw your signature instead')) . '">
    <label id="' . $element . '_label" for="' . $element . '">' . h($label) . ($required ? ' <span aria-hidden="true">*</span>' : '') . '</label>
    <canvas id="' . $element . '" style="display:' . ($typed ? 'none' : 'block') . ';width:100%;height:170px;border:1px solid #ced4da;border-radius:.25rem;background:#ffffff;touch-action:none;cursor:crosshair"></canvas>' . $typed_box . '
    <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.5rem .75rem;margin-top:.35rem">
        <button type="button" data-pg-signature-clear style="' . $button . '">' . h(lang('Clear')) . '</button>' . ($typing ? '
        <button type="button" data-pg-signature-mode style="display:none;' . $button . '">' . h($typed ? lang('Draw your signature instead') : lang('Type your name instead')) . '</button>' : '') . '
        <small data-pg-signature-status role="status"></small>
    </div>
    <input type="hidden" name="' . $id . '" data-pg-signature-value value="' . h($value) . '">
    <input type="hidden" name="' . $id . '_strokes" data-pg-signature-strokes value="' . h($strokes) . '">
</div>';
}

// The capture script, once per page. Same shape as the date picker and the rich
// text editor: the screen that finds such a field appends this to its system
// content.
function pg_signature_includes()
{
    $path = PG_FUNCTIONS_DIR . '/assets/js/signature_pad.js';

    return '
    <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/signature_pad.js?v=' . @filemtime($path) . '" defer></script>';
}

// Whether the document still hashes to what was signed.
//
// The seal answers "was this record edited"; this answers "was the thing that
// was signed edited", which is the question a contract raises. The answers come
// back out of form_data and the field definitions are read as they stand now, so
// an information field someone rewrote after the fact - and an information field
// is exactly where a contract is written - changes the answer.
//
// Returns true, false, or null when there is no hash to compare against.
function pg_signature_document_matches($record)
{
    if (!is_array($record) || empty($record['document_hash'])) {
        return null;
    }

    $source = pg_signature_document_source($record['page_id'], $record['form_id']);

    // The folder name an office-use field takes as its default value is the
    // folder of the page the form was shown on; the form's own page is the
    // one that can still be read.
    $folder_name = '';

    foreach ($source['fields'] as $field) {
        if (!empty($field['office_use_only']) && !empty($field['use_folder_name_for_default_value'])) {
            $folder_name = (string) db_value("SELECT folder.folder_name
                FROM page
                LEFT JOIN folder ON page.page_folder = folder.folder_id
                WHERE page.page_id = '" . e((int) $record['page_id']) . "'");
            break;
        }
    }

    return pg_signature_document_hash_matches(
        $record['document_hash'],
        $record['page_id'],
        $source['fields'],
        pg_signature_document_values($source['rows'], $record['form_field_id']),
        $record['consent_text'],
        $folder_name);
}

// The fields of the signed document: the ones a visitor sees. An office-use-only
// field is filled by staff after the fact, so neither its definition nor its
// answers are part of what was signed. The hash and the receipt both take
// their field set from here. Pure.
function pg_signature_signed_fields($fields)
{
    $signed = array();

    foreach ((array) $fields as $field) {
        if (is_array($field) && empty($field['office_use_only'])) {
            $signed[] = $field;
        }
    }

    return $signed;
}

// The ids of the office-use-only fields among $fields. Pure.
function pg_signature_office_field_ids($fields)
{
    $ids = array();

    foreach ((array) $fields as $field) {
        if (is_array($field) && isset($field['id']) && !empty($field['office_use_only'])) {
            $ids[(int) $field['id']] = true;
        }
    }

    return $ids;
}

// How many signed submissions keep a custom form field from being deleted;
// 0 lets it go. A Signature field is held by the submissions signed with it:
// its form_data row and drawing are what its form_signatures records point
// at. An Information field of the signed document (pg_signature_signed_fields())
// is held by every signed submission of its page: its text is inside their
// document hash. $field carries type and office_use_only. Pure.
function pg_signature_field_delete_lock($field, $field_signed, $page_signed)
{
    if (!is_array($field) || !isset($field['type'])) {
        return 0;
    }

    if ($field['type'] === 'signature') {
        return max(0, (int) $field_signed);
    }

    if (($field['type'] === 'information') && empty($field['office_use_only'])) {
        return max(0, (int) $page_signed);
    }

    return 0;
}

// The signed submissions that keep form field $field_id from being deleted
// (pg_signature_field_delete_lock()): array with count, name and type; count
// 0 when the field may be deleted.
function pg_signature_field_signed_count($field_id)
{
    $field_id = (int) $field_id;

    $field = db_item("SELECT name, type, office_use_only, page_id
        FROM form_fields
        WHERE id = '" . e($field_id) . "'");

    if (!is_array($field) || !pg_schema_has('form_signatures')
        || !in_array($field['type'], array('signature', 'information'), true)) {
        return array('count' => 0, 'name' => '', 'type' => '');
    }

    $field_signed = 0;
    $page_signed = 0;

    if ($field['type'] === 'signature') {
        $field_signed = (int) db_value("SELECT COUNT(DISTINCT form_id) FROM form_signatures
            WHERE form_field_id = '" . e($field_id) . "'");
    } elseif ((int) $field['page_id'] > 0) {
        $page_signed = (int) db_value("SELECT COUNT(DISTINCT form_id) FROM form_signatures
            WHERE page_id = '" . e((int) $field['page_id']) . "'");
    }

    return array(
        'count' => pg_signature_field_delete_lock($field, $field_signed, $page_signed),
        'name'  => (string) $field['name'],
        'type'  => (string) $field['type'],
    );
}

// The message of a field refused by pg_signature_field_delete_lock(), as HTML
// for a liveform error. $type is the field's type. A field name is one word
// of up to 100 characters, so it may break anywhere on a phone.
function pg_signature_field_delete_refusal($type, $name, $count)
{
    $name = '<span class="text-break">' . h($name) . '</span>';

    if ($type === 'signature') {
        return lang(array('string' => 'The field {var:1} was not deleted, because {var:2} submitted form(s) are signed with it.', 'vars' => array($name, (int) $count)));
    }

    return lang(array('string' => 'The field {var:1} was not deleted, because its text is part of the document signed in {var:2} submitted form(s).', 'vars' => array($name, (int) $count)));
}

// The document hash a signature is taken with: the signed fields and only
// their answers (pg_signature_signed_fields()). A Signature field has no
// answer: its row is empty, and one given in a later sitting is stored after
// this hash was taken. $signature_rows keeps those rows, as records were
// hashed before. Pure.
function pg_signature_signed_document_hash($page_id, $fields, $values, $consent_text, $signature_rows = false)
{
    $left_out = pg_signature_office_field_ids($fields);
    $signed_values = array();

    foreach ((array) $fields as $field) {
        if (!$signature_rows && is_array($field) && isset($field['id'], $field['type']) && ($field['type'] === 'signature')) {
            $left_out[(int) $field['id']] = true;
        }
    }

    foreach ((array) $values as $field_id => $value) {
        if (!isset($left_out[(int) $field_id])) {
            $signed_values[$field_id] = $value;
        }
    }

    return pg_signature_document_hash($page_id, pg_signature_signed_fields($fields), $signed_values, $consent_text);
}

// What the site form stores for an office-use-only field the visitor does not
// see: the field's default value, or the folder name when the field takes it,
// in the shape the field loop of custom_form.php writes it.
function pg_signature_office_site_value($field, $folder_name)
{
    $value = !empty($field['use_folder_name_for_default_value'])
        ? (string) $folder_name
        : (isset($field['default_value']) ? (string) $field['default_value'] : '');

    $type = isset($field['type']) ? (string) $field['type'] : '';

    if (($type === 'text area') && !empty($field['wysiwyg'])) {
        $value = prepare_rich_text_editor_content_for_input(pg_sanitize_rich_text($value));
    }

    return (string) prepare_form_data_for_input($value, $type);
}

// Whether a stored document hash is the document as it stands. Records hashed
// with an older recipe are not rewritten (the hash is inside the seal, the
// stamped digest and receipts already handed out), so four readings are tried,
// and equality with the stored hash is the proof in each: the recipe of today;
// the same with the empty rows of the form's other signatures; the first
// recipe, every field and answer; and the first recipe with each office-use
// answer put back to what the site form stored for it
// (pg_signature_office_site_value()). A changed visible field, answer,
// information text or consent sentence fails all four. Pure.
function pg_signature_document_hash_matches($stored_hash, $page_id, $fields, $values, $consent_text, $folder_name)
{
    $stored_hash = (string) $stored_hash;

    if ($stored_hash === '') {
        return false;
    }

    if (hash_equals($stored_hash, pg_signature_signed_document_hash($page_id, $fields, $values, $consent_text))) {
        return true;
    }

    if (hash_equals($stored_hash, pg_signature_signed_document_hash($page_id, $fields, $values, $consent_text, true))) {
        return true;
    }

    if (hash_equals($stored_hash, pg_signature_document_hash($page_id, $fields, $values, $consent_text))) {
        return true;
    }

    $office = pg_signature_office_field_ids($fields);

    if (!$office) {
        return false;
    }

    $site_values = (array) $values;

    foreach ((array) $fields as $field) {
        if (is_array($field) && isset($field['id']) && isset($office[(int) $field['id']])) {
            $site_values[(int) $field['id']] = pg_signature_office_site_value($field, $folder_name);
        }
    }

    return hash_equals($stored_hash, pg_signature_document_hash($page_id, $fields, $site_values, $consent_text));
}

// The answers of a submission as its form_data rows hold them, field id =>
// value. A field with several rows is a check box group or a multiple pick
// list and is the list of its rows in order; the signature's own row holds no
// value and is left out. Pure.
function pg_signature_document_values($rows, $own_field_id)
{
    $values = array();

    foreach ((array) $rows as $row) {
        $field_id = (int) $row['form_field_id'];

        if ($field_id === (int) $own_field_id) {
            continue;
        }

        if (array_key_exists($field_id, $values)) {
            if (!is_array($values[$field_id])) {
                $values[$field_id] = array($values[$field_id]);
            }

            $values[$field_id][] = $row['data'];

        } else {
            $values[$field_id] = $row['data'];
        }
    }

    return $values;
}

// The fields of a form's page, in the order they are shown, and the form_data
// rows of a submission: what the document hash and the receipt are read from.
function pg_signature_document_source($page_id, $form_id)
{
    $fields = db_items("SELECT id, name, label, type, required, information,
            office_use_only, default_value, use_folder_name_for_default_value, wysiwyg
        FROM form_fields
        WHERE page_id = '" . e((int) $page_id) . "'
        ORDER BY sort_order ASC");

    $rows = db_items("SELECT form_field_id, data, type
        FROM form_data
        WHERE form_id = '" . e((int) $form_id) . "'
        ORDER BY id ASC");

    return array('fields' => (array) $fields, 'rows' => (array) $rows);
}

// The document hash of a stored submission: the page's signed fields as they
// stand and their answers as the form_data rows hold them. The hash taken when
// the form is signed is this one (pg_signature_store_pending()), so a check
// later reads exactly what was hashed: a posted date, a ticked box or a rich
// text answer is stored in another shape than it was posted in.
function pg_signature_stored_document_hash($page_id, $form_id, $form_field_id, $consent_text)
{
    $source = pg_signature_document_source($page_id, $form_id);

    return pg_signature_signed_document_hash($page_id, $source['fields'], pg_signature_document_values($source['rows'], $form_field_id), $consent_text);
}

// Stores the signatures of a submission once all of its form_data rows are
// written, and points each signature's row at its drawing. Each pending item
// is field_id, label (the consent text), png and strokes
// (pg_signature_clean_strokes()). The form's endpoints write a signature's
// row with no file and call this after their field loop: the document hash
// has to cover the answers as stored, and the fields after the signature are
// not stored before the loop ends.
function pg_signature_store_pending($form_id, $page_id, $pending)
{
    foreach ((array) $pending as $item) {
        $field_id = (int) $item['field_id'];

        $file_id = pg_signature_store($form_id, $field_id, $item['png'], array(
            'page_id' => (int) $page_id,
            'document_hash' => pg_signature_stored_document_hash($page_id, $form_id, $field_id, (string) $item['label']),
            'consent_text' => (string) $item['label'],
            'strokes' => (string) $item['strokes'],
        ));

        if ($file_id !== false) {
            db("UPDATE form_data SET file_id = '" . (int) $file_id . "'
                WHERE (form_id = '" . (int) $form_id . "') AND (form_field_id = '" . $field_id . "')");
        }
    }
}

// Whether the drawing on disk is still the drawing that was signed.
//
// The third question, after the record and the document. Nothing else asks it:
// the seal covers the file's id, not its contents, so replacing the file used to
// change the signature without changing anything that was checked.
//
// Returns true, false, or null for a record written before the digest was kept.
function pg_signature_image_matches($record)
{
    if (!is_array($record) || empty($record['image_hash'])) {
        return null;
    }

    $name = db_value("SELECT name FROM files WHERE id = '" . e((int) $record['file_id']) . "'");

    if (!$name) {
        return false;
    }

    // The local file, or for a drawing the object store holds a copy fetched
    // from it: the move job removes the local file, and a missing local file
    // is not a replaced drawing.
    $path = pg_file_reader_path((string) $name);

    if (($path === '') || !is_file($path)) {
        return false;
    }

    return hash_equals((string) $record['image_hash'], hash_file('sha256', $path));
}

// Whether the record was sealed before the site was set up without its key: its
// seal then says nothing, neither intact nor changed.
function pg_signature_seal_unknown($record)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_key_check.php');

    return pg_site_key_seal_unknown((int) ($record['signed_at'] ?? 0));
}

// What the record's seal says, in a few words.
function pg_signature_seal_words($verified, $other_key = false)
{
    if ($verified) {
        return lang('Record intact');
    }

    return $other_key ? lang('Record seal cannot be checked here') : lang('Record does not match its seal');
}

// The verdicts a stored signature is shown with: the record seal, the document
// and the drawing on disk, each from its own check. A screen that prints only
// the first two calls a replaced drawing intact, because the seal covers the
// file's id and not its contents. The drawing's verdict is left out for a
// record written before its digest was kept ($image === null).
// $other_key: the seal was made with a key this site does not have.
function pg_signature_verdicts($verified, $document, $image, $other_key = false)
{
    $verdicts = array(
        pg_signature_seal_words($verified, $other_key),
        $document === null
            ? lang('Document not recorded')
            : ($document ? lang('Document unchanged') : lang('Document changed since it was signed')),
    );

    if ($image !== null) {
        $verdicts[] = $image ? lang('Signature file unchanged') : lang('Signature file changed since it was signed');
    }

    return $verdicts;
}

// A stored signature, shown rather than offered. Every screen that displays a
// submitted form uses this: once signed there is no control anywhere, because a
// signature that can be redrawn is not evidence of anything.
function pg_signature_display($record, $options = array())
{
    if (!is_array($record) || empty($record['file_id'])) {
        return '';
    }

    $file = db_item("SELECT name FROM files WHERE id = '" . e((int) $record['file_id']) . "' LIMIT 1");

    if (!is_array($file) || empty($file['name'])) {
        return '';
    }

    $url = OUTPUT_PATH . $file['name'];
    $signed = (int) (isset($record['signed_at']) ? $record['signed_at'] : 0);

    // The download name says what the file is; files.name is a storage name
    // and means nothing to whoever opens it a year later. The download attribute
    // is enough because the file is served from this same origin.
    $download_name = 'signature-' . (int) $record['form_id'] . '-' . (int) $record['form_field_id'] . '-' . date('Y-m-d', $signed) . '.png';

    $output = '
<div class="pg-signature-view">
    <img src="' . h($url) . '" alt="' . h(lang('Signature')) . '" style="box-sizing:border-box;max-width:min(100%,320px);height:auto;display:block;border:1px solid #ced4da;border-radius:.25rem;background:#ffffff">
    <a href="' . h($url) . '" download="' . h($download_name) . '" style="display:inline-block;margin-top:.35rem">' . h(lang('Download')) . '</a>
    <a href="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/signature_receipt.php?form_id=' . (int) $record['form_id'] . '&field_id=' . (int) $record['form_field_id']) . '" target="_blank" style="display:inline-block;margin:.35rem 0 0 1rem">' . h(lang('Evidence receipt')) . '</a>';

    $method = pg_signature_method_note($record);

    if ($method !== '') {
        $output .= '
    <div style="margin-top:.35rem;overflow-wrap:anywhere">' . h($method) . '</div>';
    }

    if (empty($options['image_only'])) {
        $verdicts = pg_signature_verdicts(
            pg_signature_verify($record),
            pg_signature_document_matches($record),
            pg_signature_image_matches($record),
            pg_signature_seal_unknown($record));

        $output .= '
    <small style="display:block;margin-top:.35rem">'
            . h(lang(array(
                'string' => 'Signed on {var:1}',
                // An absolute time, in the site's own day/month order.
                // DATE_FORMAT is a site setting ('month_day'), not a date()
                // pattern, and relative time is no use on a signature.
                'vars' => date(get_date_format_code() . '/Y ' . pg_time_format_code(), $signed),
            )))
            . ' &middot; ' . h($record['ip_address'])
            . ' &middot; ' . implode(' &middot; ', array_map('h', $verdicts))
            . '</small>';
    }

    $output .= '
</div>';

    return $output;
}


// The signed document, as it can be read back: the fields in the order they
// were shown, and the answers that were given.
//
// This is the same set the hash covers (pg_signature_signed_fields()), which is
// the point - the receipt shows what was hashed and nothing else, so
// "unchanged" means what it says. Office-use-only fields are not printed.
function pg_signature_document_parts($record)
{
    $source = pg_signature_document_source($record['page_id'], $record['form_id']);
    $office = pg_signature_office_field_ids($source['fields']);

    $answers = array();

    foreach ($source['rows'] as $row) {
        $field_id = (int) $row['form_field_id'];

        if (isset($office[$field_id])) {
            continue;
        }

        if (!isset($answers[$field_id])) {
            $answers[$field_id] = array('values' => array(), 'html' => ($row['type'] === 'html'));
        }

        $answers[$field_id]['values'][] = (string) $row['data'];
    }

    return array('fields' => pg_signature_signed_fields($source['fields']), 'answers' => $answers);
}

// Who signed, for the receipt: the account's name, the number of an account
// that is gone (deleted or erased; its name is not kept with the signature),
// or a guest when the signature was given without one. Not escaped. Pure.
function pg_signature_signer_name($user_id, $username)
{
    if ((int) $user_id <= 0) {
        return lang('Guest');
    }

    return ((string) $username !== '')
        ? (string) $username
        : lang(array('string' => 'Deleted user #{var:1}', 'vars' => (int) $user_id));
}

// The files a submission's answers name: field id => whether the file is still
// there. An upload keeps its file beside an empty text, so the text alone reads
// as an unanswered question. Read apart from pg_signature_document_source(),
// because the document hash does not cover it.
function pg_signature_attached_files($form_id)
{
    $files = array();

    foreach ((array) db_items("SELECT form_data.form_field_id, files.id AS found_id
        FROM form_data
        LEFT JOIN files ON files.id = form_data.file_id
        WHERE (form_data.form_id = '" . e((int) $form_id) . "') AND (form_data.file_id > 0)
        ORDER BY form_data.id ASC") as $row) {
        $files[(int) $row['form_field_id']] = ((int) $row['found_id'] > 0);
    }

    return $files;
}

// What the receipt prints for an answer that is a file, without the file's
// name, which is its address. Pure.
function pg_signature_attached_file_html($kept)
{
    return h($kept ? lang('A file was attached.') : lang('A file was attached; it has been deleted since.'))
        . '<br><small>' . h(lang('The file itself is not part of the signed fingerprint.')) . '</small>';
}

// The receipt: one printable page carrying the signature, the document it was
// given under, and what can still be said about both.
//
// A standalone document on purpose. It is saved, attached to a contract file and
// opened years later by someone who has never seen this panel, so it carries its
// own styling and depends on nothing that has to still be installed.
function pg_signature_receipt_html($record)
{
    if (!is_array($record) || empty($record['id'])) {
        return '';
    }

    $verified = pg_signature_verify($record);
    $document_matches = pg_signature_document_matches($record);
    $image_matches = pg_signature_image_matches($record);
    $parts = pg_signature_document_parts($record);
    $attached = pg_signature_attached_files($record['form_id']);

    $file = db_item("SELECT name FROM files WHERE id = '" . e((int) $record['file_id']) . "' LIMIT 1");
    $image_url = (is_array($file) && !empty($file['name'])) ? (OUTPUT_PATH . $file['name']) : '';

    $form = db_item("SELECT reference_code, submitted_timestamp FROM forms WHERE id = '" . e((int) $record['form_id']) . "' LIMIT 1");
    $page_name = (string) db_value("SELECT page_name FROM page WHERE page_id = '" . e((int) $record['page_id']) . "'");

    $signer = '';

    if (!empty($record['user_id'])) {
        $signer = (string) db_value("SELECT user_username FROM user WHERE user_id = '" . e((int) $record['user_id']) . "'");
    }

    $stamp = date(get_date_format_code() . '/Y ' . ((pg_time_format_code() === 'H:i') ? 'H:i:s' : 'g:i:s A'), (int) $record['signed_at']);

    // Warnings come first and are the only colour on the page. Everything below
    // them describes the document as it stands NOW, and if it no longer matches
    // what was signed the reader has to know that before reading it, not after.
    $warnings = '';

    if ($document_matches === false) {
        $warnings .= '<p class="warn">' . h(lang('This document was changed after it was signed. What is shown below is the version as it stands now, not the version that was signed.')) . '</p>';
    }

    if (!$verified) {
        $warnings .= '<p class="warn">' . h(pg_signature_seal_unknown($record)
            ? lang('This record was sealed before the site moved to this server without its encryption key, so it cannot be checked here whether it was edited since.')
            : lang('The stored record does not match its seal, so it was edited after it was written.')) . '</p>';
    }

    if ($image_matches === false) {
        $warnings .= '<p class="warn">' . h(lang('The signature file was replaced or removed after it was signed, so the picture shown is not the one that was signed.')) . '</p>';
    }

    $document = '';

    foreach ($parts['fields'] as $field) {
        $field_id = (int) $field['id'];

        // An information field is not a question, it is the text being agreed
        // to - the contract itself - so it is printed as written.
        if ($field['type'] === 'information') {
            $document .= '<div class="prose"' . pg_rtl_block_attr($field['information']) . '>' . $field['information'] . '</div>';

            continue;
        }

        // The signature has its own block above; repeating it as an empty answer
        // would read as an unanswered question.
        if ($field['type'] === 'signature') {
            continue;
        }

        $answer = isset($parts['answers'][$field_id]) ? $parts['answers'][$field_id] : null;
        $printed = '';

        if ($answer !== null) {
            $values = array();

            foreach ($answer['values'] as $value) {
                if ($value === '') {
                    continue;
                }

                // A rich text answer is stored as markup and was written by the
                // person signing; it is printed the way every other screen in
                // this software prints it, filtered against the allow-list.
                if ($answer['html']) {
                    $rich = pg_sanitize_rich_text($value);
                    $values[] = pg_rtl_apart($rich) ? '<div dir="auto">' . $rich . '</div>' : $rich;
                } else {
                    $values[] = pg_rtl_isolate(nl2br(h($value)));
                }
            }

            $printed = implode('<br>', $values);
        }

        if (isset($attached[$field_id])) {
            $printed .= ($printed === '' ? '' : '<br>') . pg_signature_attached_file_html($attached[$field_id]);
        }

        $document .=
            '<div class="row"><div class="key">' . pg_rtl_isolate(h($field['label'] !== '' ? $field['label'] : $field['name'])) . '</div>'
            . '<div class="value">' . ($printed === '' ? '<span class="muted">&mdash;</span>' : $printed) . '</div></div>';
    }

    $facts = array(
        array(lang('Consent text'), pg_rtl_isolate(h($record['consent_text']))),
        array(lang('Signed at'), h($stamp)),
        array(lang('IP address'), pg_rtl_isolate(h($record['ip_address']))),
        array(lang('Signed by'), pg_rtl_isolate(h(pg_signature_signer_name($record['user_id'] ?? 0, $signer)))),
        array(lang('Browser'), pg_rtl_isolate(h($record['user_agent']))),
    );

    // First among the facts, right under the picture it is about.
    $method = pg_signature_method_note($record);

    if ($method !== '') {
        array_unshift($facts, array(lang('How it was signed'), h($method)));
    }

    $checks = array(
        array(lang('Document fingerprint (SHA-256)'), '<span class="mono">' . h($record['document_hash']) . '</span>'),
        array(lang('Document'), h($document_matches === null
            ? lang('Document not recorded')
            : ($document_matches ? lang('Document unchanged') : lang('Document changed since it was signed')))),
        array(lang('Signature file fingerprint (SHA-256)'), $record['image_hash'] === ''
            ? '<span class="muted">&mdash;</span>'
            : '<span class="mono">' . h($record['image_hash']) . '</span>'),
        array(lang('Signature file'), $image_matches === null
            ? '<span class="muted">&mdash;</span>'
            : h($image_matches ? lang('Signature file unchanged') : lang('Signature file changed since it was signed'))),
        array(lang('Record seal'), h(pg_signature_seal_words($verified, pg_signature_seal_unknown($record)))),
    );

    // The stamp is the one line here that does not rest on this site's word, so
    // it says who vouched and hands over the token that proves it.
    if (!empty($record['stamp_token'])) {
        $stamp_time = (int) $record['stamp_time'];

        $checks[] = array(lang('Time stamp'),
            pg_rtl_isolate(h($record['stamp_authority']))
            . ($stamp_time ? ' &middot; ' . pg_rtl_isolate(h(gmdate('Y-m-d H:i:s', $stamp_time)) . ' UTC') : '')
            . ' &middot; <a href="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/signature_receipt.php?form_id=' . (int) $record['form_id'] . '&field_id=' . (int) $record['form_field_id'] . '&token=1') . '">' . h(lang('Download token')) . '</a>');

        $checks[] = array(lang('Stamped digest'),
            '<span class="mono">' . h($record['stamp_digest']) . '</span>'
            . '<br><small>' . h(lang('SHA-256 of the document fingerprint, the signature file fingerprint and the signing time, each on its own line.'))
            . '<br>' . h(pg_signature_stamp_time_line($record['signed_at'])) . '</small>');

    } else {
        $checks[] = array(lang('Time stamp'), '<span class="muted">' . h(lang('Not obtained')) . '</span>');
    }

    $checks[] = array(lang('Reference'), pg_rtl_isolate(h($record['form_id'] . ' / ' . $record['form_field_id'] . ' / ' . $record['id']))
        . (!empty($form['reference_code']) ? ' &middot; ' . pg_rtl_isolate(h($form['reference_code'])) : ''));

    $fact_rows = '';

    foreach ($facts as $fact) {
        $fact_rows .= '<div class="row"><div class="key">' . h($fact[0]) . '</div><div class="value">' . $fact[1] . '</div></div>';
    }

    $check_rows = '';

    foreach ($checks as $check) {
        $check_rows .= '<div class="row"><div class="key">' . h($check[0]) . '</div><div class="value">' . $check[1] . '</div></div>';
    }

    $language = lang(array('info' => true));

    return '<!doctype html>
<html lang="' . h($language) . '"' . pg_tr_dir_attr($language) . '>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>' . h(lang('Signature Evidence Receipt')) . '</title>
<style>
    :root { color-scheme: light; }
    body { margin: 0; padding: 2rem 1rem; background: #f2f2f2; color: #111;
        font: 14px/1.55 -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; }
    .sheet { max-width: 46rem; margin: 0 auto; background: #fff; padding: 2.5rem;
        border: 1px solid #ddd; }
    h1 { font-size: 1.35rem; margin: 0 0 .25rem; }
    h2 { font-size: .8rem; text-transform: uppercase; letter-spacing: .06em;
        color: #555; margin: 2rem 0 .6rem; border-bottom: 1px solid #e3e3e3; padding-bottom: .3rem; }
    .origin { color: #555; margin: 0 0 1.5rem; }
    .row { display: flex; gap: 1rem; padding: .4rem 0; border-bottom: 1px solid #f0f0f0; }
    .row:last-child { border-bottom: 0; }
    .key { flex: 0 0 13rem; color: #555; }
    .value { flex: 1 1 auto; min-width: 0; overflow-wrap: anywhere; }
    .muted { color: #999; }
    .mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: .85em; }
    .prose { margin: .6rem 0 1rem; }
    .prose img { max-width: 100%; height: auto; }
    .warn { border: 1px solid #b23; background: #fdf0f1; color: #7a1220; padding: .7rem .9rem; margin: 0 0 1rem; }
    .signature img { box-sizing: border-box; max-width: min(100%, 22rem); height: auto; display: block; border: 1px solid #ddd; background: #fff; }
    .note { color: #555; font-size: .85rem; margin-top: 2rem; border-top: 1px solid #e3e3e3; padding-top: .8rem; }
    .actions { max-width: 46rem; margin: 1rem auto 0; text-align: right; }
    .actions button { font: inherit; padding: .4rem 1rem; border: 1px solid #bbb; background: #fff; cursor: pointer; }
    /* Two columns need room for both. Below that the label reads as a heading
       over its value, which is the same information in the shape that fits. */
    @media (max-width: 34rem) {
        body { padding: .75rem .5rem; }
        .sheet { padding: 1.25rem; }
        .row { display: block; }
        .key { flex: none; margin-bottom: .1rem; }
    }
    @media print {
        body { background: #fff; padding: 0; }
        .sheet { border: 0; padding: 0; max-width: none; }
        .actions { display: none; }
    }
' . pg_rtl_paper_css('.origin,.warn,.note,.key,.value,.value small') . (pg_tr_language_rtl($language) ? '.actions{text-align:left}' : '') . '</style>
</head>
<body>
<div class="sheet">
    <h1>' . h(lang('Signature Evidence Receipt')) . '</h1>
    <p class="origin">' . h(lang(array(
        'string' => 'Produced by {var:1} on {var:2}',
        'vars' => array(HOSTNAME, date(get_date_format_code() . '/Y ' . pg_time_format_code(), time())),
    ))) . ' &middot; ' . pg_rtl_isolate(h(pg_row_own_name($page_name, $record['page_id']))) . '</p>

    ' . $warnings . '

    <h2>' . h(lang('Signature')) . '</h2>
    <div class="signature">' . ($image_url !== '' ? '<img src="' . h($image_url) . '" alt="' . h(lang('Signature')) . '">' : '<span class="muted">&mdash;</span>') . '</div>
    ' . $fact_rows . '

    <h2>' . h(lang('Signed document')) . '</h2>
    ' . $document . '

    <h2>' . h(lang('Verification')) . '</h2>
    ' . $check_rows . '

    <p class="note">' . h(lang('This is an ordinary electronic signature. It is not a qualified electronic signature and does not carry the legal effect of a handwritten signature.')) . '</p>
</div>
<div class="actions"><button type="button" onclick="window.print()">' . h(lang('Print')) . '</button></div>
</body>
</html>';
}


// ---------------------------------------------------------------------------
// RFC 3161 time stamping
//
// signed_at is this server's clock, which makes it this site's own word about
// when something happened - the one claim in the record that the site itself
// has an interest in. A time stamp is a third party's word about the same
// moment, over a digest that anyone holding the receipt can rebuild.
//
// The request and the reply are DER-encoded ASN.1. PHP's openssl extension does
// not expose the time stamp functions and the openssl command line is off on
// most shared hosting (the disable_functions rule), so the structures are built
// and read here. They are small: the request is one SEQUENCE of four fields.
//
// The token is stored and shown, not verified against its certificate chain
// here. Verification is what an RFC 3161 tool is for, and the receipt hands the
// token over so one can be used - "openssl ts -reply -in <file> -token_in
// -text" reads it, and so does any timestamp checker.
// ---------------------------------------------------------------------------

// The call is made while the visitor waits, which is the one place this software
// says not to make network calls. The reason it is here anyway: a stamp taken
// later attests a later moment, and the moment is the whole point. The cost is
// bounded instead - a short timeout, and a failure that leaves the signature
// stored without a stamp rather than refusing the signature.
define('PG_SIGNATURE_TSA_TIMEOUT', 6);

// Bytes a time stamp authority's reply may have: a token is a few kilobytes,
// with the authority's certificate chain at most a few dozen.
define('PG_SIGNATURE_TSA_MAX_REPLY', 262144);

// The value the authority is asked to vouch for: the document, the bytes of the
// drawing, and the moment. All three are printed on the receipt, so the recipe
// below is reproducible by whoever holds it.
function pg_signature_stamp_digest($document_hash, $image_hash, $signed_at)
{
    return hash('sha256', $document_hash . "\n" . $image_hash . "\n" . (int) $signed_at);
}

// The signing time as the stamp's digest holds it, for the receipt: the
// digest takes Unix seconds, and the receipt's own date is local time with
// no zone, so without this line nobody can rebuild the digest. Pure.
function pg_signature_stamp_time_line($signed_at)
{
    return lang(array(
        'string' => 'Signing time as written into the digest: {var:1} (seconds since 1970-01-01 00:00 UTC)',
        'vars' => (string) (int) $signed_at,
    ));
}

// Where to ask. Empty means the site has not chosen an authority and no stamp
// is taken; nothing else about a signature changes.
function pg_signature_tsa_url()
{
    return (defined('SIGNATURE_TSA_URL') && (SIGNATURE_TSA_URL !== '')) ? (string) SIGNATURE_TSA_URL : '';
}

// How the authority wants to be told who is asking. Free ones want nothing;
// commercial ones that sell against an account generally take HTTP basic.
//
// Kamu SM is neither: it carries the customer number and password inside the
// request rather than in a header, and the encoding is in the integration
// documentation a customer receives. It is deliberately not offered as a choice
// until that has been checked against their test server - a scheme that is
// listed but does not work is worse than one that is missing.
function pg_signature_tsa_auth()
{
    return (defined('SIGNATURE_TSA_AUTH') && (SIGNATURE_TSA_AUTH === 'basic')) ? 'basic' : 'none';
}

function pg_signature_der_length($length)
{
    if ($length < 128) {
        return chr($length);
    }

    $bytes = '';

    while ($length > 0) {
        $bytes = chr($length & 0xFF) . $bytes;
        $length >>= 8;
    }

    return chr(0x80 | strlen($bytes)) . $bytes;
}

function pg_signature_der_tlv($tag, $content)
{
    return chr($tag) . pg_signature_der_length(strlen($content)) . $content;
}

// DER integers are signed, so a leading byte with the high bit set would read
// as a negative number; a zero byte in front keeps it positive.
function pg_signature_der_integer_bytes($bytes)
{
    if (($bytes === '') || (ord($bytes[0]) & 0x80)) {
        $bytes = chr(0) . $bytes;
    }

    return pg_signature_der_tlv(0x02, $bytes);
}

// Big-endian bytes of a non-negative number without leading zero bytes, at
// least one byte. A random nonce starts with a zero byte one time in 256,
// and a DER integer must be minimal: a zero byte before a byte without its
// high bit is padding, which a strict decoder refuses (OpenSSL's does).
function pg_signature_der_unsigned_bytes($bytes)
{
    $bytes = ltrim((string) $bytes, "\x00");

    return ($bytes === '') ? "\x00" : $bytes;
}

// One TLV, or false when the data runs out. $offset moves past what was read.
function pg_signature_der_read($data, &$offset)
{
    if (($offset + 2) > strlen($data)) {
        return false;
    }

    $tag = ord($data[$offset]);
    $offset++;

    $first = ord($data[$offset]);
    $offset++;

    if ($first < 128) {
        $length = $first;

    } else {
        $count = $first & 0x7F;

        // A four byte length is 4 GB; anything longer is not a reply, it is a
        // malformed stream walking off the end of the buffer.
        if (($count === 0) || ($count > 4) || (($offset + $count) > strlen($data))) {
            return false;
        }

        $length = 0;

        for ($i = 0; $i < $count; $i++) {
            $length = ($length << 8) | ord($data[$offset]);
            $offset++;
        }
    }

    if (($offset + $length) > strlen($data)) {
        return false;
    }

    $node = array('tag' => $tag, 'content' => substr($data, $offset, $length), 'length' => $length);
    $offset += $length;

    return $node;
}

// The first GeneralizedTime anywhere in the structure. In a time stamp token
// that is the genTime of the TSTInfo, which is the only one there.
//
// Octet strings are walked into as well as constructed nodes: the signed
// content of a token is an octet string holding more DER, and the time is
// inside it.
function pg_signature_der_find_time($data, $depth = 0)
{
    if ($depth > 12) {
        return '';
    }

    $offset = 0;

    while ($offset < strlen($data)) {
        $node = pg_signature_der_read($data, $offset);

        if ($node === false) {
            return '';
        }

        // The message imprint before genTime is an octet string of random
        // digest bytes, and read as DER those can hold a 0x18 node; only a
        // value shaped like a time is taken.
        if (($node['tag'] === 0x18) && preg_match('/^\d{14}(\.\d+)?Z$/', $node['content'])) {
            return $node['content'];
        }

        if (($node['tag'] & 0x20) || ($node['tag'] === 0x04)) {
            $found = pg_signature_der_find_time($node['content'], $depth + 1);

            if ($found !== '') {
                return $found;
            }
        }
    }

    return '';
}

// "20260913034919Z", with optional fractional seconds, as a unix timestamp.
function pg_signature_parse_generalized_time($value)
{
    $value = trim((string) $value);

    if (($dot = strpos($value, '.')) !== false) {
        $value = substr($value, 0, $dot) . 'Z';
    }

    if (!preg_match('/^(\d{14})Z$/', $value, $found)) {
        return 0;
    }

    $time = DateTime::createFromFormat('YmdHis', $found[1], new DateTimeZone('UTC'));

    return ($time === false) ? 0 : (int) $time->getTimestamp();
}

// TimeStampReq: version 1, the sha256 imprint, a nonce, certReq true.
//
// The nonce is what ties the reply to this request and not to a recorded one;
// certReq asks the authority to put its certificate in the token, without which
// nobody can check the signature on it later.
function pg_signature_stamp_request($digest, $nonce)
{
    $algorithm = pg_signature_der_tlv(0x30,
        pg_signature_der_tlv(0x06, "\x60\x86\x48\x01\x65\x03\x04\x02\x01")   // 2.16.840.1.101.3.4.2.1 sha256
        . pg_signature_der_tlv(0x05, ''));

    $imprint = pg_signature_der_tlv(0x30, $algorithm . pg_signature_der_tlv(0x04, $digest));

    return pg_signature_der_tlv(0x30,
        pg_signature_der_integer_bytes(chr(1))
        . $imprint
        . pg_signature_der_integer_bytes(pg_signature_der_unsigned_bytes($nonce))
        . pg_signature_der_tlv(0x01, chr(0xFF)));
}

// The pg_curl_run() options of a request to a time stamp authority. The
// address is typed by the operator, and the server sends the request from
// inside its own network, so it is checked and pinned like every outgoing
// call to an operator's address (check_address): a loopback, private, link
// local or metadata address is refused, and no redirect is followed. Plain
// http stays allowed because many public authorities answer only on it; the
// reply is a token of a few kilobytes, so the body is capped.
// Pure.
function pg_signature_stamp_http_options($request, $auth, $username, $password)
{
    $options = array(
        'body'            => (string) $request,
        'headers'         => array(
            'Content-Type: application/timestamp-query',
            'Accept: application/timestamp-reply',
        ),
        'timeout'         => PG_SIGNATURE_TSA_TIMEOUT,
        'connect_timeout' => PG_SIGNATURE_TSA_TIMEOUT,
        'allow_http'      => true,
        'check_address'   => true,
        'cap'             => PG_SIGNATURE_TSA_MAX_REPLY,
    );

    // Credentials go only where the site said they should. Sending them to an
    // authority that was never told to expect them puts a password on the wire
    // for nothing.
    if (($auth === 'basic') && ((string) $username !== '')) {
        $options['userpwd'] = $username . ':' . $password;
    }

    return $options;
}

// Asks the configured authority to stamp $digest.
//
// Returns array(token, time, authority) or false. Every failure returns false
// and says so in the log: a signature without a stamp is worth keeping, and a
// refused signature is not.
// $settings lets a caller ask with an address and credentials other than the
// ones this request started with. The settings screen needs exactly that: its
// test button runs after the save, when the constants still hold what the page
// was loaded with, and testing the old address would answer the wrong question.
//
// $reason comes back with the failure in words, for a screen that has to say
// what went wrong rather than only write it to the log.
function pg_signature_request_stamp($digest, $settings = null, &$reason = null)
{
    $url = ($settings === null) ? pg_signature_tsa_url() : (string) (isset($settings['url']) ? $settings['url'] : '');
    $auth = ($settings === null) ? pg_signature_tsa_auth() : ((isset($settings['auth']) && ($settings['auth'] === 'basic')) ? 'basic' : 'none');
    $username = ($settings === null)
        ? (defined('SIGNATURE_TSA_USERNAME') ? SIGNATURE_TSA_USERNAME : '')
        : (string) (isset($settings['username']) ? $settings['username'] : '');
    $password = ($settings === null)
        ? (defined('SIGNATURE_TSA_PASSWORD') ? SIGNATURE_TSA_PASSWORD : '')
        : (string) (isset($settings['password']) ? $settings['password'] : '');

    $reason = '';

    if (($url === '') || !function_exists('curl_init') || !function_exists('pg_curl_run')) {
        $reason = 'no address';

        return false;
    }

    if (!function_exists('api_http_check_url')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/http.php');
    }

    $nonce = function_exists('random_bytes') ? random_bytes(8) : pack('N2', mt_rand(), mt_rand());
    $request = pg_signature_stamp_request(hex2bin($digest), $nonce);

    $answer = pg_curl_run('POST', $url, pg_signature_stamp_http_options($request, $auth, $username, $password));
    $response = (string) $answer['body'];
    $status = (int) $answer['status'];

    // A refused address has no cURL error number, only its reason; a reply
    // over the cap ends the transfer as cURL error 23.
    if ($status === 0 || $response === '') {
        if (!empty($answer['capped'])) {
            $reason = 'reply is too large';
        } elseif ($answer['errno'] > 0) {
            $reason = 'cURL ' . $answer['errno'] . ': ' . $answer['error'] . (function_exists('pg_curl_tls_hint') ? ' ' . pg_curl_tls_hint($answer['errno']) : '');
        } elseif ($status > 0) {
            $reason = 'HTTP ' . $status;
        } else {
            $reason = ((string) $answer['error'] !== '') ? (string) $answer['error'] : 'no reply';
        }

        pg_signature_stamp_failed($url, $reason);

        return false;
    }

    if ($status !== 200) {
        $reason = 'HTTP ' . $status;
        pg_signature_stamp_failed($url, $reason);

        return false;
    }

    $offset = 0;
    $outer = pg_signature_der_read($response, $offset);

    if (($outer === false) || ($outer['tag'] !== 0x30)) {
        $reason = 'reply is not DER';
        pg_signature_stamp_failed($url, $reason);

        return false;
    }

    $inner = 0;
    $status_info = pg_signature_der_read($outer['content'], $inner);

    if (($status_info === false) || ($status_info['tag'] !== 0x30)) {
        $reason = 'reply carries no status';
        pg_signature_stamp_failed($url, $reason);

        return false;
    }

    $status_offset = 0;
    $status_value = pg_signature_der_read($status_info['content'], $status_offset);
    $pki_status = (($status_value === false) || ($status_value['content'] === '')) ? -1 : ord($status_value['content']);

    // 0 granted, 1 granted with modifications. Anything else is a refusal.
    if (($pki_status !== 0) && ($pki_status !== 1)) {
        $reason = 'PKIStatus ' . $pki_status;
        pg_signature_stamp_failed($url, $reason);

        return false;
    }

    $token = pg_signature_der_read($outer['content'], $inner);

    if ($token === false) {
        $reason = 'reply carries no token';
        pg_signature_stamp_failed($url, $reason);

        return false;
    }

    // The token is stored whole, as it came: it is the evidence, and re-encoding
    // it would break the signature over it.
    $token_der = chr($token['tag']) . pg_signature_der_length($token['length']) . $token['content'];

    return array(
        'token' => base64_encode($token_der),
        'time' => pg_signature_parse_generalized_time(pg_signature_der_find_time($token_der)),
        'authority' => pg_signature_record_text($url, 255),
    );
}

// A stamp that could not be taken is written down. Otherwise the only trace is
// a receipt that quietly says nothing about time, and nobody learns that the
// authority has been unreachable for a month.
function pg_signature_stamp_failed($url, $reason)
{
    log_activity(pg_log_lang(array(
        'string' => 'Time stamp could not be obtained from {var:1}: {var:2}',
        'vars' => array($url, $reason),
    )), 'SYSTEM');
}

// The stored token as its raw bytes, for handing to a verifier.
function pg_signature_stamp_token($record)
{
    if (!is_array($record) || empty($record['stamp_token'])) {
        return '';
    }

    $token = base64_decode((string) $record['stamp_token'], true);

    return ($token === false) ? '' : $token;
}

/**
 * The time stamp authority password a Site Settings save writes. The box is
 * drawn empty and never carries the stored password back to the browser, so
 * an empty box keeps what is stored; the "Remove the saved value" tick
 * clears it. Pure.
 *
 * @param string $posted what the box sent
 * @param string $stored the password saved before
 * @param bool   $clear  the remove tick was set
 * @return string
 */
function pg_signature_tsa_password_to_store($posted, $stored, $clear)
{
    if ($clear) {
        return '';
    }

    return ((string) $posted !== '') ? (string) $posted : (string) $stored;
}
