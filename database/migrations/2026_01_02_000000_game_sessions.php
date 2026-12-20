<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('room_members', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->index('room_id');
        });
        Schema::create('rematches', function (Blueprint $table) {
            $table->foreignId('room_id')->primary()->constrained()->cascadeOnDelete();
            $table->foreignId('next_id')->constrained('rooms')->cascadeOnDelete();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('rematches');
        Schema::dropIfExists('room_members');
    }
};
