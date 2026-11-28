<?php

/**
 * GET api/leaderboard.php?sort=score&direction=desc: every player's statistics.
 *
 * `sort` is one of username, score, games_played, completed_games, games_won or
 * total_time_seconds, and `direction` is asc or desc; anything else is a 422. Left
 * out, they default to the highest score first.
 *
 * Responds `{"sort", "direction", "rows": [{"username", ...statistics}]}`.
 *
 * Author: Devon Webb
 * Created: 2026-11-28
 */

require_once __DIR__ . '/shared/bootstrap.php';
require_once __DIR__ . '/shared/statistics.php';

require_method('GET');

$sort = $_GET['sort'] ?? 'score';
$direction = $_GET['direction'] ?? 'desc';

if (!in_array($sort, LEADERBOARD_SORTS, true)) {
	send_error(422, 'invalid_sort', 'The leaderboard cannot be sorted by that column.');
}

if (!in_array($direction, ['asc', 'desc'], true)) {
	send_error(422, 'invalid_direction', 'The direction must be asc or desc.');
}

send_json([
	'sort' => $sort,
	'direction' => $direction,
	'rows' => leaderboard_rows(open_db(), $sort, $direction),
]);
