<?php

/**
 * The word lists: importing them from the files named in config.php into the words
 * table, and handing them to the game from there. Nothing here knows any words itself,
 * so the lists are replaced by pointing the settings at other files.
 *
 * The import runs by itself. Each request for the words compares a fingerprint of the
 * configured files with the one stored at the last import, and imports again only when
 * they differ: the first time, or after a file or a setting has changed.
 *
 * A game needs two lists, the answers a target is picked from and the words allowed
 * as guesses. With only an answers file set, every word in it is both.
 *
 * Author: Devon Webb
 * Created: 2026-11-28
 */

/** Thrown when the word lists cannot be served; its message is safe to show a player. */
class WordListException extends RuntimeException {}

/** The folder that paths in config.php are relative to: the project's own. */
const PROJECT_ROOT = __DIR__ . '/../..';

/** The name of the database lock that keeps two requests from importing at once. */
const IMPORT_LOCK = 'wordle_word_import';

/** How long a request waits for another's import to finish before giving up. */
const IMPORT_LOCK_SECONDS = 15;

/**
 * The list files set in config.php, as absolute paths:
 * `['answers' => '/…/answers.csv', 'allowed' => '/…/allowed.csv']`, where allowed is
 * null if a single list is used for both.
 */
function word_file_paths(): array {
	$config = config();
	$answersFile = $config['answers_file'] ?? null;
	$allowedFile = $config['allowed_file'] ?? null;

	if (!is_string($answersFile) || $answersFile === '') {
		throw new WordListException('No word list has been set up.');
	}

	$hasAllowedFile = is_string($allowedFile) && $allowedFile !== '';

	return [
		'answers' => resolve_word_path($answersFile),
		'allowed' => $hasAllowedFile ? resolve_word_path($allowedFile) : null,
	];
}

/** `$path` as written in config.php, made absolute if it is not already. */
function resolve_word_path(string $path): string {
	// Absolute on macOS and Linux (/lists/words.csv) or on Windows (C:\lists\words.csv).
	$isAbsolute = preg_match('#^(/|[A-Za-z]:[\\\\/])#', $path) === 1;
	if ($isAbsolute) return $path;

	return PROJECT_ROOT . '/' . $path;
}

/** The contents of a list file, ending in a WordListException if it cannot be read. */
function read_word_file(string $path): string {
	$contents = @file_get_contents($path);

	if ($contents === false) {
		// The path goes to the server's log, not to the player.
		error_log("Wordle API: unable to read the word list at $path");

		throw new WordListException('A word list file is missing or cannot be read.');
	}

	return $contents;
}

/**
 * The words in a list file's contents.
 *
 * An entry is a line, or a field of a comma-separated line. Entries are lowercased;
 * those that are not exactly five letters are left out, and repeats are dropped.
 */
function parse_words(string $contents): array {
	$words = [];

	foreach (preg_split('/[\r\n,]+/', $contents) as $entry) {
		// Spreadsheets wrap fields in quotes, and may start a file with a byte order mark.
		$word = strtolower(trim($entry, " \t\"'\u{FEFF}"));
		if (!preg_match('/^[a-z]{5}$/', $word)) continue;

		// A key can only be set once, which is what drops the repeats.
		$words[$word] = true;
	}

	return array_keys($words);
}

/**
 * Brings the words table up to date with the configured files, importing them if they
 * have changed since the last import. Does nothing, quickly, when they have not.
 */
function sync_words(mysqli $db): void {
	$paths = word_file_paths();
	$answersContents = read_word_file($paths['answers']);
	$allowedContents = $paths['allowed'] === null ? null : read_word_file($paths['allowed']);

	// Covers the settings as well as the files: swapping two unchanged files, or
	// dropping the allowed list, changes the fingerprint too.
	$fingerprint = hash('sha256', json_encode([
		$paths,
		hash('sha256', $answersContents),
		$allowedContents === null ? null : hash('sha256', $allowedContents),
	]));

	if (stored_fingerprint($db) === $fingerprint) return;

	$answers = parse_words($answersContents);
	$allowed = $allowedContents === null ? [] : parse_words($allowedContents);

	if (count($answers) === 0) {
		throw new WordListException('The word list has no valid five-letter words.');
	}

	// One import at a time. A request that waited for another's import finds, on
	// checking again, that there is nothing left for it to do.
	$isLocked = $db
		->execute_query('SELECT GET_LOCK(?, ?)', [IMPORT_LOCK, IMPORT_LOCK_SECONDS])
		->fetch_row()[0];

	if (!$isLocked) {
		throw new WordListException('The word list is being updated. Try again shortly.');
	}

	try {
		if (stored_fingerprint($db) !== $fingerprint) {
			import_words($db, $answers, $allowed, $fingerprint);
		}
	} finally {
		$db->execute_query('SELECT RELEASE_LOCK(?)', [IMPORT_LOCK]);
	}
}

/** The fingerprint stored by the last import, or null if there has not been one. */
function stored_fingerprint(mysqli $db): ?string {
	$row = $db->query('SELECT fingerprint FROM word_imports')->fetch_row();

	return $row[0] ?? null;
}

/**
 * Replaces the stored lists with `$answers` and `$allowed`, both of clean five-letter
 * words, and records `$fingerprint` as what they came from. Every answer is also
 * allowed, whether or not `$allowed` has it, so a target can always be guessed.
 */
function import_words(mysqli $db, array $answers, array $allowed, string $fingerprint): void {
	// Later keys win, so a word in both lists is stored as an answer.
	$isAnswer = array_fill_keys($allowed, 0);
	foreach ($answers as $word) {
		$isAnswer[$word] = 1;
	}

	// One transaction: if any part fails, the lists stay as they were.
	$db->begin_transaction();

	try {
		$db->query('DELETE FROM words');

		foreach (array_chunk($isAnswer, 1000, true) as $chunk) {
			$placeholders = implode(', ', array_fill(0, count($chunk), '(?, ?)'));

			$values = [];
			foreach ($chunk as $word => $flag) {
				array_push($values, $word, $flag);
			}

			$db->execute_query(
				"INSERT INTO words (word, is_answer) VALUES $placeholders",
				$values
			);
		}

		$db->execute_query(
			'REPLACE INTO word_imports (import_id, fingerprint) VALUES (1, ?)',
			[$fingerprint]
		);

		$db->commit();
	} catch (Throwable $error) {
		$db->rollback();

		throw $error;
	}
}

/** The stored lists, as `['answers' => [...], 'allowed' => [...]]`, each in order. */
function fetch_word_lists(mysqli $db): array {
	$answers = [];
	$allowed = [];

	foreach ($db->query('SELECT word, is_answer FROM words ORDER BY word') as $row) {
		$allowed[] = $row['word'];

		if ($row['is_answer']) {
			$answers[] = $row['word'];
		}
	}

	return ['answers' => $answers, 'allowed' => $allowed];
}
