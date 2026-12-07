const forms = document.querySelector('#account-forms');
const session = document.querySelector('#account-session');
const signedInUser = document.querySelector('#signed-in-user');
const accountMessage = document.querySelector('#account-message');
const logoutButton = document.querySelector('#logout');
const loginForm = document.querySelector('#login-form');
const registerForm = document.querySelector('#register-form');
const accountButtons = document.querySelectorAll('#account-forms button, #logout');

function showAccount(user) {
  forms.hidden = Boolean(user);
  session.hidden = !user;
  signedInUser.textContent = user ? 'You are signed in as ' + user.username + '.' : '';
}

function setAccountBusy(busy) {
  // Lock both forms so two sign-in requests cannot change the same session at once.
  for (const button of accountButtons) {
    button.disabled = busy;
  }
}

async function submitAccount(event, action) {
  event.preventDefault();
  const form = event.currentTarget;
  const fields = new FormData(form);
  const username = fields.get('username').trim();
  const password = fields.get('password');

  if (action === 'register') {
    // The PHP password limit is measured in bytes, including for Unicode characters.
    const length = new TextEncoder().encode(password).length;
    if (length > 72 || !/[a-z]/.test(password) || !/[A-Z]/.test(password) || !/[0-9]/.test(password)) {
      setMessage(accountMessage, 'Use a password up to 72 bytes with a lowercase letter, an uppercase letter, and a digit.', true);
      form.elements.password.focus();
      return;
    }
  }

  setAccountBusy(true);
  setMessage(accountMessage, action === 'register' ? 'Creating your account…' : 'Logging in…');

  try {
    const data = await requestApi('auth/' + action + '.php', 'POST', { username, password });
    if (typeof data?.user?.username !== 'string') {
      throw new Error('The server did not confirm your sign-in. Refresh to check your account.');
    }

    loginForm.reset();
    registerForm.reset();
    showAccount(data.user);
    setMessage(accountMessage, action === 'register' ? 'Account created.' : 'Logged in successfully.');
    session.querySelector('a').focus();
  } catch (error) {
    setMessage(accountMessage, error.message, true);
  } finally {
    setAccountBusy(false);
  }
}

loginForm.addEventListener('submit', event => submitAccount(event, 'login'));
registerForm.addEventListener('submit', event => submitAccount(event, 'register'));

logoutButton.addEventListener('click', async () => {
  setAccountBusy(true);
  setMessage(accountMessage, 'Logging out…');

  try {
    await requestApi('auth/logout.php', 'POST');
    showAccount(null);
    setMessage(accountMessage, 'You are logged out.');
    loginForm.elements.username.focus();
  } catch (error) {
    if (error.status === 401) {
      showAccount(null);
      setMessage(accountMessage, 'Your session had already ended.');
      loginForm.elements.username.focus();
    } else {
      setMessage(accountMessage, error.message, true);
    }
  } finally {
    setAccountBusy(false);
  }
});

async function checkSession() {
  try {
    const player = await loadPlayer();
    showAccount(player?.user);
    setMessage(accountMessage, player ? '' : 'Log in to save your scores and game history.');
  } catch (error) {
    showAccount(null);
    setMessage(accountMessage, 'Could not check your account. ' + error.message, true);
  }
}

checkSession();
