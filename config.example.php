<?php

/**
 * The settings the server needs: how to reach the database, which word lists to play
 * with, and the limits it enforces. Copy this file to config.php and fill in your own
 * values; config.php is never committed, so the database password stays out of the
 * repository.
 *
 * Author: Devon Webb
 * Created: 2026-11-28
 */

return [
	// XAMPP's defaults: the root user, with no password.
	'db_host' => 'localhost',
	'db_user' => 'root',
	'db_password' => '',
	'db_name' => 'wordle',

	// The word lists: text or CSV files of five-letter words, one to a line or separated
	// by commas. A path is absolute, or relative to this folder.
	//
	// answers_file is the list a game's target is picked from. allowed_file is the list
	// of words accepted as guesses; set it to null to use a single list for both.
	'answers_file' => 'db/words/answers.csv',
	'allowed_file' => 'db/words/allowed.csv',

	// The longest a single game may claim to have lasted.
	'maximum_duration_seconds' => 3600,
];
