<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('late_registrations', function (Blueprint $table): void {
            $table->id();
            $table->string('surname', 80);
            $table->string('first_name', 80);
            $table->string('last_name', 80)->nullable();
            $table->string('reg_no', 80)->unique();
            $table->string('email', 190);
            $table->string('payment_receipt_path');
            $table->string('status', 30)->default('pending')->index();
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reviewed_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('late_registrations');
    }
};
