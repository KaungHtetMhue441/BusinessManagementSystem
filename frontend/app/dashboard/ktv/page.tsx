import type { Metadata } from "next";
import { RoomBoard } from "@/components/ktv/room-board";

export const metadata: Metadata = { title: "KTV" };

export default function KtvPage() {
  return <RoomBoard />;
}
