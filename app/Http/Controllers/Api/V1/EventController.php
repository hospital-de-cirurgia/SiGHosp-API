<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveEventRequest;
use App\Models\HospitalEvent;
use App\Models\User;
use App\Service\V1\EventPublisher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Formularios\Models\Sector;

class EventController extends Controller
{
    public function __construct(private readonly EventPublisher $publisher) {}

    public function meta(): JsonResponse
    {
        return response()->json(['data' => [
            'types' => EventPublisher::manualTypes()->orderBy('id')->get(['id', 'name', 'requires_month']),
            'sectors' => Sector::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'users' => User::query()->orderBy('name')->get(['id', 'name', 'username']),
            'push_enabled' => EventPublisher::pushEnabled(),
        ]]);
    }

    public function storeType(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:90', 'unique:event_types,name'], 'requires_month' => ['required', 'boolean']]);

        return response()->json(['data' => ['id' => DB::table('event_types')->insertGetId($data), ...$data]], 201);
    }

    public function index(Request $request): JsonResponse
    {
        $totals = DB::table('event_recipients')->selectRaw('event_id, count(*) as recipients, count(read_at) as `reads`')->groupBy('event_id');
        $push = DB::table('notification_deliveries as d')->join('event_recipients as r', 'd.recipient_id', '=', 'r.id')
            ->selectRaw("r.event_id, count(*) as devices, sum(case when d.status = 'accepted' then 1 else 0 end) as accepted, sum(case when d.status = 'failed' then 1 else 0 end) as failed")->groupBy('r.event_id');
        $query = HospitalEvent::query()->leftJoin('event_types as t', 't.id', '=', 'hospital_events.event_type_id')->leftJoinSub($totals, 'totals', 'totals.event_id', '=', 'hospital_events.id')
            ->leftJoinSub($push, 'pushes', 'pushes.event_id', '=', 'hospital_events.id')
            ->leftJoin('users', 'users.id', '=', 'hospital_events.updated_by')
            ->select(['hospital_events.*', 't.code', 'users.name as last_editor', 'totals.recipients', 'totals.reads', 'pushes.devices', 'pushes.accepted', 'pushes.failed'])
            ->orderByDesc('hospital_events.updated_at')->orderByDesc('hospital_events.id');

        if (! $request->user()->isAdmin()) {
            $query->whereNull('hospital_events.source_key');
        }

        return response()->json($query->paginate(20));
    }

    public function store(SaveEventRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->publisher->draft($request->user(), $request->validated())], 201);
    }

    public function update(SaveEventRequest $request, int $event): JsonResponse
    {
        return response()->json(['data' => $this->publisher->draft($request->user(), $request->validated(), $event)]);
    }

    public function preview(HospitalEvent $event): JsonResponse
    {
        abort_unless($event->status === 'draft', 409, 'O evento já foi processado.');
        abort_unless(EventPublisher::manualTypes()->where('id', $event->event_type_id)->exists(), 409, 'Selecione um tipo de comunicado ativo.');
        $users = $this->publisher->recipients($event);

        return response()->json(['data' => ['event' => $event, 'users' => $users, 'signature' => $this->publisher->signature($event, $users)]]);
    }

    public function history(Request $request, HospitalEvent $event): JsonResponse
    {
        abort_if($event->source_key && ! $request->user()->isAdmin(), 403);
        $people = DB::table('event_recipients as r')->join('users as u', 'u.id', '=', 'r.user_id')
            ->where('r.event_id', $event->id)->orderBy('u.name')->get(['u.id', 'u.name', 'u.username', 'r.read_at']);

        return response()->json(['data' => $people]);
    }

    public function deliveries(Request $request, HospitalEvent $event): JsonResponse
    {
        abort_if($event->source_key && ! $request->user()->isAdmin(), 403);
        $data = $request->validate(['status' => ['sometimes', 'in:pending,receipt,accepted,failed,cancelled']]);
        $deliveries = DB::table('notification_deliveries as d')
            ->join('event_recipients as r', 'r.id', '=', 'd.recipient_id')
            ->where('r.event_id', $event->id)
            ->select(['d.id', 'r.user_id', 'd.status', 'd.attempts', 'd.next_at', 'd.updated_at'])
            ->orderByDesc('d.id');
        if (isset($data['status'])) {
            $deliveries->where('d.status', $data['status']);
        }

        return response()->json($deliveries->paginate(20));
    }

    public function publish(Request $request, int $event): JsonResponse
    {
        $data = $request->validate(['signature' => ['required', 'string', 'size:64'], 'scheduled_at' => ['nullable', 'date', 'after:now']]);
        $this->publisher->publish($event, $request->user(), $data['signature'], isset($data['scheduled_at']) ? Carbon::parse($data['scheduled_at'])->utc() : null);

        return response()->json(['success' => true]);
    }

    public function archive(Request $request, int $event): JsonResponse
    {
        $version = $request->validate(['version' => ['required', 'integer']])['version'];
        $updated = HospitalEvent::query()->whereKey($event)->where('version', $version)
            ->whereNull('source_key')->where('status', 'published')->update([
                'status' => 'archived',
                'version' => $version + 1,
                'archived_by' => $request->user()->id,
                'archived_at' => now(),
            ]);
        abort_unless($updated === 1, 409, 'Apenas publicações ativas podem ser arquivadas.');

        return response()->json(['success' => true]);
    }

    public function cancel(Request $request, int $event): JsonResponse
    {
        $data = $request->validate(['version' => ['required', 'integer']]);
        $this->publisher->cancel($event, $request->user(), (int) $data['version']);

        return response()->json(['success' => true]);
    }
}
