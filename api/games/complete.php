<?php

/**
 * POST api/games/complete.php?id=12: records how the player's game ended, once.
 *
 * Takes `{"won": true, "attempts": 3, "duration_seconds": 95}`. The score is never
 * taken from the client: it is worked out here from the attempts.
 *
 * Responds `{"game": {...}, "statistics": {...}}`, or:
 * - 422 if the result is not a possible one;
 * - 404 if the game does not exist, or is another player's;
 * - 409 if the game is no longer in progress, so it cannot be completed twice.
 *
 * Author: Devon Webb
 * Created: 2026-11-28
 */

require_once __DIR__ . '/../shared/bootstrap.php';
require_once __DIR__ . '/../shared/statistics.php';

/** How many guesses a game allows. */
const MAXIMUM_ATTEMPTS = 6;

/** What a win on the first attempt is worth; each attempt after halves it. */
const FIRST_ATTEMPT_SCORE = 1024;

/**
 * How far a claimed duration may run past the time the server measured, to allow for
 * the two clocks starting and stopping a moment apart.
 */
const DURATION_SLACK_SECONDS = 5;

/** The game id in the query string, ending the request if it is not a whole number. */
function read_game_id(): int {
	$id = $_GET['id'] ?? null;

	// Nine digits always fit the column, and no real game has more.
	if (!is_string($id) || !preg_match('/^[0-9]{1,9}$/', $id)) {
		send_error(422, 'invalid_game', 'The game id must be a whole number.');
	}

	return (int) $id;
}

/**
 * The result in the request's body, ending the request if it is not a possible one.
 * Returns `['won' => true, 'attempts' => 3, 'duration_seconds' => 95]`.
 */
function read_result(): array {
	$body = read_json_body();
	$won = $body['won'] ?? null;
	$attempts = $body['attempts'] ?? null;
	$duration = $body['duration_seconds'] ?? null;

	if (!is_bool($won)) {
		send_error(422, 'invalid_result', 'won must be true or false.');
	}

	if (!is_int($attempts) || $attempts < 1 || $attempts > MAXIMUM_ATTEMPTS) {
		send_error(422, 'invalid_result', 'attempts must be a whole number from 1 to 6.');
	}

	// A game is only lost once every attempt has been used.
	if (!$won && $attempts !== MAXIMUM_ATTEMPTS) {
		send_error(422, 'invalid_result', 'A lost game uses all 6 attempts.');
	}

	$maximum = config()['maximum_duration_seconds'];
	$isDuration = is_int($duration) || is_float($duration);

	if (!$isDuration || $duration < 0 || $duration > $maximum) {
		send_error(
			422,
			'invalid_result',
			"duration_seconds must be a number from 0 to $maximum."
		);
	}

	return [
		'won' => $won,
		'attempts' => $attempts,
		'duration_seconds' => (int) round($duration),
	];
}

/** The points for a game: 1024 for a win on the first attempt, halved for each after. */
function score_for(bool $won, int $attempts): int {
	if (!$won) return 0;

	return intdiv(FIRST_ATTEMPT_SCORE, 2 ** ($attempts - 1));
}

require_method('POST');
$userId = require_login();
$gameId = read_game_id();
$result = read_result();

$db = open_db();

// Looking for the game among the player's own makes another player's game
// indistinguishable from one that does not exist.
$game = $db
	->execute_query(
		'SELECT status, TIMESTAMPDIFF(SECOND, started_at, NOW()) AS elapsed_seconds
		FROM games
		WHERE game_id = ? AND user_id = ?',
		[$gameId, $userId]
	)
	->fetch_assoc();

if ($game === null) {
	send_error(404, 'game_not_found', 'That game does not exist.');
}

if ($game['status'] !== 'in_progress') {
	send_error(409, 'game_not_in_progress', 'That game has already ended.');
}

if ($result['duration_seconds'] > $game['elapsed_seconds'] + DURATION_SLACK_SECONDS) {
	send_error(
		422,
		'invalid_result',
		'duration_seconds is longer than the time since the game started.'
	);
}

$status = $result['won'] ? 'won' : 'lost';
$score = score_for($result['won'], $result['attempts']);

// The status is checked again in the update itself: of two requests completing the
// same game at once, only one can change the row.
$db->execute_query(
	"UPDATE games
	SET status = ?, attempts_used = ?, score = ?, duration_seconds = ?, completed_at = NOW()
	WHERE game_id = ? AND user_id = ? AND status = 'in_progress'",
	[$status, $result['attempts'], $score, $result['duration_seconds'], $gameId, $userId]
);

if ($db->affected_rows !== 1) {
	send_error(409, 'game_not_in_progress', 'That game has already ended.');
}

send_json([
	'game' => [
		'game_id' => $gameId,
		'status' => $status,
		'attempts_used' => $result['attempts'],
		'score' => $score,
		'duration_seconds' => $result['duration_seconds'],
	],
	'statistics' => find_player($db, $userId)['statistics'],
]);
