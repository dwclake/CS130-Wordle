const wordLength = 5;
const maxGuesses = 6;
const firstScore = 1024;
const clues = {
  absent: { mark: '-', description: 'no unused match', rank: 1 },
  present: { mark: '~', description: 'wrong position', rank: 2 },
  correct: { mark: '✓', description: 'correct position', rank: 3 }
};

const board = document.querySelector('#board');
const keyboard = document.querySelector('#keyboard');
const timer = document.querySelector('#timer');
const possibleScore = document.querySelector('#possible-score');
const gameMessage = document.querySelector('#game-message');
const newGameButton = document.querySelector('#new-game');
const result = document.querySelector('#game-result');
const resultDetail = document.querySelector('#result-detail');
const saveMessage = document.querySelector('#save-message');
const playerNote = document.querySelector('#player-note');
const playerAccount = document.querySelector('#player-account');
const statistics = document.querySelector('#statistics');

const rows = [];
const letterKeys = new Map();
let wordLists;
let player = null;
let gameId = null;
let target = '';
let guess = '';
let attempts = 0;
let startedAt = 0;
let clock;
let acceptingInput = false;

function createBoard() {
  for (let rowIndex = 0; rowIndex < maxGuesses; rowIndex++) {
    const row = document.createElement('div');
    row.className = 'board-row';
    row.setAttribute('role', 'group');
    row.setAttribute('aria-label', 'Guess ' + (rowIndex + 1));

    const tiles = [];
    for (let column = 0; column < wordLength; column++) {
      const tile = document.createElement('div');
      tile.className = 'tile';
      tile.setAttribute('aria-hidden', 'true');
      row.append(tile);
      tiles.push(tile);
    }

    board.append(row);
    rows.push(tiles);
  }
}

function createKeyboard() {
  const layout = ['QWERTYUIOP', 'ASDFGHJKL', 'ZXCVBNM'];

  layout.forEach((letters, index) => {
    const keys = index === layout.length - 1 ? ['Enter', ...letters, 'Backspace'] : [...letters];
    const row = document.createElement('div');
    row.className = 'keyboard-row';

    for (const key of keys) {
      const button = document.createElement('button');
      button.type = 'button';
      button.dataset.key = key;
      button.textContent = key === 'Backspace' ? '⌫' : key;
      button.setAttribute('aria-label', key);

      if (key.length === 1) {
        letterKeys.set(key, button);
      } else {
        button.classList.add('wide-key');
      }

      row.append(button);
    }

    keyboard.append(row);
  });
}

function setInputEnabled(enabled) {
  acceptingInput = enabled;
  for (const button of keyboard.querySelectorAll('button')) {
    button.disabled = !enabled;
  }
}

function normalizeWords(list) {
  return new Set(list
    .filter(word => typeof word === 'string')
    .map(word => word.trim())
    .filter(word => /^[A-Za-z]{5}$/.test(word))
    .map(word => word.toUpperCase()));
}

async function loadWordLists() {
  const data = await requestApi('words.php');
  if (!Array.isArray(data?.answers) || !Array.isArray(data.allowed)) {
    throw new Error('The word list has an unexpected format.');
  }

  const answers = normalizeWords(data.answers);
  const allowed = normalizeWords(data.allowed);
  if (answers.size === 0 || allowed.size === 0) {
    throw new Error('The server returned an empty word list.');
  }

  // All possible answers must also be accepted as guesses.
  for (const word of answers) {
    allowed.add(word);
  }

  return { answers: [...answers], allowed };
}

function showStatistics(data) {
  statistics.hidden = false;
  for (const field of statistics.querySelectorAll('[data-stat]')) {
    const name = field.dataset.stat;
    const value = data[name];
    if (Number.isInteger(value) && value >= 0) {
      field.textContent = name === 'total_time_seconds'
        ? formatDuration(value, true)
        : value.toLocaleString();
    }
  }
}

async function checkAccount() {
  try {
    player = await loadPlayer();
    if (player) {
      setMessage(playerNote, 'Playing as ' + player.user.username + '.');
      showStatistics(player.statistics);
    } else {
      setMessage(playerNote, 'Guest rounds are unranked.');
      playerAccount.hidden = false;
    }
  } catch (error) {
    setMessage(playerNote, 'Account unavailable. This round will be unranked. ' + error.message, true);
    playerAccount.hidden = false;
  }
}

function resetBoard() {
  for (const [index, tiles] of rows.entries()) {
    tiles[0].parentElement.setAttribute('aria-label', 'Guess ' + (index + 1));

    for (const tile of tiles) {
      tile.textContent = '';
      delete tile.dataset.state;
      delete tile.dataset.mark;
    }
  }

  for (const [letter, button] of letterKeys) {
    delete button.dataset.state;
    delete button.dataset.mark;
    button.setAttribute('aria-label', letter);
  }
}

function currentScore() {
  // attempts is the number of guesses already used, so it starts at zero.
  return firstScore / 2 ** attempts;
}

function elapsedSeconds() {
  return Math.floor((performance.now() - startedAt) / 1000);
}

async function startGame() {
  newGameButton.disabled = true;
  setInputEnabled(false);
  clearInterval(clock);
  result.hidden = true;
  setMessage(saveMessage, '');
  setMessage(gameMessage, 'Getting the next round ready…');

  attempts = 0;
  guess = '';
  gameId = null;
  resetBoard();
  timer.textContent = '00:00';
  possibleScore.textContent = currentScore().toLocaleString();

  try {
    if (!wordLists) {
      wordLists = await loadWordLists();
    }
  } catch (error) {
    setMessage(gameMessage, 'Could not load the word list. ' + error.message, true);
    newGameButton.textContent = 'Retry word list';
    newGameButton.disabled = false;
    return;
  }

  let startWarning = '';
  if (player) {
    try {
      const data = await requestApi('games/start.php', 'POST');
      if (!Number.isInteger(data?.game_id) || data.game_id <= 0) {
        throw new Error('The server did not return a game number.');
      }
      gameId = data.game_id;
    } catch (error) {
      startWarning = 'This round is unranked. ' + error.message;
    }
  }

  // Each entry in the answer list gets one equal slice of Math.random().
  const index = Math.floor(Math.random() * wordLists.answers.length);
  target = wordLists.answers[index];

  // Start timing only after the word list and any saved game record are ready.
  startedAt = performance.now();
  clock = setInterval(() => {
    timer.textContent = formatDuration(elapsedSeconds());
  }, 250);

  if (startWarning) {
    setMessage(playerNote, startWarning, true);
  } else if (player) {
    setMessage(playerNote, 'Playing as ' + player.user.username + '.');
    // The start endpoint returns the ID. Fetch totals after the server records the start.
    refreshStatistics(gameId);
  }

  setMessage(gameMessage, 'Enter your first guess.');
  newGameButton.textContent = 'New game';
  newGameButton.disabled = false;
  setInputEnabled(true);
}

async function refreshStatistics(roundId) {
  try {
    const data = await loadPlayer();
    if (data && gameId === roundId && acceptingInput) {
      showStatistics(data.statistics);
    }
  } catch (error) {
    if (gameId === roundId && acceptingInput) {
      setMessage(playerNote, 'Statistics could not be refreshed. ' + error.message, true);
    }
  }
}

function evaluateGuess(word, answer) {
  const states = Array(wordLength).fill('absent');
  const unused = {};

  // First pass: exact matches are fixed before any misplaced matches use a letter.
  for (let index = 0; index < wordLength; index++) {
    if (word[index] === answer[index]) {
      states[index] = 'correct';
    } else {
      const letter = answer[index];
      unused[letter] = (unused[letter] || 0) + 1;
    }
  }

  // Second pass: each misplaced match spends one remaining copy of that letter.
  for (let index = 0; index < wordLength; index++) {
    const letter = word[index];
    if (states[index] !== 'correct' && unused[letter] > 0) {
      states[index] = 'present';
      unused[letter]--;
    }
  }

  return states;
}

function updateKeyboard(letter, state) {
  const button = letterKeys.get(letter);
  const oldClue = clues[button.dataset.state];
  const newClue = clues[state];

  // An absent repeat should never erase a stronger clue already shown on the key.
  if (!oldClue || newClue.rank > oldClue.rank) {
    button.dataset.state = state;
    button.dataset.mark = newClue.mark;
    button.setAttribute('aria-label', letter + ', ' + newClue.description);
  }
}

function showClues(states) {
  const tiles = rows[attempts];
  const descriptions = [];

  for (let index = 0; index < wordLength; index++) {
    const state = states[index];
    const letter = guess[index];
    tiles[index].dataset.state = state;
    tiles[index].dataset.mark = clues[state].mark;
    descriptions.push(letter + ' ' + clues[state].description);
    updateKeyboard(letter, state);
  }

  const summary = 'Guess ' + (attempts + 1) + ', ' + guess + '. ' + descriptions.join(', ') + '.';
  tiles[0].parentElement.setAttribute('aria-label', summary);
  return summary;
}

async function finishGame(won) {
  const seconds = elapsedSeconds();
  const points = won ? firstScore / 2 ** (attempts - 1) : 0;
  const duration = formatDuration(seconds);

  clearInterval(clock);
  setInputEnabled(false);
  newGameButton.disabled = true;
  timer.textContent = duration;
  possibleScore.textContent = '—';

  result.hidden = false;
  const outcome = won ? 'You solved it in ' + attempts + ' of 6 guesses.' : 'All six guesses used.';
  setMessage(resultDetail, outcome + ' The word was ' + target + '. '
    + points.toLocaleString() + ' points · ' + duration + ' elapsed.');

  if (gameId !== null) {
    setMessage(saveMessage, 'Saving your result…');
    try {
      const data = await requestApi('games/complete.php?id=' + gameId, 'POST', {
        won,
        attempts,
        duration_seconds: seconds
      });
      if (!data?.statistics) {
        throw new Error('The server did not return updated statistics.');
      }
      showStatistics(data.statistics);
      setMessage(playerNote, 'Playing as ' + player.user.username + '.');
      setMessage(saveMessage, 'Result saved.');
    } catch (error) {
      setMessage(saveMessage, 'Could not confirm that the result was saved. ' + error.message, true);
    }
  } else {
    setMessage(saveMessage, 'This was an unranked round.');
  }

  newGameButton.disabled = false;
}

function submitGuess() {
  if (guess.length !== wordLength) {
    setMessage(gameMessage, 'Enter five letters before submitting.', true);
    return;
  }

  if (!wordLists.allowed.has(guess)) {
    setMessage(gameMessage, guess + ' is not in the word list.', true);
    return;
  }

  const won = guess === target;
  const summary = showClues(evaluateGuess(guess, target));
  attempts++;

  if (won || attempts === maxGuesses) {
    setMessage(gameMessage, summary + ' Round complete.');
    finishGame(won);
  } else {
    guess = '';
    possibleScore.textContent = currentScore().toLocaleString();
    setMessage(gameMessage, summary + ' Enter guess ' + (attempts + 1) + '.');
  }
}

function handleKey(key) {
  if (!acceptingInput) {
    return;
  }

  if (key === 'Enter') {
    submitGuess();
    return;
  }

  if (key === 'Backspace') {
    guess = guess.slice(0, -1);
  } else if (guess.length < wordLength) {
    guess += key;
  }

  for (let index = 0; index < wordLength; index++) {
    rows[attempts][index].textContent = guess[index] || '';
  }

  rows[attempts][0].parentElement.setAttribute('aria-label',
    'Guess ' + (attempts + 1) + ', ' + (guess || 'empty'));
}

keyboard.addEventListener('click', event => {
  const button = event.target.closest('button');
  if (button) {
    // Pointer users can press their physical Enter key to submit after clicking a letter.
    if (event.detail > 0) {
      board.focus();
    }
    handleKey(button.dataset.key);
  }
});

document.addEventListener('keydown', event => {
  if (!acceptingInput || event.ctrlKey || event.altKey || event.metaKey || event.isComposing) {
    return;
  }

  const key = event.key;
  // Leave Enter and Space alone on focused links and buttons for keyboard navigation.
  if (key === 'Enter' && event.target.closest?.('a, button')) {
    return;
  }

  if (key === 'Enter' || key === 'Backspace' || /^[a-z]$/i.test(key)) {
    event.preventDefault();
    handleKey(key.length === 1 ? key.toUpperCase() : key);
  }
});

newGameButton.addEventListener('click', () => {
  board.focus();
  startGame();
});

board.tabIndex = -1;
createBoard();
createKeyboard();
setInputEnabled(false);
checkAccount().then(startGame);
