<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Where each lead came from: the ?s= / utm_source tag (first and latest), the landing
     * page and the external referrer host. All nullable; old leads stay null ("direct").
     */
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->string('source_first', 40)->nullable()->after('referral_code');
            $table->string('source_last', 40)->nullable()->after('source_first');
            $table->string('landing_path')->nullable()->after('source_last');
            $table->string('referrer_host')->nullable()->after('landing_path');
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropColumn(['source_first', 'source_last', 'landing_path', 'referrer_host']);
        });
    }
};
