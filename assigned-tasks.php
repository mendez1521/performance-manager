<?php
/** Previous task-only URL; keep old links working. */
require_once __DIR__.'/includes/boot.php';
require_login();
redirect('assigned-work.php?type=tasks');
