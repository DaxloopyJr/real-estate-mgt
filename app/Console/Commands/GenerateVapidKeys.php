<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Minishlink\WebPush\WebPush;

class GenerateVapidKeys extends Command
{
    protected $signature = 'smarttenant:vapid';
    protected $description = 'Generate VAPID keys for browser push notifications';

    public function handle(): int
    {
        $keys = WebPush::createVAPIDKeys();
        $this->line('VAPID_PUBLIC_KEY='.$keys['publicKey']);
        $this->line('VAPID_PRIVATE_KEY='.$keys['privateKey']);
        $this->comment('Add these values to .env. Never commit the private key.');
        return self::SUCCESS;
    }
}
