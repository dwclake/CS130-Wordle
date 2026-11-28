# Wordle

A Wordle website for CSCI 130. The game runs in the browser; the PHP server supplies
the word lists and stores accounts, games and statistics in MariaDB. (**Currently only holds backend information**)

## Backend

`backend.md` go into detail about the API, what it expects, and what it provides.

### Setup

Needs XAMPP (Apache, PHP 8.2 or later, MariaDB), with this folder inside `htdocs`.

1. Start Apache and MySQL from the XAMPP control panel.
2. In `config.php`, set the database user and password if yours differ from XAMPP's
   defaults.
3. Open the site.

There is nothing to run. The first request creates the database and its tables from
`db/schema.sql`, and the first request for the words imports the word lists.

### Settings

`config.php` returns an array of settings. It cannot be requested from a browser.

| Setting                    | Meaning                                              | Default                |
| -------------------------- | ---------------------------------------------------- | ---------------------- |
| `db_host`                  | Where MariaDB is running                             | `localhost`            |
| `db_user`                  | The database user                                    | `root`                 |
| `db_password`              | That user's password                                 | empty                  |
| `db_name`                  | The database, created if it does not exist           | `wordle`               |
| `answers_file`             | The list a game's target is picked from              | `db/words/answers.csv` |
| `allowed_file`             | The list of accepted guesses, or `null` for one list | `db/words/allowed.csv` |
| `maximum_duration_seconds` | The longest a game may claim to have lasted          | `3600`                 |

## Word lists

Word lists are imported from the two files named in
`config.php` into the `words` table, and the browser fetches them from `api/words.php`.

To play with other lists, point `answers_file` and `allowed_file` at them. A path is
absolute, or relative to this folder. For a single list, used for answers and guesses
alike, set `allowed_file` to `null`.

A list is a text or CSV file of words, one to a line or separated by commas. On import,
words are lowercased, entries that are not exactly five letters are left out, and
repeats are dropped. Every answer is also allowed as a guess.

The import is automatic. The server keeps a fingerprint of the configured files, and
imports again whenever a file's contents or either setting has changed. If a file is
missing or has no valid words, `api/words.php` responds 503 and the stored lists are
left as they were.

The lists in `db/words` are Wordle's original ones, 2,315 answers and 12,972 allowed
guesses, from [seanpatlan/wordle-words](https://github.com/seanpatlan/wordle-words).

## Database

Created by `db/schema.sql`, which the server runs when it finds the tables missing. It
can also be imported by hand, in phpMyAdmin.

| Table          | Columns                                                                                                                       |
| -------------- | ----------------------------------------------------------------------------------------------------------------------------- |
| `users`        | `user_id` (key), `username` (unique, ignoring case), `password_hash`, `created_at`                                            |
| `games`        | `game_id` (key), `user_id` (to `users`), `started_at`, `completed_at`, `status`, `attempts_used`, `score`, `duration_seconds` |
| `words`        | `word` (key), `is_answer`                                                                                                     |
| `word_imports` | `import_id` (key, always 1), `fingerprint`, `imported_at`: which files `words` was last filled from                           |

A game's `status` is `in_progress`, `won`, `lost` or `abandoned`. It leaves
`in_progress` once: to `won` or `lost` when completed, or to `abandoned` when its player
starts another. Check constraints keep a row consistent, so that only a won game has a
score and only a completed one has a result.

Statistics are not stored. They are added up from `games` whenever they are asked for:

| Statistic            | Meaning                                     |
| -------------------- | ------------------------------------------- |
| `score`              | The sum of the points from every game       |
| `games_played`       | Every game started, finished or not         |
| `completed_games`    | Games that were won or lost                 |
| `games_won`          | Games that were won                         |
| `total_time_seconds` | The sum of the durations of completed games |

## API

Every endpoint is under `api/`, takes and returns JSON, and reports an error as
`{"error": {"code": "...", "message": "..."}}`. Logging in sets a session cookie, which
the browser sends back by itself.

| Endpoint                        | Access | Request                             | Response                    |
| ------------------------------- | ------ | ----------------------------------- | --------------------------- |
| `GET words.php`                 | Public |                                     | `{answers, allowed}`        |
| `POST auth/register.php`        | Public | `{username, password}`              | 201 `{user}`, and logged in |
| `POST auth/login.php`           | Public | `{username, password}`              | `{user}`                    |
| `POST auth/logout.php`          | Player |                                     | 204                         |
| `GET me.php`                    | Player |                                     | `{user, statistics}`        |
| `POST games/start.php`          | Player |                                     | 201 `{game_id}`             |
| `POST games/complete.php?id=12` | Owner  | `{won, attempts, duration_seconds}` | `{game, statistics}`        |
| `GET leaderboard.php`           | Public | `?sort=score&direction=desc`        | `{sort, direction, rows}`   |

The leaderboard sorts by `username`, `score`, `games_played`, `completed_games`,
`games_won` or `total_time_seconds`, `asc` or `desc`. Ties are broken by completed games
(most first), then total time (least first), then username.

| Status | When                                                                        |
| ------ | --------------------------------------------------------------------------- |
| 400    | The body is not a JSON object                                               |
| 401    | Not logged in, or the username or password is incorrect                     |
| 404    | The game does not exist, or is another player's                             |
| 405    | The wrong HTTP method                                                       |
| 409    | The username is taken, or the game has already ended                        |
| 422    | A value is not acceptable: an account, a game result, a sort or a direction |
| 500    | The server or database failed                                               |
| 503    | A word list file is missing, or has no five-letter words                    |

### Rules the server enforces

- A username is 3 to 20 letters, digits or underscores.
- A password is 8 to 72 characters, requiring one lowercase letter, one uppercase letter and one digit.
- A password is stored only as a hash, made by PHP's `password_hash` with its default
  algorithm. In XAMPP's PHP that is bcrypt with a cost of 10, salted separately for
  each password. The stored string holds the algorithm, the cost, the salt and the hash
  together, such as `$2y$10$` followed by the salt and then the hash, so checking a
  password needs nothing else.
- The score is never taken from the client. It is worked out from the result: 1024 for
  a win on the first attempt, halved for each attempt after, and 0 for a loss.
- A result must be possible: 1 to 6 attempts, and all 6 for a loss.
- A duration is from 0 to `maximum_duration_seconds`, and no longer than the time since
  the server recorded the game starting.
- A game is completed once, and only by the player who started it.

### Guests

A visitor who is not logged in can play a full game, but a guest's game is never sent
to the server. The browser runs it alone: the page fetches the word lists, and skips
`games/start.php` and `games/complete.php`, which both respond 401 without a login.

A guest therefore has no saved statistics and no row on the leaderboard, and a game
played as a guest cannot be credited to an account afterwards. Every row in `games`
belongs to a registered player.

### Sessions

Logging in is kept by a PHP session, managed on the server. The player's id is stored
in `$_SESSION` on the server; the browser holds only a cookie, `wordle_session`, with a
random session id in it. The code is in `api/shared/authentication.php`.

- Every endpoint that needs a login checks the session first, and responds 401 without
  one.
- Logging out clears the session on the server and expires the cookie.
- The session id is replaced when a player logs in, so an id planted in the browser
  beforehand is worthless.
- The server refuses a session id it did not issue itself (`session.use_strict_mode`).

The cookie is protected by three flags:

| Flag           | What it does                                                             | When it is set                   |
| -------------- | ------------------------------------------------------------------------ | -------------------------------- |
| `HttpOnly`     | JavaScript cannot read the cookie, so an injected script cannot steal it | Always                           |
| `SameSite=Lax` | Other sites cannot make the browser send it with a POST                  | Always                           |
| `Secure`       | The browser sends the cookie only over HTTPS                             | When the site is used over HTTPS |

`Secure` depends on how the site is reached, because a browser never sends a `Secure`
cookie back over plain HTTP, and logging in would stop working. At
`http://localhost/…` it is left off; at `https://localhost/…`, which XAMPP also serves,
it is set.

### Sources

- Provided word lists taken from: https://github.com/seanpatlan/wordle-words/tree/main
