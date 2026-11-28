<?php

/**
 * The start of every API request. Each endpoint requires this file first: it loads the
 * shared functions, makes any failure a JSON error instead of a page of PHP output,
 * and starts the session.
 *
 * Author: Devon Webb
 * Created: 2026-11-28
 */

require_once __DIR__ . '/http.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/authentication.php';

/** Answers a failure nothing else caught with a 500 that gives nothing away. */
function handle_uncaught(Throwable $error): never {
	// Only where it happened is logged: a stack trace would include the arguments of
	// each call, and one of them may be a password.
	error_log(sprintf(
		'Wordle API: %s: %s in %s:%d',
		get_class($error),
		$error->getMessage(),
		$error->getFile(),
		$error->getLine()
	));

	send_error(500, 'server_error', 'Something went wrong on the server. Try again.');
}

/** Turns a PHP warning or notice into an exception, so it cannot corrupt the JSON. */
function throw_php_error(int $level, string $message, string $file, int $line): bool {
	// An error silenced with @ is one the code already handles.
	if (!(error_reporting() & $level)) return false;

	throw new ErrorException($message, 0, $level, $file, $line);
}

ini_set('display_errors', '0');
set_error_handler('throw_php_error');
set_exception_handler('handle_uncaught');

start_session();
