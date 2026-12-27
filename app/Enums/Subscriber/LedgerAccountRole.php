<?php

namespace App\Enums\Subscriber;

enum LedgerAccountRole: string
{
    case CardMada = 'card_mada';
    case CardVisa = 'card_visa';
    case Custody = 'custody';
    case EmployeeAdvances = 'employee_advances';
    case VatInput = 'vat_input';
    case VatOutput = 'vat_output';
    case VatPayable = 'vat_payable';
    case SalariesPayable = 'salaries_payable';
    case Inventory = 'inventory';
    case GoodsInTransit = 'goods_in_transit';
    case CustomerReceivable = 'customer_receivable';
    case InsuranceReceivable = 'insurance_receivable';
    case BnplReceivable = 'bnpl_receivable';
    case FixedAssets = 'fixed_assets';
    case AccumulatedDepreciation = 'accumulated_depreciation';
    case SupplierPayable = 'supplier_payable';
    case Capital = 'capital';
    case OwnerCurrent = 'owner_current';
    case RetainedEarnings = 'retained_earnings';
    case SalesRevenue = 'sales_revenue';
    case SalesReturns = 'sales_returns';
    case CostOfSales = 'cost_of_sales';
    case InventoryShortage = 'inventory_shortage';
    case AssetDisposalGain = 'asset_disposal_gain';
    case BankFees = 'bank_fees';
    case DepreciationExpense = 'depreciation_expense';
    case AssetDisposalLoss = 'asset_disposal_loss';
    case ExpenseSalaries = 'expense_salaries';
    case ExpenseCommissions = 'expense_commissions';
    case ExpenseRent = 'expense_rent';
    case ExpenseUtilities = 'expense_utilities';
    case ExpenseMaintenance = 'expense_maintenance';
    case ExpenseMarketing = 'expense_marketing';
    case ExpenseGeneral = 'expense_general';
}
