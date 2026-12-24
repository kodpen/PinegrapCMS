<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Continue with Google" inside an app's own browser
 * (includes/fn/signin_in_app.php): which user agents are an embedded browser
 * and which never are, when the page is shown instead of sending the visitor
 * to the provider, its link on, and where signin.php asks.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/signin_in_app.php');

const SIGNIN_IN_APP_TEST_IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148';
const SIGNIN_IN_APP_TEST_ANDROID = 'Mozilla/5.0 (Linux; Android 14; Pixel 7 Build/UQ1A.240205.004; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/121.0.6167.178 Mobile Safari/537.36';

// The same Android browser with the WebView mark taken out, as an app that
// sets its own user agent sends it: the app's own mark has to do.
function signin_in_app_test_android_unmarked()
{
	return str_replace('; wv)', ')', SIGNIN_IN_APP_TEST_ANDROID);
}

function test_signin_in_app_browsers_are_recognised()
{
	$iphone = SIGNIN_IN_APP_TEST_IPHONE;
	$android = signin_in_app_test_android_unmarked();

	foreach (array(
		'Instagram iPhone' => $iphone . ' Instagram 321.0.2.24.105 (iPhone15,3; iOS 17_4; tr_TR; tr; scale=3.00; 1290x2796; 571386374)',
		'Instagram Android' => $android . ' Instagram 320.0.0.42.101 Android (34/14; 420dpi; 1080x2205; Google/google; Pixel 7; panther; panther; tr_TR; 570000000)',
		'Threads iPhone' => $iphone . ' Barcelona 321.0.0.24.105 (iPhone15,3; iOS 17_4; tr_TR; tr; scale=3.00; 1290x2796; 571386374)',
		'Facebook iPhone' => $iphone . ' [FBAN/FBIOS;FBAV/455.0.0.44.106;FBBV/583218196;FBDV/iPhone15,3;FBMD/iPhone;FBSN/iOS;FBSV/17.4;FBSS/3;FBID/phone;FBLC/tr_TR;FBOP/5;FBRV/0]',
		'Facebook Android' => $android . ' [FB_IAB/FB4A;FBAV/448.0.0.37.106;]',
		'Messenger Android' => $android . ' [FB_IAB/Orca-Android;FBAV/446.0.0.12.109;]',
		'TikTok iPhone' => $iphone . ' musical_ly_34.1.0 JsSdk/2.0 NetType/WIFI Channel/App Store ByteLocale/tr Region/TR WKWebView/1 BytedanceWebview/d8a21c6',
		'TikTok Android' => $android . ' trill_330304 JsSdk/1.0 NetType/MOBILE Channel/googleplay AppName/trill ByteLocale/tr Region/TR BytedanceWebview/d8a21c6',
		'X iPhone' => $iphone . ' Twitter for iPhone/10.31',
		'X Android' => $android . ' TwitterAndroid',
		'LinkedIn iPhone' => $iphone . ' [LinkedInApp]/9.29.5462',
		'LinkedIn Android' => $android . ' [LinkedInApp]',
		'WhatsApp iPhone' => $iphone . ' WhatsApp/2.24.6.77',
		'WeChat iPhone' => $iphone . ' MicroMessenger/8.0.47(0x18002f2f) NetType/WIFI Language/en',
		'WeChat Android' => $android . ' MMWEBID/1234 MicroMessenger/8.0.47.2560(0x28002F35) WeChat/arm64 Weixin NetType/WIFI Language/zh_CN ABI/arm64',
		'Snapchat iPhone' => $iphone . ' Snapchat/12.80.0.33 (like Safari/8617.2.4.10.8, panda)',
		'Pinterest iPhone' => $iphone . ' [Pinterest/iOS]',
		'Telegram Android' => $android . ' Telegram-Android/10.9.1 (Google Pixel 7; Android 14; SDK 34; HIGH)',
		'Line iPhone' => $iphone . ' Safari Line/14.3.0',
		'KakaoTalk iPhone' => $iphone . ' KAKAOTALK 10.6.5',
		'Naver iPhone' => $iphone . ' NAVER(inapp; search; 2000; 12.3.4; 15PRO)',
		'Android WebView of any app' => SIGNIN_IN_APP_TEST_ANDROID,
		'Android WebView, reduced' => 'Mozilla/5.0 (Linux; Android 10; K; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/140.0.0.0 Mobile Safari/537.36',
	) as $label => $agent) {
		pg_assert_same(true, pg_signin_in_app_browser($agent), $label);
	}
}

function test_signin_in_app_ordinary_browsers_never_match()
{
	foreach (array(
		'Safari iPhone' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.4 Mobile/15E148 Safari/604.1',
		'Safari iPad' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.4 Safari/605.1.15',
		'Home-screen app iPhone' => SIGNIN_IN_APP_TEST_IPHONE,
		'Home-screen app Android' => 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Mobile Safari/537.36',
		'Chrome Windows' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36',
		'Chrome iPhone' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) CriOS/123.0.6312.52 Mobile/15E148 Safari/604.1',
		'Samsung Internet' => 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/24.0 Chrome/117.0.0.0 Mobile Safari/537.36',
		'Firefox Android' => 'Mozilla/5.0 (Android 14; Mobile; rv:124.0) Gecko/124.0 Firefox/124.0',
		'Firefox iPhone' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) FxiOS/124.0 Mobile/15E148 Safari/605.1.15',
		'Firefox Windows' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:124.0) Gecko/20100101 Firefox/124.0',
		'Edge Windows' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36 Edg/140.0.0.0',
		'Edge Android' => 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Mobile Safari/537.36 EdgA/140.0.0.0',
		'Edge iPhone' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 EdgiOS/122.0.2365.99 Mobile/15E148 Safari/605.1.15',
		'Opera Android' => 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/121.0.0.0 Mobile Safari/537.36 OPR/81.0.0.0',
		'WhatsApp link preview' => 'WhatsApp/2.23.20.0 A',
		'Nothing' => '',
	) as $label => $agent) {
		pg_assert_same(false, pg_signin_in_app_browser($agent), $label);
	}

	pg_assert_same(false, pg_signin_in_app_browser(null), 'no header');
	pg_assert_same(false, pg_signin_in_app_browser(array('x')), 'not a text');
}

function test_signin_in_app_page_is_for_google_only()
{
	$agent = SIGNIN_IN_APP_TEST_ANDROID;

	pg_assert_same(true, pg_signin_in_app_asks('google', $agent, false, false), 'Google');
	pg_assert_same(false, pg_signin_in_app_asks('microsoft', $agent, false, false), 'Microsoft documents no refusal');
	pg_assert_same(false, pg_signin_in_app_asks('apple', $agent, false, false), 'Apple documents no refusal');
	pg_assert_same(false, pg_signin_in_app_asks('google', $agent, false, true), 'the visitor goes on all the same');
	pg_assert_same(false, pg_signin_in_app_asks('google', $agent, true, false), 'a Connect goes on');
	pg_assert_same(false, pg_signin_in_app_asks('google', SIGNIN_IN_APP_TEST_IPHONE, false, false), 'a browser not recognised goes on');
}

function test_signin_in_app_anyway_link()
{
	pg_assert_same('/p/signin.php?provider=google&create=0&anyway=1&back=%2Flogin%3Fsend_to%3D%252Fcart',
		pg_signin_in_app_anyway_url('/p/signin.php?provider=google&create=0', '/login?send_to=%2Fcart'), 'with the page the button was on');
	pg_assert_same('/p/signin.php?provider=google&anyway=1',
		pg_signin_in_app_anyway_url('/p/signin.php?provider=google', ''), 'without one');
}

// Asked once the provider is known to be on, and before a state is planted
// and the visitor is sent away.
function test_signin_asks_before_the_visitor_is_sent_away()
{
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/signin.php');
	$at = strpos($code, 'pg_signin_in_app_asks(');

	pg_assert_true($at !== false, 'signin.php asks');
	pg_assert_true($at > strpos($code, 'if (!pg_signin_enabled($provider_key)) {'), 'after the provider is known to be on');
	pg_assert_true($at < strpos($code, 'pg_signin_start($provider_key'), 'before the start');
}
