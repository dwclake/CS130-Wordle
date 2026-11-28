<?php

/**
 * Who is making the request. Logging in stores the player's id in a PHP session, kept
 * on the server; the browser only ever holds the session's cookie.
 *
 * Author: Devon Webb
 * Created: 2026-11-28
 */

/** Starts the session, with a cookie that scripts and other sites cannot use. */
function start_session(): void {
	// Refuses a session id the server did not issue itself.
	ini_set('session.use_strict_mode', '1');

	session_name('wordle_session');
	session_set_cookie_params([
		'path' => '/',
		'httponly' => true,
		'samesite' => 'Lax',
		'secure' => !empty($_SERVER['HTTPS']),
	]);

	session_start();
}

/** The id of the logged-in player, or null for a guest. */
function current_user_id(): ?int {
	return $_SESSION['user_id'] ?? null;
}

/** The id of the logged-in player, ending the request with a 401 for a guest. */
function require_login(): int {
	$userId = current_user_id();

	if ($userId === null) {
		send_error(401, 'not_logged_in', 'You need to log in to do that.');
	}

	return $userId;
}

/** Makes this session the player's. */
function log_in(int $userId): void {
	// A new id, so one planted in the browser before logging in is worthless after.
	session_regenerate_id(true);

	$_SESSION['user_id'] = $userId;
}

/** Ends the session, on the server and in the browser. */
function log_out(): void {
	$_SESSION = [];

	$cookie = session_get_cookie_params();
	setcookie(session_name(), '', [
		'expires' => time() - 3600,
		'path' => $cookie['path'],
		'httponly' => $cookie['httponly'],
		'samesite' => $cookie['samesite'],
		'secure' => $cookie['secure'],
	]);

	session_destroy();
}

/** What is wrong with `$username` as a new account's name, or null if nothing is. */
function username_problem(mixed $username): ?string {
	if (!is_string($username) || !preg_match('/^[A-Za-z0-9_]{3,20}$/', $username)) {
		return 'A username is 3 to 20 letters, digits or underscores.';
	}

	return null;
}

/** What is wrong with `$password` as a new account's password, or null if nothing is. */
function password_problem(mixed $password): ?string {
	// bcrypt ignores everything past 72 bytes, so a longer password would mislead.
	if (!is_string($password) || strlen($password) < 8 || strlen($password) > 72) {
		return 'A password is 8 to 72 characters long.';
	}

	$hasEachKind =
		preg_match('/[a-z]/', $password) &&
		preg_match('/[A-Z]/', $password) &&
		preg_match('/[0-9]/', $password);

	if (!$hasEachKind) {
		return 'A password needs a lowercase letter, an uppercase letter and a digit.';
	}

	return null;
}
