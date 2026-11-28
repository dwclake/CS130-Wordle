/*
 * The tables behind the game: accounts, the games they play, and the word lists.
 * Statistics are never stored; they are added up from the rows in games, so a
 * player's history and totals cannot disagree.
 *
 * Run by api/shared/db.php the first time the site is used, when it finds the tables
 * missing; it can also be imported by hand into an existing database.
 *
 * Author: Devon Webb
 * Created: 2026-11-28
 */

/* The collation ignores case, so "Devon" and "devon" are the same username. */
CREATE TABLE IF NOT EXISTS users (
	user_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
	username VARCHAR(20) NOT NULL,
	password_hash VARCHAR(255) NOT NULL,
	created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

	PRIMARY KEY (user_id),
	CONSTRAINT users_username_unique UNIQUE (username)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

/*
 * One row per game started. A game leaves in_progress exactly once: to won or lost
 * when it is completed, or to abandoned when its player starts another.
 */
CREATE TABLE IF NOT EXISTS games (
	game_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
	user_id INT UNSIGNED NOT NULL,
	started_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
	completed_at TIMESTAMP NULL DEFAULT NULL,
	status ENUM('in_progress', 'won', 'lost', 'abandoned') NOT NULL DEFAULT 'in_progress',
	attempts_used TINYINT UNSIGNED NULL DEFAULT NULL,
	score SMALLINT UNSIGNED NOT NULL DEFAULT 0,
	duration_seconds INT UNSIGNED NULL DEFAULT NULL,

	PRIMARY KEY (game_id),
	INDEX games_user_status (user_id, status),
	CONSTRAINT games_user FOREIGN KEY (user_id) REFERENCES users (user_id)
		ON DELETE CASCADE,

	CONSTRAINT games_attempts_range
		CHECK (attempts_used IS NULL OR attempts_used BETWEEN 1 AND 6),
	CONSTRAINT games_score_values
		CHECK (score IN (0, 32, 64, 128, 256, 512, 1024)),

	/* Only a won game scores, and a lost one used all six attempts. */
	CONSTRAINT games_score_needs_win
		CHECK (status = 'won' OR score = 0),
	CONSTRAINT games_loss_uses_six
		CHECK (status <> 'lost' OR attempts_used = 6),

	/* A completed game has its result filled in; any other game has none. */
	CONSTRAINT games_result_when_completed
		CHECK (
			(status IN ('won', 'lost')) = (
				completed_at IS NOT NULL
				AND attempts_used IS NOT NULL
				AND duration_seconds IS NOT NULL
			)
		)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

/*
 * Every word that may be guessed; is_answer marks the ones a game may pick as its
 * target. The binary collation makes the check reject capitals.
 */
CREATE TABLE IF NOT EXISTS words (
	word CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
	is_answer BOOLEAN NOT NULL DEFAULT FALSE,

	PRIMARY KEY (word),
	CONSTRAINT words_five_letters CHECK (word REGEXP '^[a-z]{5}$')
) ENGINE = InnoDB;

/*
 * Which files the words table was last filled from: a single row, holding a
 * fingerprint of the list files named in config.php. When the files or the settings
 * change, the fingerprint no longer matches and the words are imported again.
 */
CREATE TABLE IF NOT EXISTS word_imports (
	import_id TINYINT UNSIGNED NOT NULL DEFAULT 1,
	fingerprint CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
	imported_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

	PRIMARY KEY (import_id),
	CONSTRAINT word_imports_single_row CHECK (import_id = 1)
) ENGINE = InnoDB;
