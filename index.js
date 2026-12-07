// All of the PHP endpoints return JSON, except for logout's empty 204 response.
async function requestApi(path, method = 'GET', data) {
  const options = { method, headers: { Accept: 'application/json' } };

  if (data !== undefined) {
    options.headers['Content-Type'] = 'application/json';
    options.body = JSON.stringify(data);
  }

  let response;
  try {
    response = await fetch('api/' + path, options);
  } catch {
    throw new Error('Could not reach the server. Check your connection and try again.');
  }

  if (response.status === 204) {
    return null;
  }

  let body;
  try {
    body = await response.json();
  } catch {
    throw new Error('The server returned an unreadable response.');
  }

  if (!response.ok) {
    const error = new Error(body?.error?.message || 'The server could not complete the request.');
    error.status = response.status;
    throw error;
  }

  return body;
}

async function loadPlayer() {
  try {
    const player = await requestApi('me.php');
    if (typeof player?.user?.username !== 'string' || !player.statistics) {
      throw new Error('The server returned incomplete account information.');
    }
    return player;
  } catch (error) {
    // A 401 from me.php means the browser has no active login.
    if (error.status === 401) {
      return null;
    }
    throw error;
  }
}

function formatDuration(totalSeconds, showHours = false) {
  const hours = Math.floor(totalSeconds / 3600);
  const minutes = Math.floor(totalSeconds / 60) % 60;
  const seconds = totalSeconds % 60;
  const parts = showHours || hours > 0 ? [hours, minutes, seconds] : [minutes, seconds];
  return parts.map(part => String(part).padStart(2, '0')).join(':');
}

function setMessage(element, message, isError = false) {
  element.textContent = message;
  element.classList.toggle('error', isError);
}
