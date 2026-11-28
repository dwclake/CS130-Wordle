<?php

/**
 * Reading requests and sending responses. Every endpoint answers in JSON, and every
 * error has the same shape, so the client can handle them all in one place.
 *
 * Author: Devon Webb
 * Created: 2026-11-28
 */

/** Sends `$data` as the JSON response, and ends the request. */
function send_json(mixed $data, int $status = 200): never {
	http_response_code($status);
	header('Content-Type: application/json; charset=utf-8');
	// Statistics and the leaderboard change with every game, so nothing is reused.
	header('Cache-Control: no-store');

	echo json_encode($data);
	exit;
}

/** Sends a response with no body, and ends the request. */
function send_nothing(): never {
	http_response_code(204);
	exit;
}

/**
 * Sends an error, and ends the request. `$code` is a fixed name the client can test
 * for; `$message` is the sentence shown to the player.
 */
function send_error(int $status, string $code, string $message): never {
	send_json(['error' => ['code' => $code, 'message' => $message]], $status);
}

/** Ends the request with a 405 unless it was made with `$method`. */
function require_method(string $method): void {
	if ($_SERVER['REQUEST_METHOD'] === $method) return;

	header("Allow: $method");
	send_error(405, 'method_not_allowed', "This endpoint only accepts $method.");
}

/** The request's body as an array, ending the request if it is not a JSON object. */
function read_json_body(): array {
	$body = json_decode(file_get_contents('php://input'), true);

	if (!is_array($body) || array_is_list($body)) {
		send_error(400, 'malformed_request', 'The request body must be a JSON object.');
	}

	return $body;
}
