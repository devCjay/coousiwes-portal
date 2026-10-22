<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tickets', 'ticket_tag')) {
            Schema::table('tickets', function (Blueprint $table): void {
                $table->string('ticket_tag', 80)->nullable()->unique()->after('serial_number');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tickets', 'ticket_tag')) {
            Schema::table('tickets', function (Blueprint $table): void {
                $table->dropUnique(['ticket_tag']);
                $table->dropColumn('ticket_tag');
            });
        }
    }
};
