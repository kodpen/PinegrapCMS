<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// This file is a view partial. It is required from a page that has already run
// init.php and it depends on the constants and variables that bootstrap sets up.
// Requested directly over the web it runs with none of them and dies on the first
// constant it touches -- which is exactly how it turned up in the error log.
if (!defined('PG_INIT_LOADED')) {
    http_response_code(403);
    exit;
}
?>
<?=$messages?>
<div style="margin-top: 1em">
	<div class="account mobile_width" style="margin-bottom: 1em; display: inline-block; vertical-align: top; width: 46%; margin-right: 5%">
		<div class="heading">
			<?=h(lang('Account'))?>
			<?php if ($logout_url): ?>
			<a class="software_button_tiny_secondary" href="<?=h($logout_url)?>">
			<?=h(lang('Logout'))?>
			</a>
			<?php endif ?>
			<?php if ($change_password_url): ?>
			<a href="<?=h($change_password_url)?>" class="software_button_tiny_secondary">
			<?=h(lang('Change Password'))?>
			</a>
			<?php endif ?>
		</div>
		<table class="data" style="margin-bottom: 2em">
			<tr>
				<td><?=h(lang('Username'))?>:&nbsp;</td>
				<td><?=h(USER_USERNAME)?></td>
			</tr>
			<?php if (!empty($google_account_notice)): ?>
			<tr>
				<td><?=h(lang('Sign-in'))?>:&nbsp;</td>
				<td><?=$google_account_notice?></td>
			</tr>
			<?php endif ?>
			<?php if ($start_page_url): ?>
			<tr>
				<td><?=h(lang('My Start Page'))?>:&nbsp;</td>
				<td><a href="<?=h($start_page_url)?>"><?=h($start_page_name)?></a></td>
			</tr>
			<?php endif ?>
			<?php if ($reward_points): ?>
			<tr>
				<td><?=h(lang('Reward Points'))?>:&nbsp;</td>
				<td><?=h(pg_format_number($reward_points, 0))?></td>
			</tr>
			<?php endif ?>
		</table>
	</div>
	<div class="email_preferences mobile_width" style="margin-bottom: 1em; display: inline-block; vertical-align: top; width: 46%">
		<div class="heading">
			<?=h(lang('E-mail Preferences'))?>
			<?php if ($email_preferences_url): ?>
			<a href="<?=h($email_preferences_url)?>" class="software_button_tiny_secondary">
			<?=h(lang('Update'))?>
			</a>
			<?php endif ?>
		</div>
		<div class="data" style="margin-bottom: 2em">
			<?=h(USER_EMAIL_ADDRESS)?>
		</div>
	</div>
</div>
<div class="my_profile mobile_width" style="margin-bottom: 1em; display: inline-block; vertical-align: top; width: 46%; margin-right: 5%">
	<div class="heading">
		<?=h(lang('Profile'))?>
		<?php if ($my_account_profile_url): ?>
		<a href="<?=h($my_account_profile_url)?>" class="software_button_tiny_secondary">
		<?=h(lang('Update'))?>
		</a>
		<?php endif ?>
	</div>
	<div class="data" style="margin-bottom: 2em">
		<?php if ($first_name or $last_name): ?>
		<?=h($first_name)?> <?=h($last_name)?><br>
		<?php endif ?>
		<?php if ($title): ?>
		<?=h($title)?><br>
		<?php endif ?>
		<?php if ($company): ?>
		<?=h($company)?><br>
		<?php endif ?>
		<?php if ($business_address_1): ?>
		<?=h($business_address_1)?><br>
		<?php endif ?>
		<?php if ($business_address_2): ?>
		<?=h($business_address_2)?><br>
		<?php endif ?>
		<?php if ($business_city): ?>
		<?=h($business_city)?><?php if ($business_state or $business_zip_code): ?>, <?php endif ?>
		<?php endif ?>
		<?php if ($business_state): ?>
		<?=h($business_state)?>
		<?php endif ?>
		<?php if ($business_zip_code): ?>
		<?=h($business_zip_code)?>
		<?php endif ?>
		<?php if (
			$business_city
			
			or $business_state
			
			or $business_zip_code
			
			):?>
		<br>
		<?php endif ?>
		<?php if ($business_country): ?>
		<?=h($business_country)?><br>
		<?php endif ?>
		<?php if ($business_phone): ?>
		<?=h(lang('Main'))?>: <?=h($business_phone)?><br>
		<?php endif ?>
		<?php if ($mobile_phone): ?>
		<?=h(lang('Mobile'))?>: <?=h($mobile_phone)?><br>
		<?php endif ?>
		<?php if ($home_phone): ?>
		<?=h(lang('Home'))?>: <?=h($home_phone)?><br>
		<?php endif ?>
		<?php if ($business_fax): ?>
		<?=h(lang('Fax'))?>: <?=h($business_fax)?><br>
		<?php endif ?>
		<?php if ($timezone): ?>
		<?=h(lang('Timezone'))?>: <?=h($timezone)?><br>
		<?php endif ?>
	</div>
</div>
<?php if (defined('USER_MEMBER_ID') && USER_MEMBER_ID): ?>
<div class="membership mobile_width" style="margin-bottom: 1em; display: inline-block; vertical-align: top; width: auto;">
	<div class="heading"><?=h(lang('Membership'))?></div>
	<div class="data" style="margin-bottom: 2em">
		<table>
			<tr>
				<td><?=h(MEMBER_ID_LABEL)?>:</td>
				<td><?=h(USER_MEMBER_ID)?></td>
			</tr>
			<tr>
				<td><?=h(lang('Expiration Date'))?>:&nbsp;</td>
				<td>
					<?php if (USER_EXPIRATION_DATE == '0000-00-00'): ?>
					[<?=h(lang('None'))?>]
					<?php else: ?>
					<?=get_absolute_time(array(
						'timestamp' => strtotime(USER_EXPIRATION_DATE),
						
						'type' => 'date'))?>
					<?php if (pg_membership_ended(USER_EXPIRATION_DATE, date('Y-m-d'))): ?>
					(<?=h(lang('Ended'))?>)
					<?php endif ?>
					<?php endif ?>
				</td>
			</tr>
		</table>
	</div>
</div>
<?php endif ?>
<?php if (!empty($bought_access)): ?>
<div class="bought_access mobile_width" style="margin-bottom: 1em">
	<div class="heading"><?=h(lang('Purchased Access'))?></div>
	<div class="data" style="margin-bottom: 2em">
		<table>
			<?php foreach ($bought_access as $access): ?>
			<tr>
				<td><?=h($access['name'])?>:&nbsp;</td>
				<td><?=h(pg_order_access_bought_until($access))?></td>
			</tr>
			<?php endforeach ?>
		</table>
	</div>
</div>
<?php endif ?>
<?php if ($affiliate): ?>
<div class="affiliate">
	<div class="heading"><?=h(lang('Affiliate'))?></div>
	<div class="data" style="margin-bottom: 2em">
		<?php if ($affiliate_note !== ''): ?>
		<p><?=h($affiliate_note)?></p>
		<?php endif ?>
		<table>
			<tr>
				<td><?=h(lang('Affiliate Name'))?>:</td>
				<td><?=h($affiliate_name)?></td>
			</tr>
			<tr>
				<td><?=h(lang('Affiliate Code'))?>:</td>
				<td><?=h($affiliate_code)?></td>
			</tr>
			<?php if ($affiliate_url !== ''): ?>
			<tr>
				<td><?=h(lang('Affiliate Link'))?>:</td>
				<td><a href="<?=h($affiliate_url)?>" target="_blank"><?=h($affiliate_url)?></a></td>
			</tr>
			<?php endif ?>
			<tr>
				<td><?=h(lang('Commission Rate'))?>:&nbsp;</td>
				<td><?=h($affiliate_commission_rate)?>%</td>
			</tr>
			<tr>
				<td><?=h(lang('Pending Total'))?>:</td>
				<td><?=pg_format_money($affiliate_pending_total, BASE_CURRENCY_SYMBOL)?></td>
			</tr>
			<tr>
				<td><?=h(lang('Payable Total'))?>:</td>
				<td><?=pg_format_money($affiliate_payable_total, BASE_CURRENCY_SYMBOL)?></td>
			</tr>
			<tr>
				<td><?=h(lang('Paid Total'))?>:</td>
				<td><?=pg_format_money($affiliate_paid_total, BASE_CURRENCY_SYMBOL)?></td>
			</tr>
		</table>
		<?php if ($commissions): ?>
		<div class="commissions">
			<div class="heading"><?=h(lang('Commissions'))?></div>
			<div class="data" style="padding-left: 20px; margin-bottom: 2em">
				<table style="width: 100%">
					<tr>
						<th style="text-align: left"><?=h(lang('Reference Code'))?></th>
						<th style="text-align: left"><?=h(lang('Date & Time'))?></th>
						<th style="text-align: left"><?=h(lang('Status'))?></th>
						<th style="text-align: right"><?=h(lang('Amount'))?></th>
					</tr>
					<?php foreach($commissions as $commission): ?>
					<tr>
						<td><?=h($commission['reference_code'])?></td>
						<td>
							<?=get_relative_time(array(
								'timestamp' => $commission['created_timestamp']))?>
						</td>
						<td><?=h($commission['status_label'])?></td>
						<td style="text-align: right">
							<?=pg_format_money($commission['amount'], BASE_CURRENCY_SYMBOL)?>
						</td>
					</tr>
					<?php endforeach ?>
				</table>
			</div>
		</div>
		<?php endif ?>
	</div>
</div>
<?php endif ?>
<?php if (!empty($store_credit['shown'])): ?>
<div class="store_credit">
	<div class="heading" style="border: none; padding-bottom: .5em"><?=h(lang('Store credit'))?></div>
	<div class="data" style="margin-bottom: 2em">
		<p><?=h(lang('Balance'))?>: <strong><?=h($store_credit['balance_info'])?></strong></p>
		<?php if (!empty($store_credit['convert']['shown'])): ?>
		<form action="<?=h($store_credit['convert']['url'])?>" method="post">
			<?=$store_credit['convert']['token_field']?>
			<input type="hidden" name="send_to" value="<?=h($store_credit['convert']['send_to'])?>">
			<input type="number" name="points" aria-label="<?=h(lang('Points to convert'))?>" min="<?=(int) $store_credit['convert']['minimum']?>" max="<?=(int) $store_credit['convert']['points']?>" step="1" value="<?=(int) $store_credit['convert']['points']?>" size="8" required>
			<input type="submit" value="<?=h(lang('Convert to store credit'))?>" class="software_input_submit_small_secondary">
		</form>
		<p><?=h(lang(array('string' => 'All your points are worth {var:1}.', 'vars' => array(html_entity_decode($store_credit['convert']['value_info'], ENT_QUOTES, 'UTF-8')))))?></p>
		<?php endif ?>
		<?php if ($store_credit['cards']): ?>
		<div style="overflow-x: auto">
		<table style="width: 100%">
			<tr>
				<th style="text-align: left"><?=h(lang('Source'))?></th>
				<th style="text-align: right; padding-left: 1em; white-space: nowrap"><?=h(lang('Amount'))?></th>
				<th style="text-align: right; padding-left: 1em; white-space: nowrap"><?=h(lang('Balance'))?></th>
				<th style="text-align: left; padding-left: 1em"><?=h(lang('Last day'))?></th>
				<th style="text-align: left; padding-left: 1em"><?=h(lang('Status'))?></th>
				<th style="text-align: left; padding-left: 1em"><?=h(lang('Used for'))?></th>
			</tr>
			<?php foreach($store_credit['cards'] as $key => $card): ?>
			<tr class="row_<?=($key + 1) % 2?>">
				<td style="vertical-align: top">
					<?=h($card['kind_label'])?>
					<?php if ($card['reason'] !== ''): ?>
					<br><span style="font-size: .85em"><?=h($card['reason'])?></span>
					<?php endif ?>
				</td>
				<td style="vertical-align: top; text-align: right; padding-left: 1em; white-space: nowrap"><?=h($card['amount_info'])?></td>
				<td style="vertical-align: top; text-align: right; padding-left: 1em; white-space: nowrap"><?=h($card['balance_info'])?></td>
				<td style="vertical-align: top; padding-left: 1em"><?=($card['last_day_info'] !== '') ? h($card['last_day_info']) : h(lang('Never'))?></td>
				<td style="vertical-align: top; padding-left: 1em"><?=h($card['state_label'])?></td>
				<td style="vertical-align: top; padding-left: 1em">
					<?php foreach($card['uses'] as $use): ?>
					<?php if ($use['view_url']): ?><a href="<?=h($use['view_url'])?>"><?=h($use['order_number'])?></a><?php else: ?><?=h($use['order_number'])?><?php endif ?>
					(<?=h($use['date_info'])?>): <?=h($use['amount_info'])?><br>
					<?php endforeach ?>
				</td>
			</tr>
			<?php endforeach ?>
		</table>
		</div>
		<?php endif ?>
	</div>
</div>
<?php endif ?>
<?php if ($complete_orders or $canceled_orders or $incomplete_orders): ?>
<div class="order_history">
	<div class="heading" style="border: none; padding-bottom: .5em"><?=h(lang('Order History'))?></div>
	<div class="data" style="margin-bottom: 2em">
		<?php if ($complete_orders): ?>
		<div class="complete_orders">
			<div class="heading" style="margin-bottom: 7px"><?=h(lang('Complete Orders'))?></div>
			<div class="data" style="padding-left: 20px; margin-bottom: 15px">
				<table style="width: 100%">
					<tr>
						<th style="text-align: left"><?=h(lang('Order Number'))?></th>
						<th style="text-align: left"><?=h(lang('Date & Time'))?></th>
						<th style="text-align: right"><?=h(lang('Total'))?></th>
						<th style="text-align: left">&nbsp;</th>
					</tr>
					<?php foreach($complete_orders as $key => $order): ?>
					<tr class="row_<?=($key + 1) % 2?>">
						<td style="vertical-align: top"><?=h($order['order_number'])?></td>
						<td style="vertical-align: top">
							<?=get_relative_time(array(
								'timestamp' => $order['order_date']))?>
						</td>
						<td style="text-align: right; vertical-align: top">
							<?=$order['total_info']?>
						</td>
						<td style="text-align: center; vertical-align: top">
							<?php if ($order['view_url']): ?>
							<a href="<?=h($order['view_url'])?>" class="software_button_small_secondary" style="margin: 0 .5em .5em 0">
							<?=h(lang('View'))?>
							</a>
							<?php endif ?>
							<a href="<?=h($order['reorder_url'])?>" class="software_button_small_secondary" style="margin: 0 .5em .5em 0">
							<?=h(lang('Reorder'))?>
							</a>
						</td>
					</tr>
					<?php endforeach ?>
				</table>
			</div>
		</div>
		<?php endif ?>
		<?php if ($canceled_orders): ?>
		<div class="canceled_orders">
			<div class="heading" style="margin-bottom: 7px"><?=h(lang('Cancelled Orders'))?></div>
			<div class="data" style="padding-left: 20px; margin-bottom: 15px">
				<table style="width: 100%">
					<tr>
						<th style="text-align: left"><?=h(lang('Order Number'))?></th>
						<th style="text-align: left"><?=h(lang('Date & Time'))?></th>
						<th style="text-align: right"><?=h(lang('Total'))?></th>
						<th style="text-align: left">&nbsp;</th>
					</tr>
					<?php foreach($canceled_orders as $key => $order): ?>
					<tr class="row_<?=($key + 1) % 2?>">
						<td style="vertical-align: top"><?=h($order['order_number'])?></td>
						<td style="vertical-align: top">
							<?=get_relative_time(array(
								'timestamp' => $order['order_date']))?>
						</td>
						<td style="text-align: right; vertical-align: top">
							<?=$order['total_info']?>
						</td>
						<td style="text-align: center; vertical-align: top">
							<?php if ($order['view_url']): ?>
							<a href="<?=h($order['view_url'])?>" class="software_button_small_secondary" style="margin: 0 .5em .5em 0">
							<?=h(lang('View'))?>
							</a>
							<?php endif ?>
						</td>
					</tr>
					<?php endforeach ?>
				</table>
			</div>
		</div>
		<?php endif ?>
		<?php if ($incomplete_orders): ?>
		<div class="incomplete_orders">
			<div class="heading" style="margin-bottom: 7px"><?=h(lang('Incomplete Orders'))?></div>
			<div class="data" style="padding-left: 20px; margin-bottom: 15px">
				<table style="width: 100%">
					<tr>
						<th style="text-align: left"><?=h(lang('Reference Code'))?></th>
						<th style="text-align: left"><?=h(lang('Date & Time'))?></th>
						<th style="text-align: left">&nbsp;</th>
					</tr>
					<?php foreach($incomplete_orders as $key => $order): ?>
					<tr class="row_<?=($key + 1) % 2?>">
						<td style="vertical-align: top"><?=h($order['reference_code'])?></td>
						<td style="vertical-align: top">
							<?=get_relative_time(array(
								'timestamp' => $order['order_date']))?>
						</td>
						<td style="vertical-align: top">
							<?php if ($order['view_url']): ?>
							<a href="<?=h($order['view_url'])?>" class="software_button_small_secondary" style="margin: 0 .5em .5em 0">
							<?=h(lang('View'))?>
							</a>
							<?php endif ?>
							<?php if ($order['active']): ?>
							<span style="white-space: nowrap; background: none !important; background-color: none !important">
							<?php if ($order['order_url']): ?>
							<a href="<?=h($order['order_url'])?>" class="software_button_small_primary" style="margin: 0 .5em .5em 0">&nbsp;&nbsp;<?=h(lang('Order'))?>&nbsp;&nbsp;</a>
							<?php else: ?>
							<a href="#" class="software_button_small_secondary" style="margin: 0 .5em .5em 0">&nbsp;<?=h(lang('Active'))?>&nbsp;&nbsp;</a>
							<?php endif ?>
							</span>
							<?php else: ?>
							<a href="<?=h($order['retrieve_url'])?>" class="software_button_small_secondary" style="margin: 0 .5em .5em 0">
							<?=h(lang('Retrieve'))?>
							</a>
							<?php endif ?>
							<a href="<?=h($order['delete_url'])?>" class="software_button_small_secondary" style="margin: 0 .5em .5em 0" onclick="return confirm('<?=h(escape_javascript(lang('The order will be deleted.')))?>')">
							<?=h(lang('Delete'))?>
							</a>
						</td>
					</tr>
					<?php endforeach ?>
				</table>
			</div>
		</div>
		<?php endif ?>
	</div>
</div>
<?php endif ?>
<?php if ($address_book): ?>
<div class="address_book">
	<div class="heading">
		<?=h(lang('Address Book'))?>
		<?php if ($update_address_book_url): ?>
		<a href="<?=h($update_address_book_url)?>" class="software_button_tiny_secondary">
		<?=h(lang('Add Recipient'))?>
		</a>
		<?php endif ?>
	</div>
	<?php if ($recipients): ?>
	<table class="data" style="width: 100%">
		<tr>
			<th style="text-align: left"><?=h(lang('Ship to Name'))?></th>
			<th style="text-align: left"><?=h(lang('Full Name'))?></th>
			<th style="text-align: left"><?=h(lang('Delivery Address'))?></th>
			<th style="text-align: left">&nbsp;</th>
		</tr>
		<?php foreach($recipients as $key => $recipient): ?>
		<tr class="row_<?=($key + 1) % 2?>">
			<td style="vertical-align: top"><?=h($recipient['ship_to_name'])?></td>
			<td style="vertical-align: top">
				<?=h($recipient['salutation'])?>
				<?=h($recipient['first_name'])?>
				<?=h($recipient['last_name'])?>
			</td>
			<td style="vertical-align: top">
				<?php if ($recipient['company']): ?>
				<?=h($recipient['company'])?><br>
				<?php endif ?>
				<?=h($recipient['address_1'])?><br>
				<?php if ($recipient['address_2']): ?>
				<?=h($recipient['address_2'])?><br>
				<?php endif ?>
				<?=h($recipient['city'])?>,
				<?=h($recipient['state'])?>
				<?=h($recipient['zip_code'])?><br>
				<?=h($recipient['country'])?><br>
			</td>
			<td style="vertical-align: top; padding-top: 5px">
				<?php if ($recipient['update_url']): ?>
				<a href="<?=h($recipient['update_url'])?>" class="software_button_small_secondary" style="margin: 0 .5em .5em 0">
				<?=h(lang('Update'))?>
				</a>
				<?php endif ?>
				<a href="<?=h($recipient['remove_url'])?>" class="software_button_small_secondary" style="margin: 0 .5em .5em 0" onclick="return confirm('<?=h(escape_javascript(lang(array('string' => '{var:1} will be removed.', 'vars' => array($recipient['ship_to_name'])))))?>')">
				<?=h(lang('Remove'))?>
				</a>
			</td>
		</tr>
		<?php endforeach ?>
	</table>
	<?php endif ?>
</div>
<?php endif ?>
<?php if (!empty($privacy_request['shown'])): ?>
<div class="privacy_request" style="margin-top: 2em">
	<div class="heading">
		<?=h(lang('Your personal data'))?>
		<a href="<?=h($privacy_request['url'])?>" class="software_button_tiny_secondary">
		<?=h(lang('Make a request'))?>
		</a>
	</div>
	<div class="data" style="margin-bottom: 2em">
		<?=h(lang('Ask what personal data we keep about you, or to correct or erase it.'))?>
	</div>
</div>
<?php endif ?>
