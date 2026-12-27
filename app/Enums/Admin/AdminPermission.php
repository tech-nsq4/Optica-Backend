<?php

namespace App\Enums\Admin;

enum AdminPermission: string
{
    case SubscribersView = 'subscribers.view';
    case SubscribersManage = 'subscribers.manage';
    case SubscribersImpersonateRead = 'subscribers.impersonate_read';
    case SubscribersImpersonateFull = 'subscribers.impersonate_full';
    case SubscribersManageStatus = 'subscribers.manage_status';
    case BillingManage = 'billing.manage';
    case PlansManage = 'plans.manage';
    case SupportView = 'support.view';
    case SupportManage = 'support.manage';
    case SettingsManage = 'settings.manage';
    case HealthView = 'health.view';
    case TeamManage = 'team.manage';
    case DashboardView = 'dashboard.view';

    public function label(): string
    {
        return match ($this) {
            self::SubscribersView => 'View shops',
            self::SubscribersManage => 'Create and update shops',
            self::SubscribersImpersonateRead => 'Impersonate shop (read)',
            self::SubscribersImpersonateFull => 'Impersonate shop (full)',
            self::SubscribersManageStatus => 'Suspend and reactivate shops',
            self::BillingManage => 'Subscriptions, invoices, and coupons',
            self::PlansManage => 'Plans and pricing',
            self::SupportView => 'View support tickets',
            self::SupportManage => 'Manage support tickets',
            self::SettingsManage => 'Platform settings and providers',
            self::HealthView => 'System health',
            self::TeamManage => 'Manage platform team',
            self::DashboardView => 'View dashboard',
        };
    }
}
