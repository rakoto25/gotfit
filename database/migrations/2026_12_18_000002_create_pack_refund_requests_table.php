<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pack_refund_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pack_id')->constrained('packs')->cascadeOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason');
            $table->string('status', 20)->default('pending')->index();
            $table->decimal('retention_rate', 5, 2)->default(0.50);
            $table->unsignedBigInteger('refund_amount')->nullable();
            $table->unsignedBigInteger('retained_amount')->nullable();
            $table->string('stripe_refund_id')->nullable()->unique();
            $table->text('admin_note')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['pack_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pack_refund_requests');
    }
};
