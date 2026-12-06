<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('complaint_tickets', function (Blueprint $table) {
            $table->foreignId('ticket_service_id')->nullable()->constrained('ticket_services')->nullOnDelete();
            $table->foreignId('ticket_category_id')->nullable()->constrained('ticket_categories')->nullOnDelete();
            $table->foreignId('ticket_bidang_id')->nullable()->constrained('ticket_bidang')->nullOnDelete();
            $table->decimal('sla_respond_hours', 8, 2)->nullable();
            $table->decimal('sla_resolve_hours', 8, 2)->nullable();
            $table->timestamp('first_response_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
        });

        $service = DB::table('ticket_services')->where('slug', 'integral')->value('id');
        if (!$service) {
            $service = DB::table('ticket_services')->insertGetId(['slug' => 'integral', 'name' => 'Integral', 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('complaint_tickets')->whereNull('ticket_service_id')->update(['ticket_service_id' => $service]);
        foreach ([
            'account' => 'Akun & Login', 'attendance' => 'Presensi', 'training' => 'Jadwal & Pelaksanaan Pelatihan',
            'evaluation' => 'Evaluasi & Sertifikat', 'application' => 'Kendala Aplikasi', 'other' => 'Lainnya',
        ] as $slug => $name) {
            $category = DB::table('ticket_categories')->where('slug', $slug)->value('id');
            if (!$category) {
                $category = DB::table('ticket_categories')->insertGetId(['slug' => $slug, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
            }
            DB::table('complaint_tickets')->where('category', $slug)->update(['ticket_category_id' => $category]);
        }
    }

    public function down(): void
    {
        Schema::table('complaint_tickets', function (Blueprint $table) {
            foreach (['ticket_service_id', 'ticket_category_id', 'ticket_bidang_id'] as $column) {
                $table->dropConstrainedForeignId($column);
            }
            $table->dropColumn(['sla_respond_hours', 'sla_resolve_hours', 'first_response_at', 'resolved_at']);
        });
    }
};
