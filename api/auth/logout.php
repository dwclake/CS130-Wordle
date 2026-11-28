<?php

/**
 * POST api/auth/logout.php: ends the player's session.
 *
 * Responds 204 with no body, or a 401 if no one was logged in.
 *
 * Author: Devon Webb
 * Created: 2026-11-28
 */

require_once __DIR__ . '/../shared/bootstrap.php';

require_method('POST');
require_login();

log_out();

send_nothing();
