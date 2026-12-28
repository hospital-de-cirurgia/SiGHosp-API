<?php

namespace App\Jobs;

use App\Service\V1\EventPublisher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class DeliverEventPush implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $deliveryId) {}

    /** A reserva expira mesmo se o worker parar durante uma tentativa. */
    public function handle(): void
    {
        if (! EventPublisher::pushEnabled()) {
            return;
        }
        $claimed = DB::table('notification_deliveries')->where('id', $this->deliveryId)
            ->whereIn('status', ['pending', 'receipt'])->where('next_at', '<=', now())
            ->update(['next_at' => now()->addMinutes(3), 'attempts' => DB::raw('attempts + 1'), 'updated_at' => now()]);
        if (! $claimed) {
            return;
        }
        $item = DB::table('notification_deliveries as n')->join('event_recipients as r', 'r.id', '=', 'n.recipient_id')
            ->join('push_devices as d', function ($join): void {
                $join->on('d.id', '=', 'n.device_id')->on('d.user_id', '=', 'r.user_id');
            })
            ->join('personal_access_tokens as s', 's.id', '=', 'd.access_token_id')
            ->where('n.id', $this->deliveryId)->where('s.expires_at', '>', now())
            ->where('s.created_at', '>', now()->subMinutes(config('sanctum.expiration')))
            ->first(['d.token', 'n.device_id', 'n.status', 'n.ticket', 'n.attempts', 'n.created_at']);
        if (! $item || $item->attempts > 5 || $item->created_at < now()->subHours(22)->toDateTimeString()) {
            $this->finish('failed');

            return;
        }
        $receipt = $item->status === 'receipt';
        $path = $receipt ? 'getReceipts' : 'send';
        $payload = $receipt ? ['ids' => [$item->ticket]] : [[
            'to' => Crypt::decryptString($item->token),
            'title' => 'SIGHosp',
            'body' => 'Há um novo comunicado. Abra o aplicativo para consultar.',
            'data' => ['screen' => 'inbox'],
            'channelId' => 'events', 'ttl' => 3600,
        ]];
        try {
            $response = Http::asJson()->acceptJson()->withToken(config('services.expo.token'))->connectTimeout(5)->timeout(15)
                ->post('https://exp.host/--/api/v2/push/'.$path, $payload);
        } catch (ConnectionException) {
            $this->retryLater($item);

            return;
        }
        if ($response->serverError() || $response->status() === 429) {
            $this->retryLater($item);

            return;
        }
        if (! $response->successful()) {
            Log::warning('Push recusado pela Expo.', ['delivery' => $this->deliveryId, 'http' => $response->status(), 'error' => $response->json('errors.0.code')]);
            $this->finish('failed');

            return;
        }
        $data = $response->json('data') ?? [];
        $result = $data[$receipt ? $item->ticket : 0] ?? null;
        if (! $result || ($result['details']['error'] ?? null) === 'MessageRateExceeded') {
            $this->retryLater($item);

            return;
        }
        if (($result['status'] ?? null) !== 'ok') {
            Log::warning('Push não entregue.', ['delivery' => $this->deliveryId, 'etapa' => $path, 'error' => $result['details']['error'] ?? null]);
            $this->finish('failed');
            if (($result['details']['error'] ?? null) === 'DeviceNotRegistered') {
                DB::table('push_devices')->where('id', $item->device_id)->delete();
            }

            return;
        }
        if ($receipt) {
            $this->finish('accepted');

            return;
        }
        if (empty($result['id'])) {
            $this->finish('failed');

            return;
        }
        $this->finish('receipt', ['ticket' => $result['id'], 'attempts' => 0, 'next_at' => now()->addMinutes(15)]);
    }

    private function retryLater(object $item): void
    {
        if ($item->attempts >= 5) {
            $this->finish('failed');

            return;
        }
        $this->finish($item->status, ['next_at' => now()->addMinutes(2 ** $item->attempts)]);
    }

    private function finish(string $status, array $fields = []): void
    {
        DB::table('notification_deliveries')->where('id', $this->deliveryId)->update(['status' => $status, 'updated_at' => now(), ...$fields]);
    }
}
