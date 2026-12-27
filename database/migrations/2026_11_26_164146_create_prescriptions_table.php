<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prescriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscriber_id')->constrained('subscribers')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('examiner_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('appointment_id')->nullable()->constrained('appointments')->nullOnDelete();
            $table->foreignId('amended_from_id')->nullable()->constrained('prescriptions')->nullOnDelete();
            $table->string('type', 30);
            $table->string('status', 20)->default('draft');

            $table->decimal('od_sph', 5, 2)->nullable();
            $table->decimal('od_cyl', 5, 2)->nullable();
            $table->unsignedSmallInteger('od_axis')->nullable();
            $table->decimal('od_add', 5, 2)->nullable();
            $table->decimal('od_prism', 5, 2)->nullable();
            $table->string('od_base', 20)->nullable();
            $table->string('od_va', 20)->nullable();

            $table->decimal('os_sph', 5, 2)->nullable();
            $table->decimal('os_cyl', 5, 2)->nullable();
            $table->unsignedSmallInteger('os_axis')->nullable();
            $table->decimal('os_add', 5, 2)->nullable();
            $table->decimal('os_prism', 5, 2)->nullable();
            $table->string('os_base', 20)->nullable();
            $table->string('os_va', 20)->nullable();

            $table->decimal('pd_far', 5, 2)->nullable();
            $table->decimal('pd_near', 5, 2)->nullable();
            $table->decimal('pd_od', 5, 2)->nullable();
            $table->decimal('pd_os', 5, 2)->nullable();

            $table->decimal('iop_od', 5, 2)->nullable();
            $table->decimal('iop_os', 5, 2)->nullable();
            $table->string('k_readings', 120)->nullable();
            $table->decimal('cl_bc', 5, 2)->nullable();
            $table->decimal('cl_dia', 5, 2)->nullable();
            $table->string('cl_brand', 80)->nullable();

            $table->text('notes')->nullable();
            $table->string('amend_reason', 500)->nullable();
            $table->timestamp('examined_at')->nullable();
            $table->timestamps();

            $table->index(['subscriber_id', 'examined_at']);
            $table->index(['subscriber_id', 'status', 'examined_at']);
            $table->index(['customer_id', 'examined_at']);
            $table->index(['examiner_id', 'examined_at']);
            $table->index(['subscriber_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prescriptions');
    }
};
