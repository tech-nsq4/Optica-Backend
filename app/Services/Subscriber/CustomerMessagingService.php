<?php

namespace App\Services\Subscriber;

use App\Contracts\Messaging\MessageGateway;
use App\Enums\Subscriber\InvoiceType;
use App\Enums\Subscriber\PreferredChannel;
use App\Models\Subscriber\Appointment;
use App\Models\Subscriber\Customer;
use App\Models\Subscriber\Invoice;
use App\Models\Subscriber\NotificationLog;
use App\Models\Subscriber\Order;
use App\Models\Subscriber\Subscriber;
use App\Models\Subscriber\SubscriberSetting;
use App\Support\BusinessTime;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class CustomerMessagingService
{
    public function __construct(
        private MessageGateway $gateway,
        private SettingsService $settingsService,
    ) {}

    /**
     * @return array{channel: string, template: string, log: NotificationLog}
     */
    public function notifyAppointmentReminder(Appointment $appointment): array
    {
        $appointment->loadMissing(['customer', 'subscriber', 'branch', 'examiner']);

        $customer = $appointment->customer;
        $subscriber = $appointment->subscriber;

        if ($customer === null || $subscriber === null) {
            throw ValidationException::withMessages([
                'appointment' => ['Appointment customer is required to send a reminder.'],
            ]);
        }

        $this->settingsService->ensureDefaults($subscriber);

        $templateKey = 'appointment_reminder';
        $template = $this->resolveTemplate($subscriber, $templateKey);

        if (! ($template['enabled'] ?? false)) {
            throw ValidationException::withMessages([
                'template' => ['Appointment reminders are disabled in shop settings.'],
            ]);
        }

        $startsAt = $appointment->starts_at;
        $body = $this->renderTemplate((string) ($template['template'] ?? ''), [
            'الاسم' => $customer->name,
            'الفرع' => $appointment->branch?->name ?? '',
            'التاريخ' => $startsAt?->toDateString() ?? '',
            'الوقت' => $startsAt?->format('H:i') ?? '',
            'الأخصائي' => $appointment->examiner?->name ?? '',
            'رابط' => '',
            'name' => $customer->name,
            'branch' => $appointment->branch?->name ?? '',
            'date' => $startsAt?->toDateString() ?? '',
            'time' => $startsAt?->format('H:i') ?? '',
            'examiner' => $appointment->examiner?->name ?? '',
        ]);

        return $this->dispatch(
            $subscriber,
            $customer,
            $this->resolveChannel($customer),
            $templateKey,
            $body,
            [
                'appointment_id' => $appointment->id,
                'starts_at' => $startsAt?->toIso8601String(),
            ],
        );
    }

    /**
     * @return array{channel: string, template: string, log: NotificationLog}
     */
    public function notifyAnnualExamReminder(
        Customer $customer,
        Subscriber $subscriber,
        ?string $bookingUrl = null,
    ): array {
        $this->settingsService->ensureDefaults($subscriber);

        $templateKey = 'annual_exam_reminder';
        $template = $this->resolveTemplate($subscriber, $templateKey);

        if (! ($template['enabled'] ?? false)) {
            throw ValidationException::withMessages([
                'template' => ['Annual exam reminders are disabled in shop settings.'],
            ]);
        }

        $body = $this->renderTemplate((string) ($template['template'] ?? ''), [
            'الاسم' => $customer->name,
            'رابط_الحجز' => $bookingUrl ?? '',
            'name' => $customer->name,
            'booking_url' => $bookingUrl ?? '',
        ]);

        return $this->dispatch(
            $subscriber,
            $customer,
            $this->resolveChannel($customer),
            $templateKey,
            $body,
            ['booking_url' => $bookingUrl],
        );
    }

    /**
     * @return array{channel: string, template: string, log: NotificationLog}
     */
    public function notifyOrderReady(Order $order): array
    {
        $order->loadMissing(['customer', 'subscriber', 'branch']);

        $customer = $order->customer;
        $subscriber = $order->subscriber;

        if ($customer === null || $subscriber === null) {
            throw ValidationException::withMessages([
                'order' => ['Order customer is required to send a notification.'],
            ]);
        }

        $this->settingsService->ensureDefaults($subscriber);

        $templateKey = 'order_ready';
        $template = $this->resolveTemplate($subscriber, $templateKey);

        if (! ($template['enabled'] ?? false)) {
            throw ValidationException::withMessages([
                'template' => ['Order ready messages are disabled in shop settings.'],
            ]);
        }

        $channel = $this->resolveChannel($customer);
        $balance = number_format($order->balanceDue() / 100, 2);

        $body = $this->renderTemplate((string) ($template['template'] ?? ''), [
            'الاسم' => $customer->name,
            'المحل' => $subscriber->name,
            'الفرع' => $order->branch?->name ?? '',
            'المبلغ' => $balance,
            'رقم_الطلب' => $order->number,
            'name' => $customer->name,
            'shop' => $subscriber->name,
            'branch' => $order->branch?->name ?? '',
            'balance' => $balance,
            'order_number' => $order->number,
        ]);

        return $this->assertSent($this->dispatch(
            $subscriber,
            $customer,
            $channel,
            $templateKey,
            $body,
            [
                'order_id' => $order->id,
                'order_number' => $order->number,
            ],
        ));
    }

    /**
     * @return array{channel: string, template: string, log: NotificationLog}
     */
    public function sendOrderMessage(Order $order, string $message): array
    {
        $order->loadMissing(['customer', 'subscriber']);

        if ($order->customer === null || $order->subscriber === null) {
            throw ValidationException::withMessages([
                'order' => ['Order customer is required to send a notification.'],
            ]);
        }

        return $this->assertSent($this->dispatch(
            $order->subscriber,
            $order->customer,
            $this->resolveChannel($order->customer),
            'order_custom',
            $message,
            [
                'order_id' => $order->id,
                'order_number' => $order->number,
            ],
        ));
    }

    /**
     * @return array{channel: string, template: string, log: NotificationLog}
     */
    public function sendInvoice(Invoice $invoice): array
    {
        $invoice->loadMissing(['customer', 'subscriber']);

        $customer = $invoice->customer;
        $subscriber = $invoice->subscriber;

        if ($customer === null || $subscriber === null) {
            throw ValidationException::withMessages([
                'invoice' => ['Invoice customer is required to send it.'],
            ]);
        }

        $lines = [
            'مرحبًا '.$customer->name.'، '.$invoice->type->labelAr().' رقم '.$invoice->number.' من '.$subscriber->name.' بتاريخ '
                .($invoice->issued_at?->copy()->timezone(BusinessTime::TIMEZONE)->format('Y-m-d') ?? '').'.',
            'الإجمالي شامل الضريبة: '.$this->formatSar((int) $invoice->total).'.',
        ];

        if ($invoice->type !== InvoiceType::Credit) {
            if ((int) $invoice->insurance_share > 0) {
                $lines[] = 'على التأمين: '.$this->formatSar((int) $invoice->insurance_share).'.';
            }

            $lines[] = 'المدفوع: '.$this->formatSar((int) $invoice->paid).'.';

            if ($invoice->balanceDue() > 0) {
                $lines[] = 'المتبقي: '.$this->formatSar($invoice->balanceDue()).'.';
            }
        }

        return $this->assertSent($this->dispatch(
            $subscriber,
            $customer,
            $this->resolveChannel($customer),
            'invoice',
            implode("\n", $lines),
            [
                'invoice_id' => $invoice->id,
                'invoice_number' => $invoice->number,
            ],
        ));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{channel: string, template: string, log: NotificationLog}
     */
    public function dispatch(
        Subscriber $subscriber,
        Customer $customer,
        string $channel,
        string $template,
        string $body,
        array $payload = [],
    ): array {
        if (! in_array($channel, [PreferredChannel::Whatsapp->value, PreferredChannel::Sms->value], true)) {
            throw ValidationException::withMessages([
                'channel' => ['Only WhatsApp and SMS channels are supported.'],
            ]);
        }

        $phone = (string) $customer->phone;

        if ($phone === '') {
            throw ValidationException::withMessages([
                'phone' => ['Customer phone is required.'],
            ]);
        }

        $log = NotificationLog::query()->create([
            'subscriber_id' => $subscriber->id,
            'customer_id' => $customer->id,
            'channel' => $channel,
            'template' => $template,
            'payload' => array_merge($payload, [
                'to' => $phone,
                'body' => $body,
            ]),
            'status' => 'pending',
        ]);

        $result = $this->gateway->send($channel, $phone, $body, [
            'subscriber_id' => $subscriber->id,
            'customer_id' => $customer->id,
            'template' => $template,
            'notification_log_id' => $log->id,
        ]);

        if ($result['ok']) {
            $log->forceFill([
                'status' => 'sent',
                'provider_ref' => $result['provider_ref'],
                'sent_at' => now(),
                'error' => null,
            ])->save();
        } else {
            $log->forceFill([
                'status' => 'failed',
                'provider_ref' => $result['provider_ref'],
                'error' => $result['error'] ?? 'send_failed',
            ])->save();

            Log::warning('subscriber.message.failed', [
                'notification_log_id' => $log->id,
                'channel' => $channel,
                'error' => $result['error'],
            ]);
        }

        return [
            'channel' => $channel,
            'template' => $template,
            'log' => $log->fresh(),
        ];
    }

    /**
     * The attempt stays in the notification log, but the sender must not be told it went out.
     *
     * @param  array{channel: string, template: string, log: NotificationLog}  $result
     * @return array{channel: string, template: string, log: NotificationLog}
     */
    private function assertSent(array $result): array
    {
        if ($result['log']->status === 'failed') {
            throw ValidationException::withMessages([
                'message' => ['The message could not be delivered.'],
            ]);
        }

        return $result;
    }

    private function formatSar(int $halalas): string
    {
        return number_format($halalas / 100, 2).' ر.س';
    }

    /**
     * @return array{enabled: bool, template: string}
     */
    private function resolveTemplate(Subscriber $subscriber, string $key): array
    {
        $row = SubscriberSetting::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('key', SubscriberSetting::KEY_MESSAGES)
            ->value('value');

        $messages = is_array($row) ? $row : [];
        $template = $messages[$key] ?? null;

        if (! is_array($template)) {
            $defaults = (array) config('subscriber_settings.defaults.messages.'.$key, []);

            return [
                'enabled' => (bool) ($defaults['enabled'] ?? true),
                'template' => (string) ($defaults['template'] ?? ''),
            ];
        }

        return [
            'enabled' => (bool) ($template['enabled'] ?? false),
            'template' => (string) ($template['template'] ?? ''),
        ];
    }

    private function resolveChannel(Customer $customer): string
    {
        if ($customer->preferred_channel === PreferredChannel::Sms) {
            return PreferredChannel::Sms->value;
        }

        return PreferredChannel::Whatsapp->value;
    }

    /**
     * @param  array<string, string|int|float|null>  $vars
     */
    private function renderTemplate(string $template, array $vars): string
    {
        $body = $template !== ''
            ? $template
            : 'مرحبًا {الاسم}، نظارتك جاهزة للاستلام في {المحل}. رقم الطلب {رقم_الطلب}.';

        foreach ($vars as $key => $value) {
            $body = str_replace('{'.$key.'}', (string) $value, $body);
        }

        return $body;
    }
}
