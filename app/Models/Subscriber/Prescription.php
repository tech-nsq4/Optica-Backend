<?php

namespace App\Models\Subscriber;

use App\Enums\Subscriber\PrescriptionStatus;
use App\Enums\Subscriber\PrescriptionType;
use App\Models\User;
use Database\Factories\Subscriber\PrescriptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'subscriber_id',
    'branch_id',
    'customer_id',
    'examiner_id',
    'appointment_id',
    'amended_from_id',
    'type',
    'status',
    'needs_glasses',
    'od_sph',
    'od_cyl',
    'od_axis',
    'od_add',
    'od_prism',
    'od_base',
    'od_va',
    'os_sph',
    'os_cyl',
    'os_axis',
    'os_add',
    'os_prism',
    'os_base',
    'os_va',
    'pd_far',
    'pd_near',
    'pd_od',
    'pd_os',
    'iop_od',
    'iop_os',
    'k_readings',
    'cl_bc',
    'cl_dia',
    'cl_brand',
    'notes',
    'amend_reason',
    'examined_at',
])]
class Prescription extends Model
{
    /** @use HasFactory<PrescriptionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => PrescriptionType::class,
            'status' => PrescriptionStatus::class,
            'needs_glasses' => 'boolean',
            'od_sph' => 'decimal:2',
            'od_cyl' => 'decimal:2',
            'od_axis' => 'integer',
            'od_add' => 'decimal:2',
            'od_prism' => 'decimal:2',
            'os_sph' => 'decimal:2',
            'os_cyl' => 'decimal:2',
            'os_axis' => 'integer',
            'os_add' => 'decimal:2',
            'os_prism' => 'decimal:2',
            'pd_far' => 'decimal:2',
            'pd_near' => 'decimal:2',
            'pd_od' => 'decimal:2',
            'pd_os' => 'decimal:2',
            'iop_od' => 'decimal:2',
            'iop_os' => 'decimal:2',
            'cl_bc' => 'decimal:2',
            'cl_dia' => 'decimal:2',
            'examined_at' => 'datetime',
        ];
    }

    protected static function newFactory(): PrescriptionFactory
    {
        return PrescriptionFactory::new();
    }

    public function odSummary(): string
    {
        return $this->eyeSummary('od');
    }

    public function osSummary(): string
    {
        return $this->eyeSummary('os');
    }

    /**
     * Frozen copy of the prescription kept on a lab order, so later edits to the customer file never change it.
     *
     * @return array{id: int, type: string|null, type_label: string|null, examined_at: string|null, examiner: array{id: int, name: string}|null, od: array<string, mixed>, os: array<string, mixed>, pd_far: float|null, pd_near: float|null, pd_od: float|null, pd_os: float|null, notes: string|null}
     */
    public function snapshot(): array
    {
        $number = fn (mixed $value): ?float => $value === null ? null : (float) $value;
        $eye = fn (string $side): array => [
            'sph' => $number($this->{$side.'_sph'}),
            'cyl' => $number($this->{$side.'_cyl'}),
            'axis' => $this->{$side.'_axis'},
            'add' => $number($this->{$side.'_add'}),
            'prism' => $number($this->{$side.'_prism'}),
            'base' => $this->{$side.'_base'},
            'va' => $this->{$side.'_va'},
            'summary' => $this->eyeSummary($side),
        ];

        return [
            'id' => $this->id,
            'type' => $this->type?->value,
            'type_label' => $this->type?->labelAr(),
            'examined_at' => $this->examined_at?->toIso8601String(),
            'examiner' => $this->examiner === null ? null : ['id' => $this->examiner->id, 'name' => $this->examiner->name],
            'od' => $eye('od'),
            'os' => $eye('os'),
            'pd_far' => $number($this->pd_far),
            'pd_near' => $number($this->pd_near),
            'pd_od' => $number($this->pd_od),
            'pd_os' => $number($this->pd_os),
            'notes' => $this->notes,
        ];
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
     * @return BelongsTo<Appointment, $this>
     */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /**
     * @return BelongsTo<Prescription, $this>
     */
    public function amendedFrom(): BelongsTo
    {
        return $this->belongsTo(Prescription::class, 'amended_from_id');
    }

    /**
     * @return HasMany<Prescription, $this>
     */
    public function amendments(): HasMany
    {
        return $this->hasMany(Prescription::class, 'amended_from_id');
    }

    /**
     * @return HasOne<Order, $this>
     */
    public function order(): HasOne
    {
        return $this->hasOne(Order::class);
    }

    /**
     * @return HasOne<ExamFollowUp, $this>
     */
    public function followUp(): HasOne
    {
        return $this->hasOne(ExamFollowUp::class);
    }

    private function eyeSummary(string $eye): string
    {
        $sph = $this->{$eye.'_sph'};
        $cyl = $this->{$eye.'_cyl'};
        $axis = $this->{$eye.'_axis'};
        $add = $this->{$eye.'_add'};

        $parts = [];

        if ($sph !== null) {
            $parts[] = $this->formatSigned((float) $sph);
        }

        if ($cyl !== null) {
            $cylPart = $this->formatSigned((float) $cyl);
            if ($axis !== null) {
                $cylPart .= ' × '.(int) $axis;
            }
            $parts[] = $cylPart;
        }

        if ($add !== null) {
            $parts[] = 'ADD '.$this->formatSigned((float) $add);
        }

        return $parts === [] ? '—' : implode(' / ', $parts);
    }

    private function formatSigned(float $value): string
    {
        $formatted = number_format(abs($value), 2, '.', '');

        if ($value > 0) {
            return '+'.$formatted;
        }

        if ($value < 0) {
            return '−'.$formatted;
        }

        return $formatted;
    }
}
