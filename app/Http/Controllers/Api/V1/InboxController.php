<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Service\V1\EventPublisher;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

class InboxController extends Controller
{
    private function inbox(Request $request): Builder
    {
        return DB::table('event_recipients')->where('user_id', $request->user()->id);
    }

    public function index(Request $request): JsonResponse
    {
        $rows = $this->inbox($request)->join('hospital_events as e', 'e.id', '=', 'event_recipients.event_id')
            ->join('event_types as t', 't.id', '=', 'e.event_type_id')
            ->select(['event_recipients.id', 'read_at', 'e.title', 'e.body', 'e.month', 'e.published_at', 't.name as type'])
            ->orderByDesc('event_recipients.id')->paginate(20);

        foreach ($rows as $row) {
            $row->published_at = Carbon::parse($row->published_at, 'UTC')->toIso8601String();
        }

        return response()->json(['data' => $rows->items(), 'last_page' => $rows->lastPage(), ...$this->summary($request)])->header('Cache-Control', 'private, no-store');
    }

    private function summary(Request $request): array
    {
        return ['unread' => $this->inbox($request)->whereNull('read_at')->count(), 'push_enabled' => EventPublisher::pushEnabled()];
    }

    public function unread(Request $request): JsonResponse
    {
        return response()->json($this->summary($request))->header('Cache-Control', 'private, no-store');
    }

    public function read(Request $request, int $notification): JsonResponse
    {
        $row = $this->inbox($request)->where('id', $notification);
        abort_unless($row->exists(), 404);
        $row->whereNull('read_at')->update(['read_at' => now()]);

        return $this->unread($request);
    }

    public function readAll(Request $request): JsonResponse
    {
        $through = $request->validate(['through' => ['required', 'integer', 'min:1']])['through'];
        $this->inbox($request)->where('id', '<=', $through)->whereNull('read_at')->update(['read_at' => now()]);

        return $this->unread($request);
    }

    private function sessionId(Request $request): int
    {
        $token = $request->user()->currentAccessToken();
        abort_unless($token instanceof PersonalAccessToken, 403);

        return $token->getKey();
    }

    public function register(Request $request): JsonResponse
    {
        abort_unless(EventPublisher::pushEnabled(), 409, 'Push indisponível.');
        $token = $request->validate(['token' => ['required', 'string', 'max:255', 'regex:/^(?:Expo|Exponent)PushToken\[[a-zA-Z0-9_-]+\]$/D']])['token'];
        $session = $this->sessionId($request);
        $hash = hash('sha256', $token);
        DB::transaction(function () use ($request, $session, $token, $hash): void {
            $device = DB::table('push_devices')->where('fingerprint', $hash)->lockForUpdate()->first();
            if ($device && (int) $device->access_token_id === $session) {
                return;
            }
            if ($device && $device->access_token_id > $session) {
                abort(409, 'Aparelho vinculado a uma sessão mais recente.');
            }
            DB::table('push_devices')->where('fingerprint', $hash)->orWhere('access_token_id', $session)->delete();
            DB::table('push_devices')->insert(['access_token_id' => $session, 'fingerprint' => $hash, 'token' => Crypt::encryptString($token), 'user_id' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
        });

        return response()->json(['success' => true]);
    }

    public function unregister(Request $request): JsonResponse
    {
        DB::table('push_devices')->where('access_token_id', $this->sessionId($request))->delete();

        return response()->json(['success' => true]);
    }
}
