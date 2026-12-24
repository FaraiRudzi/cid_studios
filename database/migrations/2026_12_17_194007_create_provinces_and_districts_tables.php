<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('provinces')) {
            Schema::create('provinces', function (Blueprint $table) {
                $table->id();
                $table->string('name')->unique();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('districts')) {
            Schema::create('districts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('province_id')->constrained()->restrictOnDelete();
                $table->string('name');
                $table->timestamps();
                $table->unique(['province_id', 'name']);
            });
        }

        if (! Schema::hasColumn('stations', 'district_id')) {
            Schema::table('stations', function (Blueprint $table) {
                $table->foreignId('district_id')->nullable()->constrained()->restrictOnDelete();
            });
        }

        if (Schema::hasColumn('stations', 'province')) {
            $provinceNames = DB::table('stations')
                ->whereNotNull('province')
                ->where('province', '!=', '')
                ->pluck('province')
                ->map(fn (string $name): string => trim($name))
                ->filter()
                ->unique(fn (string $name): string => strtolower($name));

            foreach ($provinceNames as $provinceName) {
                DB::table('provinces')->insertOrIgnore([
                    'name' => $provinceName,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('stations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('district_id');
        });

        Schema::dropIfExists('districts');
        Schema::dropIfExists('provinces');
    }
};
