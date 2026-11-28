<?php

/**
 * GET api/words.php: the word lists the game is played with, from the words table.
 * The table is first brought up to date with the list files named in config.php.
 *
 * Responds `{"answers": [...], "allowed": [...]}`: a target is picked from answers,
 * and a guess must be in allowed, which includes every answer. Responds 503 if the
 * files are missing, or have no five-letter words in them.
 *
 * Author: Devon Webb
 * Created: 2026-11-28
 */

require_once __DIR__ . '/shared/bootstrap.php';
require_once __DIR__ . '/shared/words.php';

require_method('GET');

$db = open_db();

try {
	sync_words($db);
} catch (WordListException $error) {
	send_error(503, 'words_unavailable', $error->getMessage());
}

send_json(fetch_word_lists($db));
