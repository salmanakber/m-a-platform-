<?php

/**
 * ONE-TIME installer for hosts without SSH (Plesk / Hosttech).
 *
 * Upload this file into the live Laravel /public folder, then open:
 *
 *   https://nachfolge-experten.ch/install-once.php?key=NeInstall9xK2
 *
 * Optional:
 *   &seed=1     also run database seeders (usually NOT needed on live)
 *   &relink=1   only relink expert logins ↔ profiles by e-mail (no migrate)
 *
 * DELETE this file immediately after a successful run.
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$secret = 'NeInstall9xK2';

header('Content-Type: text/html; charset=utf-8');

if (! isset($_GET['key']) || ! hash_equals($secret, (string) $_GET['key'])) {
    http_response_code(403);
    echo '<h1>Forbidden</h1><p>Invalid install key.</p>';
    exit;
}

define('LARAVEL_START', microtime(true));

require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

$withSeed = isset($_GET['seed']) && (string) $_GET['seed'] === '1';
$relinkOnly = isset($_GET['relink']) && (string) $_GET['relink'] === '1';

echo '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><title>Install</title>';
echo '<style>body{font-family:system-ui,sans-serif;max-width:900px;margin:2rem auto;padding:0 1rem;background:#0b1f2e;color:#e8f2f8}';
echo 'pre{background:#07131d;color:#c8f0c0;padding:1rem;overflow:auto;border:1px solid #1e3a4f}';
echo 'h1{font-size:1.4rem}.ok{color:#7dffa0}.warn{color:#ffd27d}.err{color:#ff8f8f}</style></head><body>';
echo '<h1>nachfolge-experten.ch — Database + cache install</h1>';
echo '<pre>';

try {
    echo "DB connection check...\n";
    DB::connection()->getPdo();
    echo "OK — connected.\n\n";

    if ($relinkOnly) {
        echo "Mode: relink-only (expert logins ↔ profiles by e-mail)\n\n";
        echo "Running: php artisan experts:relink-users\n";
        $relink = Artisan::call('experts:relink-users');
        echo Artisan::output();
        echo "relink exit code: {$relink}\n\n";
        Artisan::call('view:clear');
        echo Artisan::output();
        echo "<span class=\"ok\">DONE — expert profiles re-linked. Experts can open /expert/profil again.</span>\n";
        echo "\nDELETE public/install-once.php NOW for security.\n";
        echo '</pre>';
        echo '<p class="warn"><strong>Delete this file from the server immediately after success.</strong></p>';
        echo '</body></html>';
        exit;
    }

    echo "Schema before migrate:\n";
    echo '  events: '.(Schema::hasTable('events') ? 'EXISTS' : 'MISSING')."\n";
    echo '  rankings: '.(Schema::hasTable('rankings') ? 'EXISTS' : 'MISSING')."\n";
    echo '  experts.professional_group: '.(Schema::hasColumn('experts', 'professional_group') ? 'EXISTS' : 'MISSING')."\n";
    echo '  experts.equity_capital: '.(Schema::hasColumn('experts', 'equity_capital') ? 'EXISTS' : 'MISSING')."\n";
    echo '  experts.crawl_import_articles: '.(Schema::hasColumn('experts', 'crawl_import_articles') ? 'EXISTS' : 'MISSING')."\n";
    echo '  invoice_products: '.(Schema::hasTable('invoice_products') ? 'EXISTS' : 'MISSING')."\n";
    echo '  expert_cvs: '.(Schema::hasTable('expert_cvs') ? 'EXISTS' : 'MISSING')."\n";
    echo '  promotion_prices: '.(Schema::hasTable('promotion_prices') ? 'EXISTS' : 'MISSING')."\n";
    echo '  events.is_top_event: '.(Schema::hasTable('events') && Schema::hasColumn('events', 'is_top_event') ? 'EXISTS' : 'MISSING')."\n";
    echo '  events.canton_id: '.(Schema::hasTable('events') && Schema::hasColumn('events', 'canton_id') ? 'EXISTS' : 'MISSING')."\n\n";

    echo "Running: php artisan migrate --force\n";
    $migrate = Artisan::call('migrate', ['--force' => true]);
    echo Artisan::output();
    echo "migrate exit code: {$migrate}\n\n";

    echo "Upserting e-mail templates (safe)…\n";
    $mailSeed = Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\EmailTemplateSeeder', '--force' => true]);
    echo Artisan::output();
    echo "email template seed exit: {$mailSeed}\n\n";

    echo "Upserting invoice products + promotion prices (safe)…\n";
    $prodSeed = Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\InvoiceProductSeeder', '--force' => true]);
    echo Artisan::output();
    echo "invoice product seed exit: {$prodSeed}\n";
    $priceSeed = Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\PromotionPriceSeeder', '--force' => true]);
    echo Artisan::output();
    echo "promotion price seed exit: {$priceSeed}\n\n";

    if ($withSeed) {
        echo "Running: php artisan db:seed --force\n";
        $seed = Artisan::call('db:seed', ['--force' => true]);
        echo Artisan::output();
        echo "seed exit code: {$seed}\n\n";
    } else {
        echo "Skipping full seeders (safe default). Add &seed=1 only if you need them.\n\n";
    }

    $investorFile = null;
    foreach ([
        __DIR__.'/../storage/app/imports/investoren.xlsx',
        __DIR__.'/../storage/app/imports/Investoren und Kaufinteressenten.xlsx',
    ] as $candidate) {
        if (is_file($candidate)) {
            $investorFile = $candidate;
            break;
        }
    }
    if ($investorFile) {
        echo "Importing Investoren list…\n";
        $inv = Artisan::call('import:investors', ['--file' => $investorFile]);
        echo Artisan::output();
        echo "investor import exit: {$inv}\n\n";
    } else {
        echo "Investoren file not on server yet (storage/app/imports/investoren.xlsx). Skip investor import.\n\n";
    }

    echo "Relinking expert logins to profiles (by e-mail)…\n";
    $relink = Artisan::call('experts:relink-users');
    echo Artisan::output();
    echo "relink exit code: {$relink}\n\n";

    echo "Clearing caches (config / cache / view / route)…\n";
    Artisan::call('config:clear');
    echo Artisan::output();
    Artisan::call('cache:clear');
    echo Artisan::output();
    Artisan::call('view:clear');
    echo Artisan::output();
    Artisan::call('route:clear');
    echo Artisan::output();
    echo "caches cleared.\n";

    // Compiled Blade can survive on some hosts — remove compiled views explicitly.
    $compiled = __DIR__.'/../storage/framework/views';
    if (is_dir($compiled)) {
        $removed = 0;
        foreach (glob($compiled.'/*.php') ?: [] as $file) {
            if (@unlink($file)) {
                $removed++;
            }
        }
        echo "Removed {$removed} compiled Blade file(s).\n";
    }

    echo "\nSchema after migrate:\n";
    echo '  events: '.(Schema::hasTable('events') ? 'EXISTS' : 'MISSING')."\n";
    echo '  rankings: '.(Schema::hasTable('rankings') ? 'EXISTS' : 'MISSING')."\n";
    echo '  experts.professional_group: '.(Schema::hasColumn('experts', 'professional_group') ? 'EXISTS' : 'MISSING')."\n";
    echo '  experts.equity_capital: '.(Schema::hasColumn('experts', 'equity_capital') ? 'EXISTS' : 'MISSING')."\n";
    echo '  experts.crawl_import_articles: '.(Schema::hasColumn('experts', 'crawl_import_articles') ? 'EXISTS' : 'MISSING')."\n";
    echo '  invoice_products: '.(Schema::hasTable('invoice_products') ? 'EXISTS' : 'MISSING')."\n";
    echo '  expert_cvs: '.(Schema::hasTable('expert_cvs') ? 'EXISTS' : 'MISSING')."\n";
    echo '  promotion_prices: '.(Schema::hasTable('promotion_prices') ? 'EXISTS' : 'MISSING')."\n";
    echo '  events.is_top_event: '.(Schema::hasTable('events') && Schema::hasColumn('events', 'is_top_event') ? 'EXISTS' : 'MISSING')."\n";
    echo '  events.canton_id: '.(Schema::hasTable('events') && Schema::hasColumn('events', 'canton_id') ? 'EXISTS' : 'MISSING')."\n";

    $okEvents = Schema::hasTable('events');
    $okRankings = Schema::hasTable('rankings');

    if ($okEvents && $okRankings) {
        echo "\n<span class=\"ok\">DONE — events + rankings ready. Homepage Blade cache cleared.</span>\n";
        echo "<span class=\"ok\">Open https://nachfolge-experten.ch/ — then DELETE this install file.</span>\n";
    } else {
        echo "\n<span class=\"err\">ERROR — missing tables. Upload latest /database/migrations (incl. rankings), then run again.</span>\n";
        if (! $okEvents) {
            echo "<span class=\"err\">  → events table missing</span>\n";
        }
        if (! $okRankings) {
            echo "<span class=\"err\">  → rankings table missing</span>\n";
        }
    }

    echo "\nDELETE public/install-once.php NOW for security.\n";
} catch (Throwable $e) {
    echo '<span class="err">ERROR: '.htmlspecialchars($e->getMessage())."</span>\n";
    echo htmlspecialchars($e->getTraceAsString());
}

echo '</pre>';
echo '<p class="warn"><strong>Delete this file from the server immediately after success.</strong></p>';
echo '</body></html>';
