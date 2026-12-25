<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The signed-in state of a site's Membership Entrance page, drawn by
 * pg_membership_link_screen().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_INIT_LOADED')) {
    http_response_code(403);
    exit;
}

$button = ($look === 'system') ? 'software_input_submit_primary' : 'btn btn-primary';
?>
<?=$messages?>
<div class="membership_link">
	<h2><?=h($title)?></h2>
	<?php foreach ($lines as $line): ?>
	<p><?=h($line)?></p>
	<?php endforeach ?>
	<?php if ($verify_url !== ''): ?>
	<p><a href="<?=h($verify_url)?>" class="<?=$button?>"><?=h(lang('Verify my e-mail address'))?></a></p>
	<?php endif ?>
	<?php if ($field !== ''): ?>
	<form action="<?=$action_url?>" method="post">
		<?=$hidden?>
		<p>
			<label for="member_id"><?=h(MEMBER_ID_LABEL)?></label>
			<?=$field?>
		</p>
		<?php // No type attribute: pg_legal_kvkk_signup_html() puts the sign-up's consent before the first type="submit" it finds. ?>
		<button class="<?=$button?>"><?=h(lang('Link membership'))?></button>
	</form>
	<?php endif ?>
</div>
