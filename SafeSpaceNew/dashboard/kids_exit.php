<?php
require_once '../config/config.php';

// Parent stays logged in; only exit kids mode.
ss_exit_kids_mode();
if (session_status() === PHP_SESSION_ACTIVE) {
	session_write_close();
}
redirect('index.php');
