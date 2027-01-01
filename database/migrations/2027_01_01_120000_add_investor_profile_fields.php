<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('experts', function (Blueprint $table) {
            if (! Schema::hasColumn('experts', 'public_name_visible')) {
                $table->boolean('public_name_visible')->default(true)->after('is_public');
            }
            if (! Schema::hasColumn('experts', 'investor_search_region')) {
                $table->text('investor_search_region')->nullable()->after('equity_capital');
            }
            if (! Schema::hasColumn('experts', 'investor_search_industry')) {
                $table->text('investor_search_industry')->nullable()->after('investor_search_region');
            }
            if (! Schema::hasColumn('experts', 'investor_budget')) {
                $table->text('investor_budget')->nullable()->after('investor_search_industry');
            }
            if (! Schema::hasColumn('experts', 'location_scope')) {
                $table->string('location_scope', 20)->default('switzerland')->after('investor_budget');
            }
        });
    }

    public function down(): void
    {
        Schema::table('experts', function (Blueprint $table) {
            foreach (['public_name_visible', 'investor_search_region', 'investor_search_industry', 'investor_budget', 'location_scope'] as $column) {
                if (Schema::hasColumn('experts', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
