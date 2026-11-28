<?php

/**
 * GET api/me.php: the logged-in player and their cumulative statistics.
 *
 * Responds `{"user": {"user_id", "username"}, "statistics": {...}}`, or a 401 for a
 * guest. The pages use it to show who is logged in.
 *
 * Author: Devon Webb
 * Created: 2026-11-28
 */

require_once __DIR__ . '/shared/bootstrap.php';
require_once __DIR__ . '/shared/statistics.php';

require_method('GET');
$userId = require_login();

$player = find_player(open_db(), $userId);

// The account was deleted while its session was still open.
if ($player === null) {
	log_out();
	send_error(401, 'not_logged_in', 'You need to log in to do that.');
}

send_json($player);
