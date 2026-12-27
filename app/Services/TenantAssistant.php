<?php

namespace App\Services;

use App\Models\IntegrationEvent;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\MaintenanceRequest;
use App\Models\Notice;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

class TenantAssistant
{
    public function answer(User $user, string $message): array
    {
        $organization = $user->organization;
        $todayCount = IntegrationEvent::where('organization_id', $organization->id)
            ->where('provider', 'assistant')->whereDate('created_at', today())->count();

        if ($organization->ai_key && $organization->ai_provider !== 'fallback' && $todayCount < $organization->daily_ai_limit) {
            try {
                $answer = $this->askProvider($organization->ai_provider, Crypt::decryptString($organization->ai_key), $this->context($user), $message);
                IntegrationEvent::create(['organization_id' => $organization->id, 'provider' => 'assistant', 'event' => $organization->ai_provider, 'status' => 'success']);
                return ['answer' => $answer, 'mode' => $organization->ai_provider];
            } catch (\Throwable $e) {
                IntegrationEvent::create(['organization_id' => $organization->id, 'provider' => 'assistant', 'event' => $organization->ai_provider, 'status' => 'fallback']);
            }
        }

        return ['answer' => $this->localAnswer($user, $message), 'mode' => 'local'];
    }

    private function context(User $user): string
    {
        $lease = Lease::with('unit.property')->where('tenant_id', $user->id)->where('status', 'active')->first();
        $balance = Invoice::where('tenant_id', $user->id)->where('status', '!=', 'paid')->get()->sum(fn ($i) => $i->balance());

        return 'Tenant: '.$user->name.'. Property: '.($lease?->unit->property->name ?? 'none').', unit '.($lease?->unit->unit_number ?? 'none').'. Outstanding invoice balance: '.$balance.'. Never invent account details; advise contacting the property manager when information is unavailable.';
    }

    private function localAnswer(User $user, string $message): string
    {
        $text = strtolower($message);
        if (str_contains($text, 'rent') || str_contains($text, 'balance') || str_contains($text, 'invoice') || str_contains($text, 'pay')) {
            $invoices = Invoice::where('tenant_id', $user->id)->where('status', '!=', 'paid')->orderBy('due_date')->get();
            if ($invoices->isEmpty()) {
                return 'Your account has no outstanding invoices. Paid invoices and PDF receipts are available under Payments.';
            }
            $lines = $invoices->map(fn ($i) => $i->number.': '.number_format($i->balance(), 2).' due '.$i->due_date->format('M j, Y'))->implode("\n");
            return "Here is your current balance:\n".$lines."\nOpen Payments to use a secure pay link or record a bank transfer.";
        }
        if (str_contains($text, 'lease') || str_contains($text, 'renew')) {
            $lease = Lease::where('tenant_id', $user->id)->where('status', 'active')->first();
            if (! $lease) return 'I could not find an active lease on your account. Your property manager can help.';
            $response = 'Your lease runs from '.$lease->starts_on->format('M j, Y').' to '.$lease->ends_on->format('M j, Y').'.';
            if ($lease->renewal_offer) $response .= ' A renewal offer is available under Leases; review the new rent and dates before responding.';
            return $response;
        }
        if (str_contains($text, 'repair') || str_contains($text, 'maintenance') || str_contains($text, 'leak') || str_contains($text, 'broken')) {
            $jobs = MaintenanceRequest::where('tenant_id', $user->id)->whereNot('status', 'completed')->latest()->get();
            if ($jobs->isEmpty()) return 'You have no open repairs. Use Repairs → New request to add photos and a preferred visit time. If there is immediate danger, contact local emergency services first.';
            return 'You have '.$jobs->count().' open repair request(s). Latest: '.$jobs->first()->title.' — '.str_replace('_', ' ', $jobs->first()->status).'. Open the job for visit details and safe-waiting guidance.';
        }
        if (str_contains($text, 'notice') || str_contains($text, 'building')) {
            $notice = Notice::where('organization_id', $user->organization_id)->latest('published_at')->first();
            return $notice ? 'Latest notice — '.$notice->title.': '.$notice->body : 'There are no current building notices.';
        }

        return "I can check your rent balance, lease dates, open repairs, and building notices. Try “What is my balance?” or “When does my lease end?” For anything account-specific beyond that, your property manager can help.";
    }

    private function askProvider(string $provider, string $key, string $context, string $message): string
    {
        $system = 'You are a concise, careful tenant support assistant. Use only this account context: '.$context;
        $response = match ($provider) {
            'openai' => Http::withToken($key)->timeout(25)->post('https://api.openai.com/v1/chat/completions', [
                'model' => 'gpt-4o-mini', 'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $message]], 'max_tokens' => 350,
            ]),
            'anthropic' => Http::withHeaders(['x-api-key' => $key, 'anthropic-version' => '2023-06-01'])->timeout(25)->post('https://api.anthropic.com/v1/messages', [
                'model' => 'claude-3-5-haiku-latest', 'max_tokens' => 350, 'system' => $system, 'messages' => [['role' => 'user', 'content' => $message]],
            ]),
            'gemini' => Http::timeout(25)->post('https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key='.urlencode($key), [
                'systemInstruction' => ['parts' => [['text' => $system]]], 'contents' => [['parts' => [['text' => $message]]]],
            ]),
            default => throw new \InvalidArgumentException('Unsupported provider'),
        };
        $response->throw();

        return match ($provider) {
            'openai' => $response->json('choices.0.message.content'),
            'anthropic' => $response->json('content.0.text'),
            'gemini' => $response->json('candidates.0.content.parts.0.text'),
        };
    }
}
