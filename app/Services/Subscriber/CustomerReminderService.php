<?php

namespace App\Services\Subscriber;

use App\Enums\Shared\SubscriberStatus;
use App\Enums\Subscriber\AppointmentStatus;
use App\Enums\Subscriber\PrescriptionStatus;
use App\Models\Subscriber\Appointment;
use App\Models\Subscriber\Customer;
use App\Models\Subscriber\NotificationLog;
use App\Models\Subscriber\Prescription;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\SubscriberSetting;
use App\Support\BusinessTime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class CustomerReminderService
{
    public function __construct(
        private CustomerMessagingService $messagingService,
        private SettingsService $settingsService,
    ) {}

    /**
     * @return array{appointments: int, annual_exams: int}
     */
    public function sendDueReminders(?Carbon $now = null): array
    {
        $now ??= now();

        return [
            'appointments' => $this->sendAppointmentReminders($now),
            'annual_exams' => $this->sendAnnualExamReminders($now),
        ];
    }

    public function sendAppointmentReminders(Carbon $now): int
    {
        $windowStart = $now->copy()->setTimezone(BusinessTime::TIMEZONE);
        $windowEnd = $windowStart->copy()->addDay();

        $appointments = Appointment::query()
            ->with(['customer', 'subscriber', 'branch', 'examiner'])
            ->where('send_reminder', true)
            ->whereNull('reminder_sent_at')
            ->where('status', AppointmentStatus::Booked->value)
            ->whereBetween('starts_at', [$windowStart, $windowEnd])
            ->orderBy('id')
            ->limit(200)
            ->get();

        $sent = 0;

        foreach ($appointments as $appointment) {
            try {
                $this->messagingService->notifyAppointmentReminder($appointment);
                $appointment->forceFill(['reminder_sent_at' => $now])->save();
                $sent++;
            } catch (ValidationException $e) {
                Log::info('subscriber.reminder.appointment_skipped', [
                    'appointment_id' => $appointment->id,
                    'errors' => $e->errors(),
                ]);
            } catch (\Throwable $e) {
                Log::warning('subscriber.reminder.appointment_failed', [
                    'appointment_id' => $appointment->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $sent;
    }

    public function sendAnnualExamReminders(Carbon $now): int
    {
        $subscribers = Subscriber::query()
            ->whereIn('status', [
                SubscriberStatus::Active->value,
                SubscriberStatus::Trial->value,
                SubscriberStatus::PastDue->value,
            ])
            ->orderBy('id')
            ->limit(100)
            ->get();

        $sent = 0;

        foreach ($subscribers as $subscriber) {
            $this->settingsService->ensureDefaults($subscriber);
            $sales = $this->salesSettings($subscriber);
            $days = (int) ($sales['exam_reminder_days'] ?? 365);

            if ($days < 1) {
                continue;
            }

            $cutoff = $now->copy()->subDays($days)->toDateString();
            $domain = (string) config('subscriber_settings.booking_domain', 'opticflow.sa');
            $bookingUrl = 'https://'.$subscriber->slug.'.'.$domain;

            $customerIds = Prescription::query()
                ->select('customer_id')
                ->selectRaw('MAX(examined_at) as last_exam_at')
                ->where('subscriber_id', $subscriber->id)
                ->where('status', PrescriptionStatus::Final->value)
                ->whereNotNull('examined_at')
                ->groupBy('customer_id')
                ->havingRaw('MAX(examined_at) <= ?', [$cutoff.' 23:59:59'])
                ->pluck('customer_id');

            if ($customerIds->isEmpty()) {
                continue;
            }

            $customers = Customer::query()
                ->where('subscriber_id', $subscriber->id)
                ->whereIn('id', $customerIds)
                ->whereNull('archived_at')
                ->orderBy('id')
                ->limit(100)
                ->get();

            foreach ($customers as $customer) {
                $alreadySent = NotificationLog::query()
                    ->where('subscriber_id', $subscriber->id)
                    ->where('customer_id', $customer->id)
                    ->where('template', 'annual_exam_reminder')
                    ->where('status', 'sent')
                    ->where('sent_at', '>=', $now->copy()->subDays($days))
                    ->exists();

                if ($alreadySent) {
                    continue;
                }

                try {
                    $this->messagingService->notifyAnnualExamReminder($customer, $subscriber, $bookingUrl);
                    $sent++;
                } catch (ValidationException $e) {
                    Log::info('subscriber.reminder.annual_skipped', [
                        'customer_id' => $customer->id,
                        'errors' => $e->errors(),
                    ]);
                } catch (\Throwable $e) {
                    Log::warning('subscriber.reminder.annual_failed', [
                        'customer_id' => $customer->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        return $sent;
    }

    /**
     * @return array<string, mixed>
     */
    private function salesSettings(Subscriber $subscriber): array
    {
        $value = SubscriberSetting::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('key', SubscriberSetting::KEY_SALES)
            ->value('value');

        return is_array($value) ? $value : [];
    }
}
