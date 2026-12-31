<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CompanionStatus;
use App\Enums\RoomStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Models\Companion;
use App\Models\KtvCompanionEntry;
use App\Models\KtvRoom;
use App\Models\KtvSession;
use App\Models\KtvSessionRoom;
use App\Services\KtvService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * KTV: the room board, sessions, and room/companion setup.
 */
class KtvController extends Controller
{
    public function __construct(private KtvService $ktv) {}

    public function rooms(): JsonResponse
    {
        $rooms = KtvRoom::query()->orderBy('name')->with(['sessionRooms' => fn ($query) => $query->whereNull('ended_at')->with('session.order:id,number')])->get();

        return response()->json(['data' => $rooms->map(function (KtvRoom $room) {
            $open = $room->sessionRooms->first();

            return [
                ...$room->only(['id', 'name', 'hourly_rate', 'status']),
                'open_session' => $open ? [
                    ...$open->only(['id', 'started_at', 'hourly_rate', 'ktv_session_id']),
                    'order_id' => $open->session->order_id,
                    'order_number' => $open->session->order?->number,
                ] : null,
            ];
        })]);
    }

    public function storeRoom(Request $request): JsonResponse
    {
        $room = KtvRoom::create($request->validate([
            'name' => ['required', 'string', 'max:50', 'unique:ktv_rooms'],
            'hourly_rate' => ['required', 'decimal:0,2', 'min:0', 'max:999999'],
            'status' => ['sometimes', Rule::enum(RoomStatus::class)->except(RoomStatus::Occupied)],
        ]));

        return response()->json(['data' => $room->only(['id', 'name', 'hourly_rate', 'status'])], 201);
    }

    public function updateRoom(Request $request, KtvRoom $room): JsonResponse
    {
        $room = $this->ktv->updateRoom($room, $request->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('ktv_rooms')->ignore($room)],
            'hourly_rate' => ['required', 'decimal:0,2', 'min:0', 'max:999999'],
            'status' => ['sometimes', Rule::enum(RoomStatus::class)->except(RoomStatus::Occupied)],
        ]));

        return response()->json(['data' => $room->only(['id', 'name', 'hourly_rate', 'status'])]);
    }

    public function companions(): JsonResponse
    {
        return response()->json(['data' => Companion::orderBy('name')->get(['id', 'name', 'phone', 'hourly_rate', 'status'])]);
    }

    public function sessions(Request $request): JsonResponse
    {
        $data = $request->validate(['date' => ['sometimes', 'date_format:Y-m-d']]);
        $date = $data['date'] ?? now('Asia/Kuala_Lumpur')->toDateString();
        $start = CarbonImmutable::createFromFormat('!Y-m-d', $date, 'Asia/Kuala_Lumpur')->utc();
        $end = $start->addDay();

        $sessions = KtvSession::query()
            ->where('started_at', '>=', $start)
            ->where('started_at', '<', $end)
            ->with(['order:id,number,total', 'rooms.room:id,name', 'companionEntries'])
            ->orderByDesc('started_at')
            ->get();

        return response()->json(['data' => $sessions->map(fn (KtvSession $session) => [
            'id' => $session->id,
            'order_id' => $session->order_id,
            'order_number' => $session->order?->number,
            'status' => $session->status->value,
            'started_at' => $session->started_at,
            'ended_at' => $session->ended_at,
            'order_total' => $session->order?->total ?? '0.00',
            'rooms' => $session->rooms->pluck('room.name')->filter()->unique()->values(),
            'companion_count' => $session->companionEntries->whereNull('voided_at')->count(),
        ])]);
    }

    public function storeCompanion(Request $request): JsonResponse
    {
        $companion = Companion::create($request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'hourly_rate' => ['required', 'decimal:0,2', 'min:0', 'max:999999'],
        ]));

        return response()->json(['data' => $companion->only(['id', 'name', 'phone', 'hourly_rate', 'status'])], 201);
    }

    public function updateCompanion(Request $request, Companion $companion): JsonResponse
    {
        $companion->update($request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'hourly_rate' => ['required', 'decimal:0,2', 'min:0', 'max:999999'],
            'status' => ['required', Rule::enum(CompanionStatus::class)],
        ]));

        return response()->json(['data' => $companion->only(['id', 'name', 'phone', 'hourly_rate', 'status'])]);
    }

    public function open(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ktv_room_id' => ['required', 'integer', 'exists:ktv_rooms,id'],
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')->whereNull('deleted_at')],
        ]);

        $session = $this->ktv->open($request->user(), $data);

        return response()->json(['data' => $this->sessionData($session)], 201);
    }

    public function show(KtvSession $session): JsonResponse
    {
        return response()->json(['data' => $this->sessionData($session)]);
    }

    public function addCompanion(Request $request, KtvSession $session): JsonResponse
    {
        $data = $request->validate([
            'companion_id' => ['required', 'integer', Rule::exists('companions', 'id')->where('status', CompanionStatus::Active->value)],
            'hours' => ['required', 'decimal:0,2', 'gt:0', 'max:24'],
        ]);

        $entry = $this->ktv->addCompanion($request->user(), $session, $data['companion_id'], (string) $data['hours']);

        return response()->json(['data' => $entry->only(['id', 'companion_id', 'hours', 'hourly_rate', 'amount'])], 201);
    }

    public function voidCompanion(KtvCompanionEntry $entry): JsonResponse
    {
        $this->ktv->voidCompanion($entry);

        return response()->json(['data' => $entry->only(['id', 'voided_at'])]);
    }

    public function switchRoom(Request $request, KtvSession $session): JsonResponse
    {
        $data = $request->validate(['ktv_room_id' => ['required', 'integer', 'exists:ktv_rooms,id']]);
        $this->ktv->switchRoom($session, $data['ktv_room_id']);

        return response()->json(['data' => $this->sessionData($session)]);
    }

    public function close(KtvSession $session): OrderResource
    {
        $order = $this->ktv->close($session);

        return new OrderResource($order->loadMissing(['customer', 'items.unit', 'createdBy', 'payments.method', 'creditApprovals', 'ktvSession']));
    }

    /**
     * @return array<string, mixed>
     */
    private function sessionData(KtvSession $session): array
    {
        $session->loadMissing(['order', 'rooms.room', 'companionEntries.companion']);

        return [
            ...$session->only(['id', 'order_id', 'status', 'started_at', 'ended_at']),
            'order_number' => $session->order?->number,
            'rooms' => $session->rooms->map(fn (KtvSessionRoom $room) => [
                ...$room->only(['id', 'ktv_room_id', 'hourly_rate', 'started_at', 'ended_at', 'billed_minutes']),
                'room' => $room->room?->name,
            ]),
            'companions' => $session->companionEntries->map(fn (KtvCompanionEntry $entry) => [
                ...$entry->only(['id', 'companion_id', 'hours', 'hourly_rate', 'amount', 'voided_at']),
                'companion' => $entry->companion?->name,
            ]),
        ];
    }
}
