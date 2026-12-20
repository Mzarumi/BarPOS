<?php

declare(strict_types=1);

namespace App\Livewire\Accounting;

use App\Modules\Accounting\Models\BankAccountPostingGroup;
use App\Modules\Accounting\Models\CustomerPostingGroup;
use App\Modules\Accounting\Models\GenBusPostingGroup;
use App\Modules\Accounting\Models\GeneralPostingSetup;
use App\Modules\Accounting\Models\GenProdPostingGroup;
use App\Modules\Accounting\Models\GlAccount;
use App\Modules\Accounting\Models\InventoryPostingGroup;
use App\Modules\Accounting\Models\InventoryPostingSetup;
use App\Modules\Accounting\Models\VatPostingSetup;
use App\Modules\Accounting\Models\VendorPostingGroup;
use App\Modules\Company\Services\CompanyContext;
use App\Modules\Inventory\Models\Location;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Posting Groups & Setup Matrices')]
class PostingSetupManager extends Component
{
    public string $tab = 'general';

    public ?int $gpsBusId = null;

    public ?int $gpsProdId = null;

    public ?int $gpsSalesId = null;

    public ?int $gpsCogsId = null;

    public ?int $gpsAdjId = null;

    public ?int $ipsLocationId = null;

    public ?int $ipsGroupId = null;

    public ?int $ipsAccountId = null;

    public ?string $feedback = null;

    public function saveGeneralSetup(CompanyContext $companyContext): void
    {
        abort_unless(auth()->user()->hasPermission('accounting.posting_groups.configure'), 403);
        $company = $companyContext->current();

        $this->validate([
            'gpsProdId' => ['required', 'integer'],
        ]);

        GeneralPostingSetup::withoutGlobalScopes()->updateOrCreate(
            [
                'company_id' => $company->id,
                'gen_bus_posting_group_id' => $this->gpsBusId ?: null,
                'gen_prod_posting_group_id' => $this->gpsProdId,
            ],
            [
                'sales_account_id' => $this->gpsSalesId ?: null,
                'cogs_account_id' => $this->gpsCogsId ?: null,
                'inventory_adjmt_account_id' => $this->gpsAdjId ?: null,
            ]
        );

        $this->feedback = 'Saved General Posting Setup row.';
    }

    public function saveInventorySetup(CompanyContext $companyContext): void
    {
        abort_unless(auth()->user()->hasPermission('accounting.posting_groups.configure'), 403);
        $company = $companyContext->current();

        $this->validate([
            'ipsLocationId' => ['required', 'integer'],
            'ipsGroupId' => ['required', 'integer'],
            'ipsAccountId' => ['required', 'integer'],
        ]);

        InventoryPostingSetup::withoutGlobalScopes()->updateOrCreate(
            [
                'company_id' => $company->id,
                'location_id' => $this->ipsLocationId,
                'inventory_posting_group_id' => $this->ipsGroupId,
            ],
            [
                'inventory_account_id' => $this->ipsAccountId,
            ]
        );

        $this->feedback = 'Saved Inventory Posting Setup row.';
    }

    public function render(CompanyContext $companyContext): View
    {
        $company = $companyContext->current();

        return view('livewire.accounting.posting-setup-manager', [
            'company' => $company,
            'glAccounts' => GlAccount::withoutGlobalScopes()->where('company_id', $company->id)->where('account_type', 'posting')->orderBy('no')->get(),
            'genBusGroups' => GenBusPostingGroup::withoutGlobalScopes()->where('company_id', $company->id)->orderBy('code')->get(),
            'genProdGroups' => GenProdPostingGroup::withoutGlobalScopes()->where('company_id', $company->id)->orderBy('code')->get(),
            'invGroups' => InventoryPostingGroup::withoutGlobalScopes()->where('company_id', $company->id)->orderBy('code')->get(),
            'locations' => Location::withoutGlobalScopes()->where('company_id', $company->id)->orderBy('code')->get(),
            'generalSetups' => GeneralPostingSetup::withoutGlobalScopes()
                ->with(['genBusPostingGroup', 'genProdPostingGroup', 'salesAccount', 'cogsAccount', 'inventoryAdjmtAccount', 'directCostAppliedAccount'])
                ->where('company_id', $company->id)
                ->get(),
            'inventorySetups' => InventoryPostingSetup::withoutGlobalScopes()
                ->with(['location', 'inventoryPostingGroup', 'inventoryAccount'])
                ->where('company_id', $company->id)
                ->get(),
            'bankGroups' => BankAccountPostingGroup::withoutGlobalScopes()->with('glBankAccount')->where('company_id', $company->id)->get(),
            'customerGroups' => CustomerPostingGroup::withoutGlobalScopes()->with('receivablesAccount')->where('company_id', $company->id)->get(),
            'vendorGroups' => VendorPostingGroup::withoutGlobalScopes()->with('payablesAccount')->where('company_id', $company->id)->get(),
            'vatSetups' => VatPostingSetup::withoutGlobalScopes()->with(['vatBusPostingGroup', 'vatProdPostingGroup', 'salesVatAccount', 'purchaseVatAccount'])->where('company_id', $company->id)->get(),
        ]);
    }
}
