<?php

namespace App\Console\Commands;

use App\Services\Security\SecurityWatch;
use Illuminate\Console\Command;

/**
 * Attack alerts, scheduled every 5 minutes: looks for patterns in refused requests
 * (wrong passwords, PINs, other restaurants' data, spam) and many voids/refunds,
 * and tells the Roumdoul team Telegram group. Thresholds in config/security.php.
 */
class WatchSecurity extends Command
{
    protected $signature = 'security:watch';

    protected $description = 'Send Telegram alerts for attack patterns and staff fraud';

    public function handle(SecurityWatch $watch): int
    {
        $sent = $watch->run();

        $this->info($sent === [] ? 'Nothing suspicious.' : 'Alerts sent: '.implode(', ', $sent));

        return self::SUCCESS;
    }
}
