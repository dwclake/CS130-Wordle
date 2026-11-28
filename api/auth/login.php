<?php

/**
 * POST api/auth/login.php: logs a player in.
 *
 * Takes `{"username", "password"}`. Responds `{"user": {"user_id", "username"}}`, or
 * a 401 that does not say which of the two was wrong.
 *
 * Author: Devon Webb
 * Created: 2026-11-28
 */

require_once __DIR__ . '/../shared/bootstrap.php';

require_method('POST');

$body = read_json_body();
$username = $body['username'] ?? null;
$password = $body['password'] ?? null;

if (!is_string($username) || !is_string($password)) {
	send_error(422, 'invalid_login', 'Enter a username and a password.');
}

$user = open_db()
	->execute_query(
		'SELECT user_id, username, password_hash FROM users WHERE username = ?',
		[$username]
	)
	->fetch_assoc();

if ($user === null) {
	// Hashing takes as long as checking would, so the time the answer takes does not
	// show whether the username exists.
	password_hash($password, PASSWORD_DEFAULT);
	$isCorrect = false;
} else {
	$isCorrect = password_verify($password, $user['password_hash']);
}

if (!$isCorrect) {
	send_error(401, 'invalid_login', 'The username or password is incorrect.');
}

log_in((int) $user['user_id']);

send_json([
	'user' => ['user_id' => (int) $user['user_id'], 'username' => $user['username']],
]);
