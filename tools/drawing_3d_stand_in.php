<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A stand-in for the 3D drawing address of the Kodpen API, for a sandbox on
 * the developer's own machine: a small HTTPS server on 127.0.0.1 that
 * answers as the address does (tests/fixtures/drawing_3d/answers.json) and
 * draws with GD. Each thing of a recipe is a block in its colour with its
 * id, so the picture shows which recipe it was drawn from. In a loop the
 * blocks go up and down; it plays where this machine has ffmpeg, else an MP4
 * is its first bytes alone and a WebP its first picture.
 *
 * It makes its own certificate in the system's temporary folder and prints
 * the two lines for data/config.php that make the site ask it and trust that
 * certificate. Every other call of the vendor API gets a 404 from it.
 *
 * Usage:  php tools/drawing_3d_stand_in.php [--port=8443] [--slow=<seconds>]
 *             [--away | --off | --used | --site-used | --refuse]
 *             [--used-after=<drafts>]
 *
 *   --slow    seconds until a drawing is done (without it a draft takes 1,
 *             a final 3, a turn or a loop 12)
 *   --away    nobody draws
 *   --off     the licence has no 3D drawings
 *   --used    the licence's drawings of the day are used up
 *   --site-used  this site's share of them is
 *   --refuse  every recipe is refused
 *   --used-after  they are used up once it has drawn this many drafts
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

/**
 * A fresh stand-in.
 *
 * @param array $options slow, away, off, used, site-used, refuse, used-after
 * @return array
 */
function drawing_3d_stand_in_new(array $options = array())
{
	return array(
		'options'  => $options,
		'kept'     => json_decode((string) file_get_contents(dirname(__DIR__) . '/tests/fixtures/drawing_3d/answers.json')),
		'drawings' => array(),
		'used'     => array('draft' => 0, 'final' => 0, 'long' => 0),
	);
}

/**
 * One call's answer.
 *
 * @param array  $server drawing_3d_stand_in_new(), changed by the call
 * @param string $method
 * @param string $path   below /v1, with its query
 * @param array  $headers lower-case name => value
 * @param string $body
 * @param int    $now
 * @return array status, headers (list of lines), body, content_type
 */
function drawing_3d_stand_in_answer(array &$server, $method, $path, array $headers, $body, $now)
{
	$options = $server['options'];

	if (isset($options['used-after']) && ($server['used']['draft'] >= $options['used-after'])) {
		$options['used'] = true;
	}

	$json = function ($status, $data, array $more = array()) {
		return array('status' => $status, 'headers' => $more, 'body' => json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'content_type' => ($status < 400) ? 'application/json' : 'application/problem+json');
	};
	$kept = function ($name) use ($server, $json) {
		$answer = $server['kept']->answers->{$name};

		return $json($answer->status, $answer->body, isset($answer->retry_after) ? array('Retry-After: ' . $answer->retry_after) : array());
	};
	$parts = parse_url($path);
	$path = (string) ($parts['path'] ?? '');
	parse_str((string) ($parts['query'] ?? ''), $query);

	if ((strncmp($path, '/3d/', 4) !== 0) || !in_array($method, array('GET', 'POST'), true)) {
		return $json(404, array('title' => 'There is no such address.', 'status' => 404, 'code' => 'no_such_address'));
	}

	if (preg_match('/^Bearer [0-9A-HJKMNP-TV-Z]{16}$/D', (string) ($headers['authorization'] ?? '')) !== 1) {
		return $kept('no 3D drawings in the licence');
	}

	// The status and an order take the site's mark.
	$order = ($method === 'POST') && (substr($path, -7) !== '/delete');

	if ((($path === '/3d/status') || $order) && (preg_match('/^[0-9a-f]{32}$/D', (string) ($headers['x-pinegrap-install'] ?? '')) !== 1)) {
		return $kept('no site mark');
	}

	if ($path === '/3d/status') {
		if (!empty($options['off'])) {
			return $kept('status, not included');
		}

		$status = clone $server['kept']->answers->status->body;
		$status->available = empty($options['away']);
		$status->daily = array();

		foreach (array('draft' => 100, 'final' => 30, 'long' => 5) as $group => $most) {
			$share = (int) ceil($most / 2);
			$status->daily[$group] = array(
				'used'      => !empty($options['used']) ? $most : (!empty($options['site-used']) ? $share : $server['used'][$group]),
				'most'      => $most,
				'site_used' => !empty($options['site-used']) ? $share : min($share, $server['used'][$group]),
				'site_most' => $share,
			);
		}

		$status->resets_at = gmdate('Y-m-d\T00:00:00+00:00', $now + 86400);

		return $json(200, $status);
	}

	if (!empty($options['off'])) {
		return $kept('no 3D drawings in the licence');
	}

	if ($path === '/3d/catalogue') {
		$etag = '"stand-in-' . $server['kept']->catalogue->version . '"';

		return (($headers['if-none-match'] ?? '') === $etag)
			? array('status' => 304, 'headers' => array('ETag: ' . $etag), 'body' => '', 'content_type' => '')
			: $json(200, $server['kept']->catalogue, array('ETag: ' . $etag));
	}

	if (preg_match('~^/3d/(things|examples)/([a-z0-9-]+)\.webp$~D', $path, $match) === 1) {
		$thing = $server['kept']->catalogue->things->{$match[2]} ?? null;

		if (($match[1] === 'things') && ($thing === null)) {
			return $kept('no such picture');
		}

		// An example's picture has another name than the example.
		if (($match[1] === 'examples') && !in_array('/v1' . $path, array_column($server['kept']->catalogue->examples->list, 'picture'), true)) {
			return $kept('no such picture');
		}

		$scene = (object) array('stage' => (object) array('transparent' => true), 'items' => array((object) array('id' => $match[2], 'object' => $match[2])));

		return array('status' => 200, 'headers' => array(), 'body' => drawing_3d_stand_in_picture($server, $scene, 240, 240, 'webp')['bytes'], 'content_type' => 'image/webp');
	}

	if (preg_match('~^/3d/drawings/([a-z0-9-]{8,40})(?:/([A-Za-z0-9._-]+))?$~D', $path, $match) !== 1) {
		return $kept('no such drawing');
	}

	$id = $match[1];
	$part = $match[2] ?? '';
	$known = isset($server['drawings'][$id]);

	if (($method === 'POST') && ($part === 'delete')) {
		if (!$known) {
			return $kept('no such drawing');
		}

		$kind = $server['drawings'][$id]['order']->kind;
		$runs = ($server['drawings'][$id]['ended'] === null) && ($now < $server['drawings'][$id]['done']);
		unset($server['drawings'][$id]);

		return $json($runs ? 202 : 200, array('id' => $id, 'kind' => $kind, 'state' => $runs ? 'stopping' : 'gone'));
	}

	if ($method === 'POST') {
		if (strlen($body) > 60000) {
			return $kept('too large');
		}

		$order = json_decode($body);
		$kinds = $server['kept']->catalogue->kinds;

		if (!is_object($order) || !isset($order->kind, $order->scene) || !is_string($order->kind) || !isset($kinds->{$order->kind}) || !is_object($order->scene)
			|| array_diff(array_keys(get_object_vars($order)), array('kind', 'scene', 'change'), $kinds->{$order->kind})) {
			return $kept('a field nobody knows');
		}

		if ($known && ($server['drawings'][$id]['sent'] !== $body)) {
			return $kept('the id has other bytes');
		}

		if (!$known) {
			if (!empty($options['away'])) {
				return $kept('nobody draws');
			}

			if (!empty($options['used'])) {
				return $kept("today's drawings are used up");
			}

			if (!empty($options['site-used'])) {
				return $kept("this site's share is used up");
			}

			$group = in_array($order->kind, array('draft', 'final'), true) ? $order->kind : 'long';
			$takes = $options['slow'] ?? array('draft' => 1, 'final' => 3, 'long' => 12)[$group];
			$server['used'][$group]++;
			$server['drawings'][$id] = array('sent' => $body, 'order' => $order, 'from' => $now, 'done' => $now + (int) $takes, 'ended' => null, 'files' => array());
		}
	} elseif (!$known) {
		return $kept('no such drawing');
	}

	$drawing = &$server['drawings'][$id];

	if ($part !== '') {
		return isset($drawing['files'][$part])
			? array('status' => 200, 'headers' => array(), 'body' => $drawing['files'][$part]['bytes'], 'content_type' => $drawing['files'][$part]['type'])
			: $kept('no such drawing');
	}

	if (($drawing['ended'] === null) && ($now >= $drawing['done'])) {
		$drawing['ended'] = drawing_3d_stand_in_draw($server, $id);
	}

	if ($drawing['ended'] !== null) {
		return $json(200, $drawing['ended']);
	}

	$told = array('id' => $id, 'kind' => $drawing['order']->kind, 'state' => 'drawing');

	if (($drawing['order']->kind === 'loop') && ($now > $drawing['from'])) {
		$of = (int) round(($drawing['order']->seconds ?? 4) * ($drawing['order']->fps ?? 24));
		$told['step'] = array((int) floor($of * ($now - $drawing['from']) / max(1, $drawing['done'] - $drawing['from'])), $of);
	}

	if ($told['kind'] === 'turn') {
		$views = (int) ($drawing['order']->frames ?? 36);
		$told['step'] = array(min($views, 1 + (int) floor($views * ($now - $drawing['from']) / max(1, $drawing['done'] - $drawing['from']))), $views);
	}

	// The socket's loop asks again until the wait is over.
	return $json(202, $told) + array('until' => min($drawing['done'], $now + max(0, min(10, (int) ($query['wait'] ?? 0)))));
}

/**
 * The answer of a drawing that has ended, its files put beside it.
 *
 * @param array  $server
 * @param string $id
 * @return array
 */
function drawing_3d_stand_in_draw(array &$server, $id)
{
	$drawing = &$server['drawings'][$id];
	$order = $drawing['order'];
	$scene = json_decode((string) json_encode($order->scene));
	$told = array('id' => $id, 'kind' => $order->kind);
	$seconds = $drawing['done'] - $drawing['from'];

	foreach (get_object_vars($order->change ?? new stdClass()) as $name => $value) {
		if ($name !== 'items') {
			$scene->{$name} = $value;
			continue;
		}

		foreach ((array) ($scene->items ?? array()) as $n => $item) {
			$one = $item->id ?? '';

			if (property_exists($value, $one)) {
				$scene->items[$n] = ($value->{$one} === null) ? null : (object) (get_object_vars($value->{$one}) + get_object_vars($item));
			}
		}

		$scene->items = array_values(array_filter((array) ($scene->items ?? array())));
	}

	foreach ((array) ($scene->items ?? array()) as $n => $item) {
		if (!isset($item->shapes) && !isset($server['kept']->catalogue->things->{$item->object ?? ''})) {
			$reason = 'items[' . $n . '] "' . ($item->id ?? '') . '": the library has no "' . ($item->object ?? '') . '" (search the catalogue, or build it from "shapes")';
		}
	}

	if (!empty($server['options']['refuse'])) {
		$reason = 'items[0]: the stand-in refuses every recipe';
	}

	if (isset($reason)) {
		return $told + array('state' => 'refused', 'reason' => $reason, 'scene' => $scene, 'seconds' => 0);
	}

	$size = (isset($scene->size) && is_array($scene->size) && (count($scene->size) === 2)) ? $scene->size : array(1600, 840);
	$long = max(1, max($size));
	$side = max(160, min(($order->kind === 'loop') ? 1920 : 1024, (int) ($order->side ?? 512)));
	$scale = (($order->kind === 'draft') ? 960 : min(2400, $long)) / $long;
	$wide = ($order->kind === 'draft') || ($order->kind === 'final');
	$width = $wide ? max(16, (int) round($size[0] * $scale)) : $side;
	$height = $wide ? max(16, (int) round($size[1] * $scale)) : $side;

	// A loop has the recipe's shape, its sides even as a video's are.
	if ($order->kind === 'loop') {
		$width = 2 * (int) round($side * $size[0] / $long / 2);
		$height = 2 * (int) round($side * $size[1] / $long / 2);
	}

	$picture = drawing_3d_stand_in_picture($server, $scene, $width, $height, 'webp');
	$files = array();
	$add = function ($name, $what, $type, $bytes) use (&$drawing, &$files) {
		$drawing['files'][$name] = array('type' => $type, 'bytes' => $bytes);
		$files[] = array('name' => $name, 'what' => $what, 'type' => $type, 'bytes' => strlen($bytes), 'sha256' => hash('sha256', $bytes));
	};
	$look = min(1, 1024 / max($width, $height));
	$add('look.jpg', 'look', 'image/jpeg', drawing_3d_stand_in_picture($server, $scene, (int) round($width * $look), (int) round($height * $look), 'jpeg')['bytes']);
	$result = array('notes' => array(), 'scene' => $scene);

	if ($wide) {
		$add('picture.webp', 'picture', 'image/webp', $picture['bytes']);

		if ($order->kind === 'final') {
			$add('picture.png', 'original', 'image/png', drawing_3d_stand_in_picture($server, $scene, $width, $height, 'png')['bytes']);
		}

		$result += array('width' => $width, 'height' => $height, 'items' => (object) $picture['items'], 'free' => array('left' => 35, 'right' => 5, 'top' => 20, 'bottom' => 15), 'beside' => array('side' => 'left', 'ground' => $picture['ground'], 'ink' => '#1d1836'));
	} elseif ($order->kind === 'turn') {
		$frames = max(8, min(72, (int) ($order->frames ?? 36)));
		$columns = (int) ceil(sqrt($frames));
		$rows = (int) ceil($frames / $columns);
		$alone = clone $scene;
		$alone->items = array_values(array_filter((array) ($scene->items ?? array()), function ($item) use ($order) {
			return !isset($order->only) || (($item->id ?? null) === $order->only);
		}));
		$add('drawing-around.webp', 'turn', 'image/webp', drawing_3d_stand_in_picture($server, $alone, $side, $side, 'webp', array($frames, $columns, $rows))['bytes']);
		// An empty scene in the binary form of glTF.
		$chunk = str_pad('{"asset":{"version":"2.0"}}', 28);
		$add('drawing.glb', 'model', 'model/gltf-binary', 'glTF' . pack('VVVV', 2, 20 + strlen($chunk), strlen($chunk), 0x4E4F534A) . $chunk);
		$result['turn'] = array('picture' => 'drawing-around.webp', 'frames' => $frames, 'columns' => $columns, 'rows' => $rows, 'side' => $side);
	} else {
		$clear = !empty($order->clear);
		$lasts = (float) ($order->seconds ?? 4);

		$count = (int) round($lasts * ($order->fps ?? 24));
		$film = drawing_3d_stand_in_film($server, $scene, $width, $height, $count, $order->fps ?? 24, $clear);

		if ($clear) {
			$add('drawing-loop.webp', 'loop', 'image/webp', ($film !== '') ? $film : $picture['bytes']);
		} else {
			$add('drawing-loop.mp4', 'loop', 'video/mp4', ($film !== '') ? $film : pack('N', 16) . 'ftypisom' . pack('N', 0));
		}

		$add('drawing-still.webp', 'still', 'image/webp', $picture['bytes']);
		$result['loop'] = array('pictures' => (int) round($lasts * ($order->fps ?? 24)), 'seconds' => $lasts, 'width' => $width, 'height' => $height, 'clear' => $clear);
	}

	return $told + array('state' => 'done', 'result' => array('files' => $files) + $result, 'seconds' => $seconds);
}

/**
 * A loop's film, made by this machine's ffmpeg out of the pictures.
 *
 * @param array    $server
 * @param stdClass $scene
 * @param int      $width
 * @param int      $height
 * @param int      $count  pictures
 * @param int      $fps
 * @param bool     $clear  a moving WebP, else an MP4
 * @return string '' without ffmpeg, or unless the stand-in serves
 */
function drawing_3d_stand_in_film(array $server, $scene, $width, $height, $count, $fps, $clear)
{
	if (empty($server['options']['film'])) {
		return '';
	}

	$folder = sys_get_temp_dir() . '/pg_drawing_3d_film_' . bin2hex(random_bytes(4));
	mkdir($folder, 0700);

	for ($n = 0; $n < $count; $n++) {
		$lift = (int) round($height * 0.08 * sin(2 * M_PI * $n / $count));
		file_put_contents(sprintf('%s/%03d.png', $folder, $n), drawing_3d_stand_in_picture($server, $scene, $width, $height, 'png', null, $lift)['bytes']);
	}

	$file = $folder . ($clear ? '/film.webp' : '/film.mp4');
	exec('ffmpeg -v error -framerate ' . (int) $fps . ' -i ' . escapeshellarg($folder . '/%03d.png') . ($clear ? ' -c:v libwebp_anim -loop 0 ' : ' -c:v libx264 -pix_fmt yuv420p -movflags +faststart ') . escapeshellarg($file) . ' 2>&1');
	$bytes = is_file($file) ? (string) file_get_contents($file) : '';
	array_map('unlink', glob($folder . '/*'));
	rmdir($folder);

	return $bytes;
}

/**
 * A recipe as blocks: each item in its colour, with its id.
 *
 * @param array      $server
 * @param stdClass   $scene
 * @param int        $width  of one picture
 * @param int        $height
 * @param string     $type   webp, jpeg or png
 * @param array|null $turn   frames, columns, rows of a turning object
 * @param int        $lift   how many pixels the blocks are moved down
 * @return array bytes, ground, items (places in percent)
 */
function drawing_3d_stand_in_picture(array $server, $scene, $width, $height, $type, $turn = null, $lift = 0)
{
	list($frames, $columns, $rows) = $turn ?? array(1, 1, 1);
	$image = imagecreatetruecolor($width * $columns, $height * $rows);
	$stage = $scene->stage ?? '#cfc4f9';
	$clear = is_object($stage) || ($turn !== null);
	$ground = (is_string($stage) && preg_match('/^#[0-9a-f]{6}$/iD', $stage)) ? strtolower($stage) : '#cfc4f9';
	$color = function ($hex) use ($image) {
		$hex = preg_match('/^#[0-9a-f]{6}$/iD', (string) $hex) ? $hex : '#7740ff';

		return imagecolorallocate($image, hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2)));
	};
	imagealphablending($image, false);
	imagesavealpha($image, true);
	imagefill($image, 0, 0, ($clear && ($type !== 'jpeg')) ? imagecolorallocatealpha($image, 0, 0, 0, 127) : $color($ground));
	imagealphablending($image, true);
	$items = array_values((array) ($scene->items ?? array()));
	$left = (count($items) > 1) ? 35 : 20;
	$step = (95 - $left) / max(1, count($items));
	$places = array();

	for ($frame = 0; $frame < $frames; $frame++) {
		$x = ($frame % $columns) * $width;
		$y = (int) floor($frame / $columns) * $height + $lift;

		foreach ($items as $n => $item) {
			$thing = $server['kept']->catalogue->things->{$item->object ?? ''} ?? null;
			$fill = $item->colors->main ?? ($thing->places->main->color ?? '#7740ff');
			$from = $left + ($n * $step);
			$to = $from + ($step * 0.85);
			$name = (string) ($item->id ?? $n);
			imagefilledrectangle($image, $x + (int) ($width * $from / 100), $y + (int) ($height * 0.2), $x + (int) ($width * $to / 100), $y + (int) ($height * 0.85), $color($fill));
			imagestring($image, 5, $x + (int) ($width * $from / 100) + 4, $y + (int) ($height * 0.2) + 4, $name . (($turn !== null) ? ' ' . $frame : ''), $color('#1d1836'));
			$places[$name] = array('box' => array((int) round($from), 20, (int) round($to), 85), 'seen' => 100);

			if (!empty($item->blank)) {
				$places[$name]['write'] = array(array('middle' => array(round(($from + $to) / 2, 1), 52.5), 'width' => round($step * 0.6, 1), 'height' => 25, 'angle' => 0, 'ground' => $fill, 'ink' => '#1d1836'));
			}
		}
	}

	ob_start();
	call_user_func('image' . $type, $image);
	$bytes = (string) ob_get_clean();

	return array('bytes' => $bytes, 'ground' => $ground, 'items' => $places);
}

/**
 * A certificate for 127.0.0.1, made once for this user.
 *
 * @return array file (certificate and key, for the server), trust (the
 *               certificate alone, for the site)
 */
function drawing_3d_stand_in_certificate()
{
	$folder = sys_get_temp_dir() . '/pg_drawing_3d_stand_in';
	$file = $folder . '/server.pem';
	$trust = $folder . '/trust.pem';

	if (!is_dir($folder) && !mkdir($folder, 0700, true)) {
		fwrite(STDERR, "The folder for the certificate could not be made: $folder\n");
		exit(1);
	}

	$known = is_file($trust) ? openssl_x509_parse((string) file_get_contents($trust)) : false;

	if (is_file($file) && is_array($known) && ($known['validTo_time_t'] > (time() + 86400))) {
		return array($file, $trust);
	}

	$config = $folder . '/openssl.cnf';
	file_put_contents($config, "[req]\ndistinguished_name=name\n[name]\n[site]\nsubjectAltName=IP:127.0.0.1\nbasicConstraints=critical,CA:TRUE\n");
	$with = array('config' => $config, 'x509_extensions' => 'site', 'digest_alg' => 'sha256', 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA);
	$key = openssl_pkey_new($with);
	$request = $key ? openssl_csr_new(array('commonName' => '127.0.0.1'), $key, $with) : false;
	$certificate = $request ? openssl_csr_sign($request, null, $key, 30, $with, random_int(1, 1000000000)) : false;

	if (!$certificate || !openssl_x509_export($certificate, $public) || !openssl_pkey_export($key, $private, null, $with)) {
		fwrite(STDERR, "The certificate could not be made.\n");
		exit(1);
	}

	touch($file);
	chmod($file, 0600);
	file_put_contents($file, $public . $private);
	file_put_contents($trust, $public);

	return array($file, $trust);
}

/**
 * Serves until it is stopped, one call after another.
 *
 * @param int   $port
 * @param array $options
 * @return void
 */
function drawing_3d_stand_in_serve($port, array $options)
{
	list($file, $trust) = drawing_3d_stand_in_certificate();
	$context = stream_context_create(array('ssl' => array('local_cert' => $file)));
	$listener = stream_socket_server('ssl://127.0.0.1:' . $port, $number, $error, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);

	if (!$listener) {
		fwrite(STDERR, "Port $port cannot be used: $error\n");
		exit(1);
	}

	echo "The stand-in answers on https://127.0.0.1:$port/v1 . Put into data/config.php of the sandbox, above a closing ?>:\n\n";
	echo "define('PG_VENDOR_API_URL', 'https://127.0.0.1:$port/v1');\n";
	echo "define('CURL_CA_BUNDLE', " . var_export($trust, true) . ");\n\n";
	$server = drawing_3d_stand_in_new($options);

	while (true) {
		$client = @stream_socket_accept($listener, 3600);

		if (!$client) {
			continue;
		}

		stream_set_timeout($client, 10);
		$first = explode(' ', trim((string) fgets($client)));
		$headers = array();

		while ((($line = fgets($client)) !== false) && (trim($line) !== '')) {
			$pair = explode(':', $line, 2);
			$headers[strtolower(trim($pair[0]))] = trim($pair[1] ?? '');
		}

		$length = min(100000, (int) ($headers['content-length'] ?? 0));

		if (($length > 0) && (strcasecmp($headers['expect'] ?? '', '100-continue') === 0)) {
			fwrite($client, "HTTP/1.1 100 Continue\r\n\r\n");
		}

		$body = ($length > 0) ? (string) stream_get_contents($client, $length) : '';
		$path = (string) ($first[1] ?? '');
		$path = (strncmp($path, '/v1/', 4) === 0) ? substr($path, 3) : '/none';

		// The end of the wait is the first answer's: each later one counts anew.
		$until = null;

		do {
			$answer = drawing_3d_stand_in_answer($server, (string) $first[0], $path, $headers, $body, time());
			$until = $until ?? ($answer['until'] ?? 0);
			$again = isset($answer['until']) && ($until > time());

			if ($again) {
				usleep(200000);
			}
		} while ($again);

		// The key is in a header and is not printed.
		echo date('H:i:s') . ' ' . $first[0] . ' ' . $path . ' ' . $answer['status'] . "\n";
		$lines = array_merge(array('HTTP/1.1 ' . $answer['status'] . ' -', 'Content-Length: ' . strlen($answer['body']), 'Connection: close'), $answer['headers']);

		if ($answer['content_type'] !== '') {
			$lines[] = 'Content-Type: ' . $answer['content_type'];
		}

		fwrite($client, implode("\r\n", $lines) . "\r\n\r\n" . $answer['body']);
		fclose($client);
	}
}

if (isset($argv[0]) && (realpath($argv[0]) === __FILE__)) {
	$given = getopt('', array('port:', 'slow:', 'away', 'off', 'used', 'site-used', 'refuse', 'used-after:'));
	$options = array_fill_keys(array_intersect(array('away', 'off', 'used', 'site-used', 'refuse'), array_keys($given)), true);

	if (isset($given['slow'])) {
		$options['slow'] = max(0, (int) $given['slow']);
	}

	if (isset($given['used-after'])) {
		$options['used-after'] = max(0, (int) $given['used-after']);
	}

	$options['film'] = true;
	drawing_3d_stand_in_serve(max(1, min(65535, (int) ($given['port'] ?? 8443))), $options);
}
