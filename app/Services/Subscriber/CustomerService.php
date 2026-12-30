<?php

namespace App\Services\Subscriber;

use App\Enums\Subscriber\CustomerGender;
use App\Enums\Subscriber\PreferredChannel;
use App\Models\Shared\Insurer;
use App\Models\Subscriber\Customer;
use App\Models\Subscriber\CustomerInsurance;
use App\Models\Subscriber\Subscriber;
use App\Models\User;
use App\Support\BusinessTime;
use App\Support\PhoneNormalizer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Customer>
     */
    public function list(User $user, array $filters): LengthAwarePaginator
    {
        $subscriber = $this->subscriberOrFail($user);

        $query = Customer::query()
            ->with(['currentInsurance.insurer', 'lastBranch'])
            ->where('subscriber_id', $subscriber->id)
            ->active()
            ->orderByDesc('id');

        if (filled($filters['q'] ?? null)) {
            $q = trim((string) $filters['q']);
            $phone = PhoneNormalizer::saudiMobile($q);
            $normalizedName = $this->normalizeArabic($q);

            $query->where(function ($builder) use ($q, $phone, $normalizedName): void {
                $builder->where('name', 'like', '%'.$q.'%')
                    ->orWhere('national_id', 'like', '%'.$q.'%');

                if ($phone !== null) {
                    $builder->orWhere('phone', 'like', '%'.$phone.'%');
                }

                if ($normalizedName !== '' && $normalizedName !== $q) {
                    $builder->orWhere('name', 'like', '%'.$normalizedName.'%');
                }
            });
        }

        if (($filters['b2b'] ?? false) === true) {
            $query->where('is_business', true);
        }

        $insurance = $filters['insurance'] ?? null;
        if (in_array($insurance, ['valid', 'expired', 'none'], true)) {
            $today = now(BusinessTime::TIMEZONE)->toDateString();

            if ($insurance === 'none') {
                $query->whereDoesntHave('insurances');
            } elseif ($insurance === 'valid') {
                $query->whereHas('currentInsurance', function ($insuranceQuery) use ($today): void {
                    $insuranceQuery
                        ->whereDate('expires_at', '>=', $today)
                        ->where(function ($starts) use ($today): void {
                            $starts->whereNull('starts_at')->orWhereDate('starts_at', '<=', $today);
                        });
                });
            } else {
                $query->whereHas('currentInsurance', function ($insuranceQuery) use ($today): void {
                    $insuranceQuery->whereDate('expires_at', '<', $today);
                });
            }
        }

        // recall_due needs prescriptions — return none until exams module exists.
        if (($filters['recall_due'] ?? false) === true) {
            $query->whereRaw('1 = 0');
        }

        return $query->paginate(perPage: (int) ($filters['per_page'] ?? 25));
    }

    public function show(User $user, Customer $customer): Customer
    {
        $this->assertOwns($user, $customer);

        $customer->load(['currentInsurance.insurer', 'lastBranch', 'insurances.insurer']);
        $customer->loadCount('prescriptions');

        $lastExam = $customer->prescriptions()
            ->orderByDesc('examined_at')
            ->orderByDesc('id')
            ->first();

        $customer->setAttribute('last_exam_at', $lastExam?->examined_at);
        $customer->setAttribute('visits_count', (int) $customer->prescriptions_count);

        return $customer;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): Customer
    {
        $subscriber = $this->subscriberOrFail($user);
        $phone = $this->normalizedUniquePhone($subscriber, (string) $data['phone']);

        return DB::transaction(function () use ($user, $subscriber, $data, $phone): Customer {
            $customer = Customer::query()->create([
                'subscriber_id' => $subscriber->id,
                'name' => $data['name'],
                'phone' => $phone,
                'national_id' => $data['national_id'] ?? null,
                'birth_date' => $data['birth_date'] ?? null,
                'gender' => isset($data['gender']) ? CustomerGender::from((string) $data['gender']) : null,
                'preferred_channel' => PreferredChannel::from((string) ($data['preferred_channel'] ?? PreferredChannel::Whatsapp->value)),
                'is_business' => (bool) ($data['is_business'] ?? false),
                'vat_number' => $data['vat_number'] ?? null,
                'cr_number' => $data['cr_number'] ?? null,
                'address' => $data['address'] ?? null,
                'marketing_consent' => (bool) ($data['marketing_consent'] ?? false),
                'health_data_consent' => (bool) ($data['health_data_consent'] ?? false),
            ]);

            $this->syncInsurance($customer, $data);

            return $this->show($user, $customer);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, Customer $customer, array $data): Customer
    {
        $this->assertOwns($user, $customer);
        $subscriber = $this->subscriberOrFail($user);

        return DB::transaction(function () use ($user, $subscriber, $customer, $data): Customer {
            if (array_key_exists('phone', $data)) {
                $customer->phone = $this->normalizedUniquePhone($subscriber, (string) $data['phone'], $customer->id);
            }

            $customer->fill([
                'name' => $data['name'] ?? $customer->name,
                'national_id' => array_key_exists('national_id', $data) ? $data['national_id'] : $customer->national_id,
                'birth_date' => array_key_exists('birth_date', $data) ? $data['birth_date'] : $customer->birth_date,
                'gender' => array_key_exists('gender', $data)
                    ? ($data['gender'] !== null ? CustomerGender::from((string) $data['gender']) : null)
                    : $customer->gender,
                'preferred_channel' => isset($data['preferred_channel'])
                    ? PreferredChannel::from((string) $data['preferred_channel'])
                    : $customer->preferred_channel,
                'is_business' => array_key_exists('is_business', $data) ? (bool) $data['is_business'] : $customer->is_business,
                'vat_number' => array_key_exists('vat_number', $data) ? $data['vat_number'] : $customer->vat_number,
                'cr_number' => array_key_exists('cr_number', $data) ? $data['cr_number'] : $customer->cr_number,
                'address' => array_key_exists('address', $data) ? $data['address'] : $customer->address,
                'marketing_consent' => array_key_exists('marketing_consent', $data)
                    ? (bool) $data['marketing_consent']
                    : $customer->marketing_consent,
                'health_data_consent' => array_key_exists('health_data_consent', $data)
                    ? (bool) $data['health_data_consent']
                    : $customer->health_data_consent,
            ]);

            $customer->save();

            if (array_key_exists('insurer_id', $data)) {
                $this->syncInsurance($customer, $data);
            }

            return $this->show($user, $customer->fresh() ?? $customer);
        });
    }

    public function archive(User $user, Customer $customer): void
    {
        $this->assertOwns($user, $customer);

        $customer->forceFill([
            'archived_at' => now(),
        ])->save();
    }

    /**
     * @return array{exists: bool, customer: Customer|null}
     */
    public function lookupByPhone(User $user, string $phone): array
    {
        $subscriber = $this->subscriberOrFail($user);
        $normalized = PhoneNormalizer::saudiMobile($phone);

        if ($normalized === null || ! preg_match('/^5\d{8}$/', $normalized)) {
            return ['exists' => false, 'customer' => null];
        }

        $customer = Customer::query()
            ->with(['currentInsurance.insurer'])
            ->where('subscriber_id', $subscriber->id)
            ->where('phone', $normalized)
            ->active()
            ->first();

        return [
            'exists' => $customer !== null,
            'customer' => $customer,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncInsurance(Customer $customer, array $data): void
    {
        if (! filled($data['insurer_id'] ?? null)) {
            return;
        }

        $insurerId = (int) $data['insurer_id'];

        if (! Insurer::query()->whereKey($insurerId)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages([
                'insurer_id' => ['The selected insurer is invalid.'],
            ]);
        }

        CustomerInsurance::query()->create([
            'customer_id' => $customer->id,
            'insurer_id' => $insurerId,
            'policy_no' => (string) $data['policy_no'],
            'member_no' => $data['member_no'] ?? null,
            'class' => $data['class'] ?? null,
            'optical_cap' => isset($data['optical_cap']) ? (int) $data['optical_cap'] : null,
            'starts_at' => $data['starts_at'] ?? null,
            'expires_at' => $data['expires_at'],
        ]);
    }

    private function normalizedUniquePhone(Subscriber $subscriber, string $phone, ?int $ignoreId = null): string
    {
        $normalized = PhoneNormalizer::saudiMobile($phone);

        if ($normalized === null || ! preg_match('/^5\d{8}$/', $normalized)) {
            throw ValidationException::withMessages([
                'phone' => ['The phone must be a valid Saudi mobile number (5xxxxxxxx).'],
            ]);
        }

        $exists = Customer::query()
            ->where('subscriber_id', $subscriber->id)
            ->where('phone', $normalized)
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'phone' => ['A customer with this phone already exists for this shop.'],
            ]);
        }

        return $normalized;
    }

    private function normalizeArabic(string $value): string
    {
        $map = [
            'أ' => 'ا',
            'إ' => 'ا',
            'آ' => 'ا',
            'ة' => 'ه',
            'ى' => 'ي',
        ];

        return strtr($value, $map);
    }

    private function assertOwns(User $user, Customer $customer): void
    {
        $subscriber = $this->subscriberOrFail($user);

        if ((int) $customer->subscriber_id !== (int) $subscriber->id || $customer->archived_at !== null) {
            abort(404);
        }
    }

    private function subscriberOrFail(User $user): Subscriber
    {
        $subscriber = $user->subscriber;

        if ($subscriber === null) {
            throw ValidationException::withMessages([
                'subscriber' => ['Subscriber context is missing.'],
            ]);
        }

        return $subscriber;
    }
}
