<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Stands in for pinegrap/liveform.class.php beside init.php of this folder:
 * the messages of a form, kept in the session where the class keeps them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!isset($GLOBALS['run_case'])) {
	exit;
}

class liveform
{
	private function add($kind, $text) { $_SESSION['software']['liveforms']['translations'][0][$kind][] = $text; }
	public function mark_error($field, $text) { $this->add('errors', $text); }
	public function add_error($text) { $this->add('errors', $text); }
	public function add_notice($text) { $this->add('notices', $text); }
	public function assign_field_value($field, $value) { $_SESSION['software']['liveforms']['translations'][0][$field]['value'] = $value; }
}
