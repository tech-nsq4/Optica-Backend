<?php

namespace Database\Seeders\Subscriber;

use App\Actions\Admin\CreateSubscriberAction;
use App\Enums\Shared\SubscriberStatus;
use App\Models\Shared\Area;
use App\Models\Shared\City;
use App\Models\Shared\Plan;
use App\Models\Subscriber\Lab;
use App\Models\Subscriber\Subscriber;
use Illuminate\Database\Seeder;

class DemoSubscriberSeeder extends Seeder
{
    public function __construct(private CreateSubscriberAction $createSubscriberAction) {}

    public function run(): void
    {
        $basic = Plan::query()->where('slug', 'basic')->firstOrFail();
        $professional = Plan::query()->where('slug', 'professional')->firstOrFail();

        $riyadh = City::query()->where('slug', 'riyadh')->firstOrFail();
        $jeddah = City::query()->where('slug', 'jeddah')->firstOrFail();
        $dammam = City::query()->where('slug', 'dammam')->firstOrFail();

        $demos = [
            [
                'name' => 'رؤية النور',
                'name_en' => 'Noor Vision',
                'slug' => 'noor-vision',
                'city_id' => $riyadh->id,
                'area_id' => Area::query()->where('city_id', $riyadh->id)->where('slug', 'olaya')->value('id'),
                'owner_name' => 'أحمد العتيبي',
                'owner_phone' => '501112233',
                'owner_email' => 'owner@noor-vision.test',
                'plan_id' => $professional->id,
                'branch_count' => 2,
                'start_mode' => 'trial_14',
                'discount_pct' => 0,
                'billing_period' => 'monthly',
            ],
            [
                'name' => 'بصريات الأمل',
                'name_en' => 'Amal Optics',
                'slug' => 'amal-optics',
                'city_id' => $jeddah->id,
                'area_id' => Area::query()->where('city_id', $jeddah->id)->where('slug', 'corniche')->value('id'),
                'owner_name' => 'سارة القحطاني',
                'owner_phone' => '502223344',
                'owner_email' => 'owner@amal-optics.test',
                'plan_id' => $basic->id,
                'branch_count' => 1,
                'start_mode' => 'paid',
                'discount_pct' => 10,
                'billing_period' => 'monthly',
            ],
            [
                'name' => 'عدسات الخليج',
                'name_en' => 'Gulf Lenses',
                'slug' => 'gulf-lenses',
                'city_id' => $dammam->id,
                'area_id' => Area::query()->where('city_id', $dammam->id)->where('slug', 'faisaliyah')->value('id'),
                'owner_name' => 'خالد الشمري',
                'owner_phone' => '503334455',
                'owner_email' => 'owner@gulf-lenses.test',
                'plan_id' => $professional->id,
                'branch_count' => 3,
                'start_mode' => 'trial_30',
                'discount_pct' => 0,
                'billing_period' => 'yearly',
            ],
        ];

        foreach ($demos as $demo) {
            if (Subscriber::withTrashed()->where('slug', $demo['slug'])->exists()) {
                continue;
            }

            $subscriber = $this->createSubscriberAction->handle([
                ...$demo,
                'owner_password' => 'password',
                'owner_must_change_password' => false,
            ]);

            if ($demo['start_mode'] === 'paid') {
                $subscriber->update([
                    'status' => SubscriberStatus::Active,
                    'trial_ends_at' => null,
                ]);
            }

            $this->seedDefaultLabs($subscriber);
        }
    }

    private function seedDefaultLabs(Subscriber $subscriber): void
    {
        $defaults = [
            ['name' => 'المعمل الداخلي', 'is_internal' => true],
            ['name' => 'معمل إيسيلور', 'is_internal' => false],
            ['name' => 'معمل زايس فيجن', 'is_internal' => false],
        ];

        foreach ($defaults as $row) {
            Lab::query()->firstOrCreate(
                [
                    'subscriber_id' => $subscriber->id,
                    'name' => $row['name'],
                ],
                [
                    'is_internal' => $row['is_internal'],
                    'is_active' => true,
                ],
            );
        }
    }
}
