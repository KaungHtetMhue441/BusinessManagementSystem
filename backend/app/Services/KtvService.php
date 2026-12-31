<?php

namespace App\Services;

use App\Enums\KtvSessionStatus;
use App\Enums\LineType;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentStatus;
use App\Enums\RoomStatus;
use App\Models\Companion;
use App\Models\KtvCompanionEntry;
use App\Models\KtvRoom;
use App\Models\KtvSession;
use App\Models\KtvSessionRoom;
use App\Models\Order;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * KTV sessions: a session is one order. Room time and companion time are added
 * as order lines, then the normal checkout takes payment and credit.
 */
class KtvService
{
    public function __construct(private DocumentNumberService $numbers) {}

    /**
     * @param  array{ktv_room_id: int, customer_id?: int|null}  $data
     */
    public function open(User $actor, array $data): KtvSession
    {
        return DB::transaction(function () use ($actor, $data): KtvSession {
            $room = KtvRoom::lockForUpdate()->findOrFail($data['ktv_room_id']);

            if ($room->status !== RoomStatus::Available || $room->sessionRooms()->whereNull('ended_at')->exists()) {
                throw ValidationException::withMessages(['ktv_room_id' => "Room {$room->name} is not available."]);
            }

            $day = now('Asia/Kuala_Lumpur')->format('Ymd');
            $order = Order::create([
                'number' => sprintf('ORD-%s-%04d', $day, $this->numbers->next('order', $day)),
                'business_area' => 'ktv',
                'order_type' => OrderType::KtvSession,
                'customer_id' => $data['customer_id'] ?? null,
                'status' => OrderStatus::Open,
                'payment_status' => PaymentStatus::Unpaid,
                'idempotency_key' => (string) Str::uuid(),
                'created_by' => $actor->id,
            ]);

            $session = KtvSession::create(['order_id' => $order->id, 'status' => KtvSessionStatus::Open, 'started_at' => now()]);
            $session->rooms()->create([
                'ktv_room_id' => $room->id,
                'hourly_rate' => $room->hourly_rate,
                'started_at' => $session->started_at,
            ]);
            $room->update(['status' => RoomStatus::Occupied]);

            return $session;
        }, 3);
    }

    /**
     * A room in use keeps its status until the session ends.
     *
     * @param  array{name: string, hourly_rate: string, status?: string}  $data
     */
    public function updateRoom(KtvRoom $room, array $data): KtvRoom
    {
        return DB::transaction(function () use ($room, $data): KtvRoom {
            $room = KtvRoom::lockForUpdate()->findOrFail($room->id);

            if (isset($data['status']) && $room->sessionRooms()->whereNull('ended_at')->exists()) {
                throw ValidationException::withMessages(['status' => "Room {$room->name} is in use. Close the session first."]);
            }

            $room->update($data);

            return $room;
        }, 3);
    }

    /**
     * Ends the open room, adds the room charge line and returns the order for checkout.
     */
    public function close(KtvSession $session): Order
    {
        return DB::transaction(function () use ($session): Order {
            $session = KtvSession::lockForUpdate()->findOrFail($session->id);

            if ($session->status !== KtvSessionStatus::Open) {
                throw ValidationException::withMessages(['session' => 'This session is no longer open.']);
            }

            $order = $session->order()->lockForUpdate()->first();

            if ($order->status !== OrderStatus::Open) {
                $this->abandon($session);

                return $order;
            }

            foreach ($session->rooms()->whereNull('ended_at')->get() as $sessionRoom) {
                $this->endRoom($sessionRoom);
            }

            $session->update(['status' => KtvSessionStatus::Closed, 'ended_at' => now()]);
            $this->retotal($order);

            return $order;
        }, 3);
    }

    /**
     * Stops billing the current room and opens the next one in the same session.
     */
    public function switchRoom(KtvSession $session, int $roomId): KtvSessionRoom
    {
        return DB::transaction(function () use ($session, $roomId): KtvSessionRoom {
            $session = KtvSession::lockForUpdate()->findOrFail($session->id);

            $this->ensureOpen($session);

            $room = KtvRoom::lockForUpdate()->findOrFail($roomId);

            if ($room->status !== RoomStatus::Available || $room->sessionRooms()->whereNull('ended_at')->exists()) {
                throw ValidationException::withMessages(['ktv_room_id' => "Room {$room->name} is not available."]);
            }

            $open = $session->rooms()->whereNull('ended_at')->firstOrFail();
            $this->endRoom($open);
            $this->retotal($session->order()->lockForUpdate()->first());

            $next = $session->rooms()->create(['ktv_room_id' => $room->id, 'hourly_rate' => $room->hourly_rate, 'started_at' => now()]);
            $room->update(['status' => RoomStatus::Occupied]);

            return $next;
        }, 3);
    }

    /**
     * Books a companion for a number of hours; the charge goes on the order now.
     */
    public function addCompanion(User $actor, KtvSession $session, int $companionId, string $hours): KtvCompanionEntry
    {
        return DB::transaction(function () use ($actor, $session, $companionId, $hours): KtvCompanionEntry {
            $session = KtvSession::lockForUpdate()->findOrFail($session->id);
            $this->ensureOpen($session);

            $companion = Companion::findOrFail($companionId);
            $amount = Decimal::multiply($hours, (string) $companion->hourly_rate, 2);

            $entry = $session->companionEntries()->create([
                'companion_id' => $companion->id,
                'hours' => $hours,
                'hourly_rate' => $companion->hourly_rate,
                'amount' => $amount,
                'entered_by' => $actor->id,
            ]);

            $session->order->items()->create([
                'line_type' => LineType::Companion,
                'description' => "{$companion->name} × {$hours}h",
                'quantity' => $hours,
                'unit_price' => $companion->hourly_rate,
                'line_total' => $amount,
                'ktv_companion_entry_id' => $entry->id,
            ]);

            $this->retotal($session->order()->lockForUpdate()->first());

            return $entry;
        }, 3);
    }

    /**
     * Cancels a companion charge while the order is still open.
     */
    public function voidCompanion(KtvCompanionEntry $entry): void
    {
        DB::transaction(function () use ($entry): void {
            $entry = KtvCompanionEntry::lockForUpdate()->findOrFail($entry->id);

            if ($entry->voided_at) {
                return;
            }

            $session = $entry->session()->lockForUpdate()->first();

            if ($session->status !== KtvSessionStatus::Open) {
                throw ValidationException::withMessages(['entry' => 'Close-and-bill has already been done. Void the companion before closing the session.']);
            }

            $order = $session->order()->lockForUpdate()->first();

            if ($order->status !== OrderStatus::Open) {
                throw ValidationException::withMessages(['entry' => 'The order is already closed.']);
            }

            $entry->update(['voided_at' => now()]);
            $order->items()->where('ktv_companion_entry_id', $entry->id)->update(['voided_at' => now()]);
            $this->retotal($order);
        }, 3);
    }

    /**
     * Called by order cancellation: stop billing without charging the room.
     */
    public function abandon(KtvSession $session): void
    {
        foreach ($session->rooms()->whereNull('ended_at')->get() as $sessionRoom) {
            $sessionRoom->update(['ended_at' => now()]);
            $sessionRoom->room->update(['status' => RoomStatus::Available]);
        }

        $session->update(['status' => KtvSessionStatus::Cancelled, 'ended_at' => now()]);
    }

    /**
     * Stops the clock and puts the room charge on the order.
     */
    private function endRoom(KtvSessionRoom $sessionRoom): void
    {
        $minutes = max(1, (int) ceil($sessionRoom->started_at->diffInSeconds(now()) / 60));
        $amount = Decimal::divide(Decimal::multiply((string) $sessionRoom->hourly_rate, (string) $minutes, 4), '60', 2);

        $sessionRoom->update(['ended_at' => now(), 'billed_minutes' => $minutes]);
        $sessionRoom->room->update(['status' => RoomStatus::Available]);
        $sessionRoom->orderItems()->create([
            'order_id' => $sessionRoom->session->order_id,
            'line_type' => LineType::RoomCharge,
            'description' => "Room {$sessionRoom->room->name} · {$minutes} min",
            'quantity' => (string) $minutes,
            'unit_price' => $amount,
            'line_total' => $amount,
            'ktv_session_room_id' => $sessionRoom->id,
        ]);
    }

    private function ensureOpen(KtvSession $session): void
    {
        if ($session->status !== KtvSessionStatus::Open || $session->order()->lockForUpdate()->first()->status !== OrderStatus::Open) {
            throw ValidationException::withMessages(['session' => 'This session is no longer open.']);
        }
    }

    /**
     * Order totals always equal the sum of live lines, minus the discount.
     */
    public function retotal(Order $order): void
    {
        $subtotal = Decimal::sum($order->items()->whereNull('voided_at')->pluck('line_total'));
        $discount = (string) $order->discount;

        if (bccomp($discount, $subtotal, 2) > 0) {
            throw ValidationException::withMessages(['discount' => 'The discount is more than the subtotal. Reduce the discount first.']);
        }

        $order->update(['subtotal' => $subtotal, 'total' => bcsub($subtotal, $discount, 2)]);
    }
}
