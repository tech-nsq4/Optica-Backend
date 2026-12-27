<?php

namespace Database\Seeders\Shared;

use App\Enums\Shared\PlanPricing;
use App\Models\Shared\Plan;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            [
                'name' => 'Basic',
                'name_ar' => 'أساسية',
                'slug' => 'basic',
                'price' => 24900,
                'pricing' => PlanPricing::Flat,
                'branch_limit' => 1,
                'user_limit' => 3,
                'sms_quota' => 200,
                'features' => [
                    'pos' => true,
                    'customers' => true,
                    'prescriptions' => true,
                    'zatca' => true,
                    'lab_orders' => false,
                    'whatsapp' => false,
                    'insurance' => false,
                    'appointments' => false,
                    'transfers' => false,
                    'custom_roles' => false,
                    'nphies' => false,
                    'api' => false,
                    'accounting' => false,
                ],
                'is_public' => true,
                'sort' => 1,
                'is_active' => true,
            ],
            [
                'name' => 'Professional',
                'name_ar' => 'احترافية',
                'slug' => 'professional',
                'price' => 29900,
                'pricing' => PlanPricing::PerBranch,
                'branch_limit' => 5,
                'user_limit' => 10,
                'sms_quota' => 1000,
                'features' => [
                    'pos' => true,
                    'customers' => true,
                    'prescriptions' => true,
                    'zatca' => true,
                    'lab_orders' => true,
                    'whatsapp' => true,
                    'insurance' => true,
                    'appointments' => true,
                    'transfers' => true,
                    'custom_roles' => true,
                    'nphies' => false,
                    'api' => false,
                    'accounting' => false,
                ],
                'is_public' => true,
                'sort' => 2,
                'is_active' => true,
            ],
            [
                'name' => 'Enterprise',
                'name_ar' => 'مؤسسات',
                'slug' => 'enterprise',
                'price' => 0,
                'pricing' => PlanPricing::Flat,
                'branch_limit' => null,
                'user_limit' => null,
                'sms_quota' => 5000,
                'features' => [
                    'pos' => true,
                    'customers' => true,
                    'prescriptions' => true,
                    'zatca' => true,
                    'lab_orders' => true,
                    'whatsapp' => true,
                    'insurance' => true,
                    'appointments' => true,
                    'transfers' => true,
                    'custom_roles' => true,
                    'nphies' => true,
                    'api' => true,
                    'accounting' => true,
                ],
                'is_public' => true,
                'sort' => 3,
                'is_active' => true,
            ],
        ];

        foreach ($plans as $plan) {
            Plan::query()->updateOrCreate(
                ['slug' => $plan['slug']],
                $plan,
            );
        }
    }
}
