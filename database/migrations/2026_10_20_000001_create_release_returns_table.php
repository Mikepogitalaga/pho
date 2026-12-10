<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('release_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('release_id')->constrained()->restrictOnDelete();
            $table->foreignId('release_item_id')->constrained()->restrictOnDelete();
            $table->integer('quantity');
            $table->string('action');
            $table->text('reason')->nullable();
            $table->uuid('operation_token')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
            $table->unique(
                ['release_id', 'operation_token', 'release_item_id'],
                'release_returns_token_item_unique'
            );
            $table->index(['release_id', 'release_item_id']);
        });

        DB::table('releases')
            ->where('status', 'Returned')
            ->orderBy('id')
            ->each(function (object $release): void {
                $releaseItems = DB::table('release_items')
                    ->where('release_id', $release->id)
                    ->orderBy('id')
                    ->get();

                foreach ($releaseItems as $releaseItem) {
                    $now = now();

                    DB::table('release_returns')->insert([
                        'release_id' => $release->id,
                        'release_item_id' => $releaseItem->id,
                        'quantity' => (int) $releaseItem->quantity_released,
                        'action' => 'legacy_return',
                        'reason' => 'Migrated from the previous full-release Returned status.',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }

                $newStatus = $releaseItems->isNotEmpty() ? 'Released/Returned' : 'Released';
                DB::table('releases')->where('id', $release->id)->update([
                    'status' => $newStatus,
                    'updated_at' => now(),
                ]);

                DB::table('audit_logs')->insert([
                    'user_name' => 'System',
                    'action' => 'legacy_return_migrated',
                    'module' => 'Release',
                    'record_id' => $release->id,
                    'record_label' => $release->release_number,
                    'changes' => json_encode([
                        'status' => ['old' => 'Returned', 'new' => $newStatus],
                        'returned_quantities' => $releaseItems->mapWithKeys(
                            fn (object $line): array => [$line->id => (int) $line->quantity_released]
                        ),
                    ]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('release_returns');
    }
};
