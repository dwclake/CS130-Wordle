<?php

/**
 * Each player's cumulative statistics, added up from their rows in games. The game
 * page and the leaderboard both read them here, so the two always agree.
 *
 * Author: Devon Webb
 * Created: 2026-11-28
 */

/**
 * One row per player, whether or not they have played. Only completed games (won or
 * lost) count towards the completed total and the time; every game started counts as
 * played.
 */
const STATISTICS_QUERY = "
	SELECT
		users.user_id,
		users.username,
		COALESCE(SUM(games.score), 0) AS score,
		COUNT(games.game_id) AS games_played,
		COALESCE(SUM(games.status IN ('won', 'lost')), 0) AS completed_games,
		COALESCE(SUM(games.status = 'won'), 0) AS games_won,
		COALESCE(SUM(games.duration_seconds), 0) AS total_time_seconds
	FROM users
	LEFT JOIN games ON games.user_id = users.user_id
";

/** The columns the leaderboard may be sorted by, as the API names them. */
const LEADERBOARD_SORTS = [
	'username',
	'score',
	'games_played',
	'completed_games',
	'games_won',
	'total_time_seconds',
];

/** The statistics in a query's row, as the integers they are. */
function statistics_from_row(array $row): array {
	// MariaDB returns a SUM as a decimal, which mysqli hands over as a string.
	return [
		'score' => (int) $row['score'],
		'games_played' => (int) $row['games_played'],
		'completed_games' => (int) $row['completed_games'],
		'games_won' => (int) $row['games_won'],
		'total_time_seconds' => (int) $row['total_time_seconds'],
	];
}

/** One player's name and statistics, or null if there is no such player. */
function find_player(mysqli $db, int $userId): ?array {
	$query = STATISTICS_QUERY . ' WHERE users.user_id = ? GROUP BY users.user_id';
	$row = $db->execute_query($query, [$userId])->fetch_assoc();
	if ($row === null) return null;

	return [
		'user' => ['user_id' => (int) $row['user_id'], 'username' => $row['username']],
		'statistics' => statistics_from_row($row),
	];
}

/**
 * Every player's name and statistics, in leaderboard order. `$sort` must be one of
 * LEADERBOARD_SORTS and `$direction` 'asc' or 'desc': both go into the query as they
 * are, since a column name cannot be bound as a parameter.
 */
function leaderboard_rows(mysqli $db, string $sort, string $direction): array {
	$isValid =
		in_array($sort, LEADERBOARD_SORTS, true) &&
		in_array($direction, ['asc', 'desc'], true);

	if (!$isValid) {
		throw new InvalidArgumentException('Unknown leaderboard sort or direction.');
	}

	// The tie-breakers make the order the same every time, whatever the sort.
	$query = STATISTICS_QUERY . "
		GROUP BY users.user_id
		ORDER BY
			$sort $direction,
			completed_games DESC,
			total_time_seconds ASC,
			username ASC
	";

	$rows = [];
	foreach ($db->query($query) as $row) {
		$rows[] = ['username' => $row['username']] + statistics_from_row($row);
	}

	return $rows;
}
