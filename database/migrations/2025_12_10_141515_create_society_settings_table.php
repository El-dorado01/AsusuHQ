<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('society_settings', function (Blueprint $table) {
            $table->id();$table->foreignId('society_id')->unique()->constrained()->onDelete('cascade');
            $table->decimal('contribution_amount', 10, 2)->default(0.00);
            $table->enum('frequency', ['weekly', 'monthly', 'quarterly'])->default('monthly');
            $table->enum('payout_cycle', ['rotating', 'fixed'])->default('rotating');
            $table->decimal('late_fee', 10, 2)->default(0.00);
            $table->json('rotation_queue')->nullable(); // Array of user IDs for rotation   
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('society_settings');
    }
};
