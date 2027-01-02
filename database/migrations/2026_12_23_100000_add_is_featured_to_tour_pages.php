<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** "Feature on the home page": ticked packages fill the Featured Packages section (up to 3). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tour_pages', function (Blueprint $table) {
            $table->boolean('is_featured')->default(false)->after('is_published');
        });
    }

    public function down(): void
    {
        Schema::table('tour_pages', function (Blueprint $table) {
            $table->dropColumn('is_featured');
        });
    }
};
