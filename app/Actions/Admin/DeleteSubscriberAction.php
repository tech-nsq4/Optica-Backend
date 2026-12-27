<?php

namespace App\Actions\Admin;

use App\Models\Subscriber\Subscriber;
use Illuminate\Support\Facades\DB;

class DeleteSubscriberAction
{
    /**
     * Soft-delete the subscriber and related subscription/branches.
     */
    public function handle(Subscriber $subscriber): void
    {
        DB::transaction(function () use ($subscriber): void {
            $subscriber->branches()->delete();
            $subscriber->subscription()->delete();
            $subscriber->delete();
        });
    }
}
