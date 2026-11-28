<?php

/**
 * The connection to the database, and the settings it is opened with. Queries are
 * always run with mysqli's execute_query, which binds its values as parameters.
 *
 * The database sets itself up: the first request that finds it or its tables missing
 * creates them from db/schema.sql, so installing the site takes no commands.
 *
 * Author: Devon Webb
 * Created: 2026-11-28
 */

/** The settings in config.php, read once. */
function config(): array {
	static $config = null;

	if ($config === null) {
		$config = require __DIR__ . '/../../config.php';
	}

	return $config;
}

/** The connection to the game's database, opened on first use and shared after. */
function open_db(): mysqli {
	static $db = null;
	if ($db !== null) return $db;

	// A failed connection or query throws, and is never left to be checked by hand.
	mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

	$config = config();
	$connection = new mysqli($config['db_host'], $config['db_user'], $config['db_password']);
	$connection->set_charset('utf8mb4');

	select_database($connection, $config['db_name']);
	create_missing_tables($connection);

	// Kept only once it is ready, so a failed setup is tried again by the next call.
	$db = $connection;

	return $db;
}

/** Makes `$name` the connection's database, creating it if it does not exist. */
function select_database(mysqli $db, string $name): void {
	// A database's name cannot be bound as a parameter, so it is checked instead.
	if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) {
		throw new RuntimeException('db_name may only have letters, digits and underscores.');
	}

	try {
		$db->select_db($name);
	} catch (mysqli_sql_exception) {
		$db->query("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4");
		$db->select_db($name);
	}
}

/** Runs db/schema.sql if the database does not have the game's tables yet. */
function create_missing_tables(mysqli $db): void {
	// word_imports is the last table the schema creates, so finding it means all are
	// there.
	$hasTables = $db->query("SHOW TABLES LIKE 'word_imports'")->num_rows > 0;
	if ($hasTables) return;

	// The schema is several statements, each of whose results has to be read in turn.
	$db->multi_query(file_get_contents(__DIR__ . '/../../db/schema.sql'));
	while ($db->more_results()) {
		$db->next_result();
	}
}
