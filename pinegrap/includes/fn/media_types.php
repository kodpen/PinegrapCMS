<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The content type of a sound or video file by its extension: the one list
 * get_file.php serves a file with and get_mime_type() (includes/fn/core.php)
 * describes it with, so a feed's enclosure names the type its address
 * answers. get_file.php, which never loads functions.php, requires this file
 * on its own.
 *
 * CONTRACT - the function in this file may only call PHP itself.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * Content types of sounds and videos, by lower-case extension without the dot.
 *
 * @return array extension => type
 */
function pg_media_types()
{
    return array(
        'au' => 'audio/basic',
        'snd' => 'audio/basic',
        'mid' => 'audio/midi',
        'midi' => 'audio/midi',
        'kar' => 'audio/midi',
        'mpga' => 'audio/mpeg',
        'mp2' => 'audio/mpeg',
        'mp2a' => 'audio/mpeg',
        'mp3' => 'audio/mpeg',
        'aif' => 'audio/x-aiff',
        'aiff' => 'audio/x-aiff',
        'aifc' => 'audio/x-aiff',
        'm3u' => 'audio/x-mpegurl',
        'ram' => 'audio/x-pn-realaudio',
        'rm' => 'audio/x-pn-realaudio',
        'rpm' => 'audio/x-pn-realaudio-plugin',
        'ra' => 'audio/x-realaudio',
        'wav' => 'audio/x-wav',
        'mp4a' => 'audio/mp4',
        'm4a' => 'audio/x-m4a',
        'mpeg' => 'video/mpeg',
        'mpg' => 'video/mpeg',
        'mpe' => 'video/mpeg',
        'qt' => 'video/quicktime',
        'mov' => 'video/quicktime',
        'mxu' => 'video/vnd.mpegurl',
        'avi' => 'video/x-msvideo',
        'movie' => 'video/x-sgi-movie',
        'asf' => 'video/x-ms-asf',
        'asx' => 'video/x-ms-asf',
        'wmv' => 'video/x-ms-wmv',
        'mp4' => 'video/mp4',
        'mp4v' => 'video/mp4',
        'mpg4' => 'video/mp4',
        'm4v' => 'video/x-m4v',
        // .weba is WebM audio; a .webm is drawn as a video.
        'weba' => 'audio/webm',
        'webm' => 'video/webm',
        'ogg' => 'audio/ogg',
        'oga' => 'audio/ogg',
        'opus' => 'audio/ogg',
        'aac' => 'audio/aac',
    );
}
