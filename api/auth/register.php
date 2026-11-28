<?php

/**
 * POST api/auth/register.php: creates an account, and logs it in.
 *
 * Takes `{"username", "password"}`. Responds 201 with `{"user": {"user_id",
 * "username"}}`, a 422 if either is not acceptable, or a 409 if the name is taken.
 *
 * Author: Devon Webb
 * Created: 2026-11-28
 */

require_once __DIR__ . '/../shared/bootstrap.php';

/** MariaDB's error number for a row that breaks a unique constraint. */
const DUPLICATE_ENTRY = 1062;

require_method('POST');

$body = read_json_body();
$username = $body['username'] ?? null;
$password = $body['password'] ?? null;

$problem = username_problem($username) ?? password_problem($password);
if ($problem !== null) send_error(422, 'invalid_account', $problem);

$db = open_db();

// The unique constraint decides whether the name is free, so two people registering
// the same name at once cannot both succeed.
try {
	$db->execute_query(
		'INSERT INTO users (username, password_hash) VALUES (?, ?)',
		[$username, password_hash($password, PASSWORD_DEFAULT)]
	);
} catch (mysqli_sql_exception $error) {
	if ($error->getCode() !== DUPLICATE_ENTRY) throw $error;

	send_error(409, 'username_taken', 'That username is already taken.');
}

$userId = $db->insert_id;
log_in($userId);

send_json(['user' => ['user_id' => $userId, 'username' => $username]], 201);
