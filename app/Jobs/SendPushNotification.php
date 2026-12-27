<?php

namespace App\Jobs;

use App\Models\AppNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class SendPushNotification implements ShouldQueue
{
    use Queueable;

    public function __construct(public AppNotification $notification) {}

    public function handle(): void
    {
        if (! env('VAPID_PUBLIC_KEY') || ! env('VAPID_PRIVATE_KEY')) return;
        $this->notification->loadMissing('user.pushSubscriptions');
        if ($this->notification->user->pushSubscriptions->isEmpty()) return;

        $push = new WebPush(['VAPID' => [
            'subject' => env('VAPID_SUBJECT', 'mailto:hello@example.com'),
            'publicKey' => env('VAPID_PUBLIC_KEY'),
            'privateKey' => env('VAPID_PRIVATE_KEY'),
        ]]);
        $payload = json_encode([
            'title' => $this->notification->title,
            'body' => $this->notification->body,
            'url' => '/notifications',
            'tag' => 'account-'.$this->notification->id,
        ]);
        foreach ($this->notification->user->pushSubscriptions as $subscription) {
            $push->queueNotification(Subscription::create([
                'endpoint' => $subscription->endpoint,
                'publicKey' => $subscription->public_key,
                'authToken' => $subscription->auth_token,
            ]), $payload);
        }
        $push->flush();
    }
}
