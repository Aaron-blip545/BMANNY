<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Services\FollowUpReminderService;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Production scheduler: creates a notification once a scheduled follow-up is due.
Schedule::call(fn () => app(FollowUpReminderService::class)->sendDueReminders())->everyMinute();

// Release expired 48-hour ingredient holds and expire overdue quotations.
Schedule::call(fn () => \App\Services\InventoryService::releaseExpiredReservations())->everyFiveMinutes();
Schedule::call(fn () => \App\Models\Quotation::expireOverdue())->everyFiveMinutes();
