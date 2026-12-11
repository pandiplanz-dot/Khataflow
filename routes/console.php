<?php

use App\Models\Company;
use App\Services\Ledger;
use App\Services\PaymentReminders;
use App\Services\PermissionSyncer;
use App\Services\RecurringInvoiceService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('khataflow:sync-permissions', function (PermissionSyncer $syncer) {
    $result = $syncer->sync();
    $this->info("Permissions synced: {$result['created']} added, {$result['removed']} removed. Admin roles updated.");
})->purpose('Sync permissions from config/khataflow.php and give Admin roles every permission');

Artisan::command('khataflow:rebuild-ledger {company? : Company id; all companies when left out}', function (Ledger $ledger) {
    $companies = Company::query()->when($this->argument('company'), fn ($q, $id) => $q->whereKey($id))->get();
    foreach ($companies as $company) {
        $count = $ledger->rebuild($company);
        $this->info("{$company->name}: {$count} documents posted.");
    }
})->purpose('Re-post every document to the ledger (journal entries are rebuilt from invoices, bills, payments and expenses)');

Artisan::command('khataflow:run-recurring {--date= : Treat this date (Y-m-d) as today}', function (RecurringInvoiceService $service) {
    $today = $this->option('date') ? Carbon::parse($this->option('date')) : today();
    $result = $service->runDue($today);
    $this->info("Recurring invoices: {$result['created']} created, {$result['failed']} failed.");
})->purpose('Create the invoices that recurring profiles have due');

// Run "php artisan schedule:work" (or a Windows Task Scheduler / cron entry for schedule:run) for these.
Schedule::command('khataflow:run-recurring')->dailyAt('06:00')->withoutOverlapping();

Artisan::command('khataflow:send-reminders {--date= : Treat this date (Y-m-d) as today}', function (PaymentReminders $reminders) {
    $today = $this->option('date') ? Carbon::parse($this->option('date')) : today();
    $result = $reminders->runDue($today);
    $this->info("Payment reminders: {$result['sent']} sent, {$result['skipped']} skipped (no email), {$result['failed']} failed.");
})->purpose('Email payment reminders for unpaid invoices, following each company\'s reminder rules');

Schedule::command('khataflow:send-reminders')->dailyAt('09:00')->withoutOverlapping();
