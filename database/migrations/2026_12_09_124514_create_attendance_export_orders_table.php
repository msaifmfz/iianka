<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_export_orders', function (Blueprint $table): void {
            $table->unsignedInteger('id')->primary();
            $table->json('ordered_ids');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_export_orders');
    }
};
