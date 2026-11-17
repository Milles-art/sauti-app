<?php

namespace App\Console\Commands;

use App\Services\MediaDelivery;
use Illuminate\Console\Command;

class ExpireStagedMedia extends Command
{
    protected $signature = 'media:expire';

    protected $description = 'Delete staged videos past their expiry that no device has confirmed';

    public function handle(MediaDelivery $delivery): int
    {
        $removed = $delivery->expire();

        $this->info("Removed {$removed} expired staged file(s).");

        return self::SUCCESS;
    }
}
