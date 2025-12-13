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
        Schema::table('society_ledgers', function (Blueprint $table) {
            $table->boolean('waived')->default(false)->after('description');
            $table->foreignId('waived_by')->nullable()->constrained('users')->after('waived');
            $table->timestamp('waived_at')->nullable()->after('waived_by');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('society_ledgers', function (Blueprint $table) {
            $table->dropColumn(['waived', 'waived_by', 'waived_at']);
        });
    }
};
