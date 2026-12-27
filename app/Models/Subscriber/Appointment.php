<?php

namespace App\Models\Subscriber;

use App\Enums\Subscriber\AppointmentStatus;
use App\Enums\Subscriber\AppointmentType;
use App\Models\User;
use Database\Factories\Subscriber\AppointmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

#[Fillable([
    'subscriber_id',
    'branch_id',
    'customer_id',
    'examiner_id',
    'type',
    'starts_at',
    'duration_min',
    'status',
    'order_id',
    'reminder_sent_at',
    'send_reminder',
    'notes',
])]
class Appointment extends Model
{
    /** @use HasFactory<AppointmentFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => AppointmentType::class,
            'starts_at' => 'datetime',
            'duration_min' => 'integer',
            'status' => AppointmentStatus::class,
            'reminder_sent_at' => 'datetime',
            'send_reminder' => 'boolean',
        ];
    }

    protected static function newFactory(): AppointmentFactory
    {
        return AppointmentFactory::new();
    }

    public function endsAt(): Carbon
    {
        return $this->starts_at->copy()->addMinutes((int) $this->duration_min);
    }

    /**
     * @return BelongsTo<Subscriber, $this>
     */
    public function subscriber(): BelongsTo
    {
        return $this->belongsTo(Subscriber::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function examiner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'examiner_id');
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
