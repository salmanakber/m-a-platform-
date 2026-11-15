<?php

use App\Models\InvoiceProduct;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expert_offices', function (Blueprint $table) {
            if (! Schema::hasColumn('expert_offices', 'is_complimentary')) {
                $table->boolean('is_complimentary')->default(false)->after('sort_order');
            }
            if (! Schema::hasColumn('expert_offices', 'billing_status')) {
                $table->string('billing_status', 32)->default('active')->after('is_complimentary');
            }
            if (! Schema::hasColumn('expert_offices', 'invoice_id')) {
                $table->foreignId('invoice_id')->nullable()->after('billing_status')
                    ->constrained('invoices')->nullOnDelete();
            }
        });

        Schema::table('articles', function (Blueprint $table) {
            if (! Schema::hasColumn('articles', 'is_complimentary')) {
                $table->boolean('is_complimentary')->default(false)->after('blocked_by');
            }
            if (! Schema::hasColumn('articles', 'invoice_id')) {
                $table->foreignId('invoice_id')->nullable()->after('is_complimentary')
                    ->constrained('invoices')->nullOnDelete();
            }
        });

        foreach ([
            [
                'sku' => 'office-extra-2',
                'name' => 'Zusätzlicher Standort (2.)',
                'description' => 'Zweiter Standort — 10 CHF / Monat.',
                'unit_price' => 10,
                'sort_order' => 190,
            ],
            [
                'sku' => 'office-extra',
                'name' => 'Zusätzlicher Standort (ab 3.)',
                'description' => 'Jeder weitere Standort ab dem 3. — 5 CHF / Monat.',
                'unit_price' => 5,
                'sort_order' => 191,
            ],
            [
                'sku' => 'article-extra',
                'name' => 'Zusätzlicher Fachbeitrag (ab 6.)',
                'description' => 'Die ersten 5 Fachbeiträge sind gratis. Jeder weitere — 5 CHF / Monat.',
                'unit_price' => 5,
                'sort_order' => 192,
            ],
        ] as $row) {
            InvoiceProduct::query()->updateOrCreate(
                ['sku' => $row['sku']],
                [
                    'name' => $row['name'],
                    'description' => $row['description'],
                    'unit_price' => $row['unit_price'],
                    'currency' => 'CHF',
                    'billing_period' => 'monthly',
                    'is_active' => true,
                    'sort_order' => $row['sort_order'],
                ]
            );
        }

        // Grandfather existing data: first office free, extras active without back-billing.
        $expertIds = DB::table('expert_offices')->distinct()->pluck('expert_id');
        foreach ($expertIds as $expertId) {
            $offices = DB::table('expert_offices')
                ->where('expert_id', $expertId)
                ->orderByDesc('is_primary')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(['id']);
            foreach ($offices as $i => $office) {
                DB::table('expert_offices')->where('id', $office->id)->update([
                    'is_complimentary' => $i === 0,
                    'billing_status' => 'active',
                ]);
            }
        }

        $articleExpertIds = DB::table('articles')->distinct()->pluck('expert_id');
        foreach ($articleExpertIds as $expertId) {
            $articles = DB::table('articles')
                ->where('expert_id', $expertId)
                ->orderBy('id')
                ->get(['id']);
            foreach ($articles as $i => $article) {
                DB::table('articles')->where('id', $article->id)->update([
                    'is_complimentary' => $i < 5,
                ]);
            }
        }
    }

    public function down(): void
    {
        InvoiceProduct::query()
            ->whereIn('sku', ['office-extra-2', 'office-extra', 'article-extra'])
            ->delete();

        Schema::table('articles', function (Blueprint $table) {
            if (Schema::hasColumn('articles', 'invoice_id')) {
                $table->dropConstrainedForeignId('invoice_id');
            }
            if (Schema::hasColumn('articles', 'is_complimentary')) {
                $table->dropColumn('is_complimentary');
            }
        });

        Schema::table('expert_offices', function (Blueprint $table) {
            if (Schema::hasColumn('expert_offices', 'invoice_id')) {
                $table->dropConstrainedForeignId('invoice_id');
            }
            if (Schema::hasColumn('expert_offices', 'billing_status')) {
                $table->dropColumn('billing_status');
            }
            if (Schema::hasColumn('expert_offices', 'is_complimentary')) {
                $table->dropColumn('is_complimentary');
            }
        });
    }
};
