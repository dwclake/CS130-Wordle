# Backend guide

What the frontend needs to know to call the server with `XMLHttpRequest`: for each
endpoint, the method, the path, what to send, and what comes back.

## The basics

- **Paths** are relative to the site's root, and all start with `api/`.
- **Sending data:** the body of a POST is a JSON string, with the header `Content-Type: application/json`. Form data and
  URL-encoded bodies are not accepted.
- **Headers:** that `Content-Type` on a POST with a body is the only one to set. A GET,
  or a POST with no body, needs none.
- **Receiving data:** every response body is JSON text, to be parsed with `JSON.parse`.
  The one exception is logging out, which answers with status 204 and an empty body.
- **Success or failure** is the status code: 200, 201 or 204 is a success, and anything
  else is an error. Each endpoint below lists its success status and its errors.
- **Staying logged in** takes nothing. The server sets a cookie when a player logs in
  or registers, and the browser sends it with every later request by itself. The
  JavaScript never stores a password or a token.

### Who keeps track of what

The server does not play the game. It hands out the word lists, remembers who is
logged in, and records how each game ended; everything that happens during a game is
the frontend's.

**Handled by the backend.** The frontend asks for these, and never stores or works
them out itself:

| What                             | Where it comes from                                                    |
| -------------------------------- | ---------------------------------------------------------------------- |
| The word lists                   | `api/words.php`                                                        |
| Accounts and passwords           | Register and log in; the password is only ever sent, never kept        |
| Who is logged in                 | A cookie the browser handles by itself; ask `api/me.php`               |
| The record of each game          | Created by `api/games/start.php`, finished by `api/games/complete.php` |
| The score of a finished game     | Worked out by the server, returned as `game.score`                     |
| A player's cumulative statistics | `api/me.php`, and the response to completing a game                    |
| The leaderboard, and its sorting | `api/leaderboard.php`                                                  |
| Games left unfinished            | Marked as abandoned when the player starts another                     |

**What the frontend needs to handle.**

| What                                         | Notes                                                            |
| -------------------------------------------- | ---------------------------------------------------------------- |
| The word lists, once loaded                  | Held in memory for the page, to pick targets and check guesses   |
| The target word                              | Picked at random from `answers`; never sent to the server        |
| The guesses, and the current row             | The board's whole state                                          |
| Whether a guess is valid                     | Five letters, and in `allowed`                                   |
| The colour of each letter                    | Including the rule for repeated letters                          |
| The state of the on-screen keyboard          | Which letters are known to be correct, present or absent         |
| How many guesses have been submitted         | Sent as `attempts` when the game is completed                    |
| Whether the game is won, lost or still going | Sent as `won` when the game is completed                         |
| The start time, and the elapsed time         | Sent as `duration_seconds`; see "Keeping time"                   |
| The score still on offer                     | For display during the game: 1024, halved after each wrong guess |
| The `game_id` of the game in progress        | From starting the game, until it is completed                    |
| Whether the visitor is a guest               | From asking `api/me.php` when the page loads                     |

Nothing has to survive a page reload. The login survives by itself, through the
cookie; a game that was in progress is lost, and the next one started replaces it.

### Keeping time

The browser times the game; the server only checks that the time is believable:

- **When to start:** the moment the board becomes playable. For a logged-in player
  that is when the response from `api/games/start.php` arrives, never before it: the
  server measures from when it recorded the start, and refuses a duration longer than
  its own measurement (plus 5 seconds of leeway). For a guest it is when the target
  has been picked.
- **When to stop:** the moment the winning guess, or the sixth guess, is submitted.
  Take the final time then, before any reveal animation and before sending the
  request, so neither is counted.
- **What to send:** `duration_seconds` in seconds, not milliseconds. Whole or
  fractional are both accepted, and the server rounds to the nearest whole second.
  Sending whole seconds, rounded down, keeps what was shown to the player and what
  gets stored the same.
- **The one-hour limit:** a duration over 3600 is refused with `invalid_result`, and
  the game is not recorded. Cap the value sent at 3600, so a game left open for over an
  hour can still be completed.

### Guests

As per the project requirements: visitor who is not logged in can play a full game, but a guest's game is never sent
to the server. So `api/me.php` must be used to check if the user is logged in before starting a game, and game info
must then be handled temporarily in the frontend instead of in the backend.

- **What a guest uses:** `api/words.php` for the word lists, and `api/leaderboard.php`
  to look at the leaderboard. Everything else about their game happens in the browser:
  the target, the guesses, the timer and the score.
- **What a guest never sends:** `api/games/start.php` and `api/games/complete.php`.
  Both answer a guest with a 401, so check who is logged in first (`api/me.php`) and
  skip them.
- **What that means for the player:** a guest has no saved statistics and does not
  appear on the leaderboard. A game finished as a guest cannot be credited afterwards,
  even if they log in or register straight after it.

### Errors

Every error has the same body:

```json
{ "error": { "code": "username_taken", "message": "That username is already taken." } }
```

- `message` is written to be shown to the player as it is.
- `code` is a fixed name, for when the code needs to tell errors apart.

A request can also fail without any response, if the server cannot be reached, or
answer with something that is not JSON. Both need handling as well as the errors above.

## The endpoints

| Method | Path                                                      | Needs login | Body                                | Success | Returns                   |
| ------ | --------------------------------------------------------- | ----------- | ----------------------------------- | ------- | ------------------------- |
| GET    | `api/words.php`                                           | No          | none                                | 200     | `{answers, allowed}`      |
| POST   | `api/auth/register.php`                                   | No          | `{username, password}`              | 201     | `{user}`                  |
| POST   | `api/auth/login.php`                                      | No          | `{username, password}`              | 200     | `{user}`                  |
| POST   | `api/auth/logout.php`                                     | Yes         | none                                | 204     | nothing                   |
| GET    | `api/me.php`                                              | Yes         | none                                | 200     | `{user, statistics}`      |
| POST   | `api/games/start.php`                                     | Yes         | none                                | 201     | `{game_id}`               |
| POST   | `api/games/complete.php?id=${gameId}`                     | Yes         | `{won, attempts, duration_seconds}` | 200     | `{game, statistics}`      |
| GET    | `api/leaderboard.php?sort=${sort}&direction=${direction}` | No          | none                                | 200     | `{sort, direction, rows}` |

Every status code the server can answer with:

| Status | Meaning                                                  | Comes from                                                    |
| ------ | -------------------------------------------------------- | ------------------------------------------------------------- |
| 200    | Success, with a JSON body                                | Words, log in, who is logged in, complete a game, leaderboard |
| 201    | Success, and something was created; with a JSON body     | Register, start a game                                        |
| 204    | Success, with an empty body                              | Log out                                                       |
| 400    | The request body was not a JSON object                   | Any POST that takes a body                                    |
| 401    | Not logged in, or the username or password is wrong      | Log in, and every endpoint that needs login                   |
| 404    | The game does not exist, or belongs to someone else      | Complete a game                                               |
| 405    | The wrong method: a GET sent as a POST, or the reverse   | Any endpoint                                                  |
| 409    | A conflict: the username is taken, or the game has ended | Register, complete a game                                     |
| 422    | A value sent is not acceptable                           | Register, log in, complete a game, leaderboard                |
| 500    | The server or database failed                            | Any endpoint                                                  |
| 503    | The word lists are missing on the server                 | Words                                                         |

Two shapes come back from several of them:

```json
"user": { "user_id": 1, "username": "user" }

"statistics": {
	"score": 768,
	"games_played": 3,
	"completed_games": 2,
	"games_won": 2,
	"total_time_seconds": 185
}
```

### Words

**GET `api/words.php`**

**Success**

| Status | When                     | Body                 |
| ------ | ------------------------ | -------------------- |
| 200    | The word lists are ready | `{answers, allowed}` |

The body:

```json
{ "answers": ["aback", "abase", "..."], "allowed": ["aahed", "aalii", "..."] }
```

- `answers`: the list to pick the target word from.
- `allowed`: a guess is valid if it is in this list. It already includes every answer.
- Both are arrays of lowercase five-letter words, in alphabetical order.

Wait for this response before letting anyone play. The first request after the word
lists change takes a little longer, because the server imports them first; the response
is still complete when it arrives.

**Errors**

| Status | Code                | When                                                                                     |
| ------ | ------------------- | ---------------------------------------------------------------------------------------- |
| 503    | `words_unavailable` | The word lists are missing on the server. Show the message, and offer a way to try again |

### Register

**POST `api/auth/register.php`**

Send:

```json
{ "username": "user", "password": "Abcdefg1" }
```

**Success**

| Status | When                                          | Body     |
| ------ | --------------------------------------------- | -------- |
| 201    | The account was created, and is now logged in | `{user}` |

The body:

```json
{ "user": { "user_id": 1, "username": "user" } }
```

Registering also logs the new player in, so there is no need to call login after it.

The rules the server checks, which the form should check too:

- A username is 3 to 20 letters, digits or underscores. Capitals do not make a
  different name: `User` and `user` are the same account.
- A password is 8 to 72 characters, reqiuring atleast one lowercase letter, one uppercase letter and one
  digit.

**Errors**

| Status | Code              | When                                            |
| ------ | ----------------- | ----------------------------------------------- |
| 422    | `invalid_account` | The username or password breaks the rules above |
| 409    | `username_taken`  | Someone already has that username               |

### Log in

**POST `api/auth/login.php`**

Send:

```json
{ "username": "user", "password": "Abcdefg1" }
```

**Success**

| Status | When                        | Body     |
| ------ | --------------------------- | -------- |
| 200    | The player is now logged in | `{user}` |

The body:

```json
{ "user": { "user_id": 1, "username": "user" } }
```

**Errors**

| Status | Code            | When                                                     |
| ------ | --------------- | -------------------------------------------------------- |
| 401    | `invalid_login` | The username or password is wrong; it does not say which |
| 422    | `invalid_login` | The username or password is missing                      |

### Log out

**POST `api/auth/logout.php`**

Send nothing.

**Success**

| Status | When                         | Body                             |
| ------ | ---------------------------- | -------------------------------- |
| 204    | The player is now logged out | Empty: there is nothing to parse |

**Errors**

| Status | Code            | When                 |
| ------ | --------------- | -------------------- |
| 401    | `not_logged_in` | Nobody was logged in |

### Who is logged in

**GET `api/me.php`**

**Success**

| Status | When                 | Body                 |
| ------ | -------------------- | -------------------- |
| 200    | Someone is logged in | `{user, statistics}` |

The body:

```json
{
	"user": { "user_id": 1, "username": "user" },
	"statistics": {
		"score": 768,
		"games_played": 3,
		"completed_games": 2,
		"games_won": 2,
		"total_time_seconds": 185
	}
}
```

Request this when any page loads, to decide what the header shows.

**Errors**

| Status | Code            | When                                                                               |
| ------ | --------------- | ---------------------------------------------------------------------------------- |
| 401    | `not_logged_in` | The visitor is a guest. Here that is an answer, not a failure: show the login link |

### Start a game

**POST `api/games/start.php`**

Send nothing.

**Success**

| Status | When                             | Body        |
| ------ | -------------------------------- | ----------- |
| 201    | The game was recorded as started | `{game_id}` |

The body:

```json
{ "game_id": 12 }
```

Keep the `game_id`: it is needed to complete the game.

- Only for a logged-in player. A guest plays entirely in the browser, with neither
  this request nor the next.
- Send it once per game, including when the player asks for a new game. A game that
  was started but never completed counts as played, but not as completed.
- Start the timer when this response arrives, not before.

**Errors**

| Status | Code            | When                         |
| ------ | --------------- | ---------------------------- |
| 401    | `not_logged_in` | The visitor is not logged in |

### Complete a game

**POST `api/games/complete.php?id=${gameId}`**

`gameId` is the `game_id` that starting the game returned, so the path sent is, for
example, `api/games/complete.php?id=12`. Send it when the game is won, or when the sixth
guess is wrong:

```json
{ "won": true, "attempts": 3, "duration_seconds": 95 }
```

- `won`: `true` or `false`, a real boolean and not a string.
- `attempts`: how many guesses were submitted, a whole number from 1 to 6. A lost game
  is always 6.
- `duration_seconds`: how long the game took, a number from 0 to 3600. It cannot be
  longer than the time since the game was started.
- **No score is sent.** The server works it out.

**Success**

| Status | When                    | Body                 |
| ------ | ----------------------- | -------------------- |
| 200    | The result was recorded | `{game, statistics}` |

The body:

```json
{
	"game": {
		"game_id": 12,
		"status": "won",
		"attempts_used": 3,
		"score": 256,
		"duration_seconds": 95
	},
	"statistics": {
		"score": 1024,
		"games_played": 4,
		"completed_games": 3,
		"games_won": 3,
		"total_time_seconds": 280
	}
}
```

- `game.score` is the points for this game; show this one. `game.status` is `won` or
  `lost`.
- `statistics` is the player's new totals, so the page can update them without
  requesting `api/me.php` again.

A game can be completed once. Block input while the request is in flight, so it cannot
be sent twice.

**Errors**

| Status | Code                   | When                                                       |
| ------ | ---------------------- | ---------------------------------------------------------- |
| 422    | `invalid_result`       | The values are not a possible result                       |
| 422    | `invalid_game`         | The `id` in the path is not a whole number                 |
| 404    | `game_not_found`       | No such game, or it belongs to someone else                |
| 409    | `game_not_in_progress` | The game was already completed, or replaced by a newer one |
| 401    | `not_logged_in`        | The session ended; send the player to log in               |

### Leaderboard

**GET `api/leaderboard.php?sort=${sort}&direction=${direction}`**

For example, `api/leaderboard.php?sort=total_time_seconds&direction=asc`. Both parts of
the query string are optional:

- `sort` is one of `username`, `score`, `games_played`, `completed_games`, `games_won`
  or `total_time_seconds`.
- `direction` is `asc` or `desc`.
- Left out, they default to the highest score first.

**Success**

| Status | When                                            | Body                      |
| ------ | ----------------------------------------------- | ------------------------- |
| 200    | Always, unless `sort` or `direction` is invalid | `{sort, direction, rows}` |

The body:

```json
{
	"sort": "score",
	"direction": "desc",
	"rows": [
		{
			"username": "user",
			"score": 768,
			"games_played": 3,
			"completed_games": 2,
			"games_won": 2,
			"total_time_seconds": 185
		}
	]
}
```

- `rows` has one entry per player, already in order. Ties always come back in the same
  order, so there is no need to sort again in the browser.
- `sort` and `direction` repeat what was used, for marking the active column.
- `total_time_seconds` is a number of seconds; turning it into `01:24:35` is the
  page's job.

**Errors**

| Status | Code                | When                                   |
| ------ | ------------------- | -------------------------------------- |
| 422    | `invalid_sort`      | `sort` is not one of the columns above |
| 422    | `invalid_direction` | `direction` is not `asc` or `desc`     |

## Errors that can come from any request

| Status | Code                 | What it means                                               |
| ------ | -------------------- | ----------------------------------------------------------- |
| 400    | `malformed_request`  | A bug in the frontend: the body was not a JSON object       |
| 405    | `method_not_allowed` | A bug in the frontend: a GET sent as a POST, or the reverse |
| 500    | `server_error`       | The server or database failed; show the message             |
