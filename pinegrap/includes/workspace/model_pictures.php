<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the pictures and PDFs of a model assistant's conversation, in
 * the form its provider takes. Pinegrap AI's loop writes them as the
 * image_url and file parts of a chat completions message; which form a
 * provider takes is in its row's marks (ws_model_marks(): pictures, files).
 * What a provider does not take is said in words, so the model never answers
 * as if it had seen it. Read by model_agents.php only when a conversation
 * holds such a part. Every function here is pure.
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
 * A chat completions body whose picture and file parts are ones the
 * provider takes: a part of a form it does not take becomes a text, a PDF
 * a document_url part where the row says so. Any other part, and a message
 * of plain text, is left as it is.
 *
 * @param array $payload
 * @param array $marks   ws_model_marks(): pictures, files
 * @return array
 */
function ws_model_parts_fit($payload, $marks)
{
    foreach ((array) $payload['messages'] as $index => $message) {
        if (!is_array($message) || !is_array($message['content'] ?? null)) {
            continue;
        }

        foreach ($message['content'] as $at => $part) {
            $type = is_array($part) ? (string) ($part['type'] ?? '') : '';

            if ($type === 'image_url') {
                $form = (strpos(ws_model_part_picture($part), 'data:') === 0) ? 'data' : 'url';

                if (!in_array($form, $marks['pictures'], true)) {
                    $payload['messages'][$index]['content'][$at] = ws_model_part_not_shown('picture', '');
                }
            } elseif ($type === 'file') {
                $payload['messages'][$index]['content'][$at] = ws_model_part_file($part, $marks['files']);
            }
        }
    }

    return $payload;
}

/**
 * A picture part's address or data URL.
 *
 * @param array $part an image_url part
 * @return string
 */
function ws_model_part_picture($part)
{
    $url = $part['image_url'] ?? '';
    $url = is_array($url) ? ($url['url'] ?? '') : $url;

    return is_string($url) ? $url : '';
}

/**
 * A file part as a provider takes it.
 *
 * @param array  $part a file part
 * @param string $form the row's files mark
 * @return array
 */
function ws_model_part_file($part, $form)
{
    if ($form === '') {
        return ws_model_part_not_shown('file', $part['file']['filename'] ?? '');
    }

    if ($form === 'document_url') {
        return array('type' => 'document_url', 'document_url' => (string) ($part['file']['file_data'] ?? ''), 'document_name' => (string) ($part['file']['filename'] ?? ''));
    }

    return $part;
}

/**
 * The words in place of a picture or a file the model is not shown.
 *
 * @param string $what 'picture' or 'file'
 * @param mixed  $name the file's name, '' for none
 * @return array a text part
 */
function ws_model_part_not_shown($what, $name)
{
    $name = is_string($name) ? trim($name) : '';

    return array('type' => 'text', 'text' => 'The ' . $what . (($name !== '') ? ' ' . $name : '') . ' could not be shown to you. Say so in your answer, and do not describe it.');
}

/**
 * A message's parts as the blocks of Anthropic's Messages API, in their
 * order: a picture an image block, a PDF a document block, texts beside
 * each other one text block.
 *
 * @param array $content a chat message's parts
 * @return array[]
 */
function ws_model_anthropic_blocks($content)
{
    $blocks = array();
    $texts = array();
    $flush = function () use (&$blocks, &$texts) {
        $text = trim(implode("\n", $texts));
        $texts = array();

        if ($text !== '') {
            $blocks[] = array('type' => 'text', 'text' => $text);
        }
    };

    foreach ($content as $part) {
        $type = is_array($part) ? (string) ($part['type'] ?? '') : '';
        $block = null;

        if ($type === 'image_url') {
            $block = ws_model_anthropic_media('image', ws_model_part_picture($part));
            $part = $block ? $part : ws_model_part_not_shown('picture', '');
        } elseif ($type === 'file') {
            $data = $part['file']['file_data'] ?? '';
            $block = ws_model_anthropic_media('document', is_string($data) ? $data : '');
            $part = $block ? $part : ws_model_part_not_shown('file', $part['file']['filename'] ?? '');
        }

        if ($block) {
            $flush();
            $blocks[] = $block;
        } elseif (is_array($part) && is_string($part['text'] ?? null)) {
            $texts[] = $part['text'];
        }
    }

    $flush();

    return $blocks;
}

/**
 * An image or a document block from an address or a data URL.
 *
 * @param string $kind image or document
 * @param string $url
 * @return array|null null for a type Anthropic does not take
 */
function ws_model_anthropic_media($kind, $url)
{
    if (strpos($url, 'https://') === 0) {
        return array('type' => $kind, 'source' => array('type' => 'url', 'url' => $url));
    }

    $types = ($kind === 'image') ? array('image/jpeg', 'image/png', 'image/gif', 'image/webp') : array('application/pdf');
    $comma = strpos($url, ';base64,');
    $type = (($comma !== false) && (strpos($url, 'data:') === 0)) ? strtolower(substr($url, 5, $comma - 5)) : '';

    if (!in_array($type, $types, true)) {
        return null;
    }

    return array('type' => $kind, 'source' => array('type' => 'base64', 'media_type' => $type, 'data' => substr($url, $comma + 8)));
}
