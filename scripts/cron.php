<?php
declare(strict_types=1);
// Cron (hourly): php scripts/cron.php — expires due envelopes, prunes old login attempts.
require dirname(__DIR__).'/app/bootstrap.php';
$n=expire_due_envelopes();
q('DELETE FROM login_attempts WHERE created_at<?',[gmdate('Y-m-d H:i:s',time()-30*86400)]);
echo "Expired $n envelope(s).\n";
