<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Exceptions\AccountingException;
use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Accounting\Models\BankAccountPostingGroup;
use App\Modules\Accounting\Models\Customer;
use App\Modules\Accounting\Models\CustomerPostingGroup;
use App\Modules\Accounting\Models\GenBusPostingGroup;
use App\Modules\Accounting\Models\GeneralPostingSetup;
use App\Modules\Accounting\Models\GenProdPostingGroup;
use App\Modules\Accounting\Models\InventoryPostingGroup;
use App\Modules\Accounting\Models\InventoryPostingSetup;
use App\Modules\Accounting\Models\VatPostingSetup;
use App\Modules\Accounting\Models\Vendor;
use App\Modules\Accounting\Models\VendorPostingGroup;
use App\Modules\Company\Models\Company;
use App\Modules\Inventory\Models\Location;

class PostingGroupResolver
{
    public function resolveGeneralPostingSetup(
        Company $company,
        ?int $genBusPostingGroupId,
        ?int $genProdPostingGroupId,
    ): GeneralPostingSetup {
        $setup = GeneralPostingSetup::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->when(
                $genBusPostingGroupId === null,
                fn ($q) => $q->whereNull('gen_bus_posting_group_id'),
                fn ($q) => $q->where('gen_bus_posting_group_id', $genBusPostingGroupId),
            )
            ->when(
                $genProdPostingGroupId === null,
                fn ($q) => $q->whereNull('gen_prod_posting_group_id'),
                fn ($q) => $q->where('gen_prod_posting_group_id', $genProdPostingGroupId),
            )
            ->first();

        // Fallback to blank Gen. Bus. group setup if specific bus group is missing
        if (! $setup && $genBusPostingGroupId !== null && $genProdPostingGroupId !== null) {
            $setup = GeneralPostingSetup::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->whereNull('gen_bus_posting_group_id')
                ->where('gen_prod_posting_group_id', $genProdPostingGroupId)
                ->first();
        }

        if (! $setup) {
            $busCode = $genBusPostingGroupId
                ? (GenBusPostingGroup::withoutGlobalScopes()->find($genBusPostingGroupId)?->code ?? "#{$genBusPostingGroupId}")
                : '(BLANK)';
            $prodCode = $genProdPostingGroupId
                ? (GenProdPostingGroup::withoutGlobalScopes()->find($genProdPostingGroupId)?->code ?? "#{$genProdPostingGroupId}")
                : '(BLANK)';

            throw new AccountingException(
                "The General Posting Setup does not exist for Gen. Bus. Posting Group [{$busCode}] and Gen. Prod. Posting Group [{$prodCode}] in company [{$company->code}]."
            );
        }

        return $setup;
    }

    public function resolveInventoryPostingSetup(
        Company $company,
        int $locationId,
        int $inventoryPostingGroupId,
    ): InventoryPostingSetup {
        $setup = InventoryPostingSetup::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('location_id', $locationId)
            ->where('inventory_posting_group_id', $inventoryPostingGroupId)
            ->first();

        if (! $setup) {
            $locCode = Location::withoutGlobalScopes()->find($locationId)?->code ?? "#{$locationId}";
            $grpCode = InventoryPostingGroup::withoutGlobalScopes()->find($inventoryPostingGroupId)?->code ?? "#{$inventoryPostingGroupId}";

            throw new AccountingException(
                "The Inventory Posting Setup does not exist for Location [{$locCode}] and Inventory Posting Group [{$grpCode}] in company [{$company->code}]."
            );
        }

        return $setup;
    }

    public function resolveBankGlAccountId(Company $company, BankAccount $bankAccount): int
    {
        $group = BankAccountPostingGroup::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->find($bankAccount->bank_account_posting_group_id);

        if (! $group || ! $group->gl_bank_account_id) {
            throw new AccountingException(
                "Bank Account Posting Group for [{$bankAccount->no}] is missing a G/L Bank Account in company [{$company->code}]."
            );
        }

        return (int) $group->gl_bank_account_id;
    }

    public function resolveCustomerReceivablesAccountId(Company $company, Customer $customer): int
    {
        $group = CustomerPostingGroup::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->find($customer->customer_posting_group_id);

        if (! $group || ! $group->receivables_account_id) {
            throw new AccountingException(
                "Customer Posting Group for [{$customer->no}] is missing a Receivables Account in company [{$company->code}]."
            );
        }

        return (int) $group->receivables_account_id;
    }

    public function resolveVendorPayablesAccountId(Company $company, Vendor $vendor): int
    {
        $group = VendorPostingGroup::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->find($vendor->vendor_posting_group_id);

        if (! $group || ! $group->payables_account_id) {
            throw new AccountingException(
                "Vendor Posting Group for [{$vendor->no}] is missing a Payables Account in company [{$company->code}]."
            );
        }

        return (int) $group->payables_account_id;
    }

    public function resolveVatPostingSetup(
        Company $company,
        ?int $vatBusPostingGroupId,
        ?int $vatProdPostingGroupId,
    ): ?VatPostingSetup {
        if (! $vatBusPostingGroupId || ! $vatProdPostingGroupId) {
            return null;
        }

        return VatPostingSetup::withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('vat_bus_posting_group_id', $vatBusPostingGroupId)
            ->where('vat_prod_posting_group_id', $vatProdPostingGroupId)
            ->first();
    }
}
