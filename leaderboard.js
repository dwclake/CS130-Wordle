const sortButtons = document.querySelectorAll('[data-sort]');
const rankingRows = document.querySelector('#leaderboard-rows');
const rankingMessage = document.querySelector('#leaderboard-message');
const retryButton = document.querySelector('#leaderboard-retry');

// The field order here matches the column order in the HTML table.
const fields = ['username', 'score', 'games_played', 'total_time_seconds', 'completed_games'];
let sort = 'score';
let direction = 'desc';
let latestRequest = 0;

function renderRankings(rows) {
  const body = document.createDocumentFragment();

  for (const player of rows) {
    const row = document.createElement('tr');

    for (const field of fields) {
      const value = player[field];
      const cell = document.createElement(field === 'username' ? 'th' : 'td');

      if (field === 'username') {
        cell.scope = 'row';
        cell.textContent = value;
      } else if (field === 'total_time_seconds') {
        cell.textContent = formatDuration(value, true);
      } else {
        cell.textContent = value.toLocaleString();
      }

      row.append(cell);
    }

    body.append(row);
  }

  rankingRows.replaceChildren(body);
}

function showSort(column, order) {
  for (const button of sortButtons) {
    const header = button.parentElement;
    const arrow = button.querySelector('span');

    if (button.dataset.sort === column) {
      header.setAttribute('aria-sort', order === 'asc' ? 'ascending' : 'descending');
      arrow.textContent = order === 'asc' ? '↑' : '↓';
    } else {
      header.removeAttribute('aria-sort');
      arrow.textContent = '';
    }
  }
}

async function loadRankings() {
  const requestNumber = ++latestRequest;
  const column = sort;
  const order = direction;
  const query = new URLSearchParams({ sort: column, direction: order });

  retryButton.hidden = true;
  setMessage(rankingMessage, 'Loading leaderboard…');

  try {
    const data = await requestApi('leaderboard.php?' + query);
    // A slower response from an earlier click should never replace the current sort.
    if (requestNumber !== latestRequest) {
      return;
    }

    if (!Array.isArray(data?.rows) || data.rows.some(player =>
      typeof player?.username !== 'string' || fields.slice(1).some(field =>
        !Number.isInteger(player[field]) || player[field] < 0))) {
      throw new Error('The server returned invalid leaderboard data.');
    }

    renderRankings(data.rows);
    showSort(column, order);
    setMessage(rankingMessage, data.rows.length === 0 ? 'No players yet.' : '');
  } catch (error) {
    if (requestNumber === latestRequest) {
      setMessage(rankingMessage, 'Could not load the requested rankings. ' + error.message, true);
      retryButton.hidden = false;
    }
  }
}

for (const button of sortButtons) {
  button.addEventListener('click', () => {
    const column = button.dataset.sort;

    if (column === sort) {
      direction = direction === 'asc' ? 'desc' : 'asc';
    } else {
      sort = column;
      direction = sort === 'username' ? 'asc' : 'desc';
    }

    loadRankings();
  });
}

retryButton.addEventListener('click', loadRankings);
loadRankings();
