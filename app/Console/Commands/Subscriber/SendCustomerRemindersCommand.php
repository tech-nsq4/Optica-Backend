<?php

namespace App\Console\Commands\Subscriber;

use App\Services\Subscriber\CustomerReminderService;
use Illuminate\Console\Command;

class SendCustomerRemindersCommand extends Command
{
    protected $signature = 'subscriber:send-reminders';

    protected $description = 'Send due appointment and annual eye-exam reminders';

    public function handle(CustomerReminderService $reminderService): int
    {
        $result = $reminderService->sendDueReminders();

        $this->info(sprintf(
            'Reminders sent: appointments=%d annual_exams=%d',
            $result['appointments'],
            $result['annual_exams'],
        ));

        return self::SUCCESS;
    }
}
