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
        Schema::create('shipping_labels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('easypost_shipment_id')->unique();
            $table->string('easypost_rate_id');
            $table->string('status');
            $table->string('service');
            $table->decimal('rate_amount', 10, 2);
            $table->string('currency', 3);
            $table->string('tracking_code')->nullable();
            $table->json('from_address');
            $table->json('to_address');
            $table->json('parcel');
            $table->text('label_url')->nullable();
            $table->string('label_path')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('shipping_labels');
    }
};
