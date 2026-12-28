export interface KtvRoom {
  id: number;
  name: string;
  hourly_rate: string;
  status: "available" | "occupied" | "cleaning" | "maintenance";
  open_session: { id: number; ktv_session_id: number; order_id: number; order_number: string; started_at: string; hourly_rate: string } | null;
}

export interface Companion {
  id: number;
  name: string;
  phone: string | null;
  hourly_rate: string;
  status: "active" | "inactive";
}

export interface KtvSession {
  id: number;
  order_id: number;
  order_number: string;
  status: "open" | "closed" | "cancelled";
  started_at: string;
  ended_at: string | null;
  rooms: { id: number; ktv_room_id: number; room: string; hourly_rate: string; started_at: string; ended_at: string | null; billed_minutes: number | null }[];
  companions: { id: number; companion_id: number; companion: string; hours: string; hourly_rate: string; amount: string; voided_at: string | null }[];
}
