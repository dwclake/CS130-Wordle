<?php

/**
 * POST api/games/start.php: records that the player has started a game.
 *
 * Responds 201 with `{"game_id"}`, which the client sends back when the game ends.
 * A game the player left unfinished becomes abandoned, so they only ever have one in
 * progress.
 *
 * Author: Devon Webb
 * Created: 2026-11-28
 */

require_once __DIR__ . '/../shared/bootstrap.php';

require_method('POST');
$userId = require_login();

$db = open_db();

// Together or not at all: an old game is never abandoned without a new one started.
$db->begin_transaction();

try {
	$db->execute_query(
		"UPDATE games SET status = 'abandoned' WHERE user_id = ? AND status = 'in_progress'",
		[$userId]
	);
	$db->execute_query('INSERT INTO games (user_id) VALUES (?)', [$userId]);
	$gameId = $db->insert_id;

	$db->commit();
} catch (Throwable $error) {
	$db->rollback();

	throw $error;
}

send_json(['game_id' => $gameId], 201);
