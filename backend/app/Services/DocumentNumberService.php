<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class DocumentNumberService
{
    /**
     * Returns the next number in a series. Must be called inside a transaction.
     * The upsert takes an exclusive row lock, so two requests cannot get the same number.
     */
    public function next(string $type, string $period): int
    {
        DB::table('document_sequences')->upsert(
            [['type' => $type, 'period' => $period, 'created_at' => now(), 'updated_at' => now()]],
            ['type', 'period'],
            ['updated_at'],
        );

        $row = DB::table('document_sequences')->where(['type' => $type, 'period' => $period])->lockForUpdate()->first();
        DB::table('document_sequences')->where('id', $row->id)->increment('next_value');

        return (int) $row->next_value;
    }
}
