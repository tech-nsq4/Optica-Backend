<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE invoices MODIFY issued_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP');
        }

        DB::table('invoices')
            ->orderBy('id')
            ->select(['id', 'created_at', 'issued_at'])
            ->chunkById(200, function ($rows): void {
                foreach ($rows as $row) {
                    if ($row->created_at === null || $row->issued_at === null) {
                        continue;
                    }

                    $createdAt = strtotime((string) $row->created_at);
                    $issuedAt = strtotime((string) $row->issued_at);

                    if ($createdAt === false || $issuedAt === false) {
                        continue;
                    }

                    if (($issuedAt - $createdAt) >= 30 * 60) {
                        DB::table('invoices')->where('id', $row->id)->update([
                            'issued_at' => $row->created_at,
                        ]);
                    }
                }
            });
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE invoices MODIFY issued_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');
        }
    }
};
