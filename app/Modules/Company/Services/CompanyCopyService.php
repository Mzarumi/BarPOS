<?php

declare(strict_types=1);

namespace App\Modules\Company\Services;

use App\Models\User;
use App\Modules\Accounting\Models\AccountingPeriod;
use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Accounting\Models\BankAccountLedgerEntry;
use App\Modules\Accounting\Models\BankAccountPostingGroup;
use App\Modules\Accounting\Models\Customer;
use App\Modules\Accounting\Models\CustomerLedgerEntry;
use App\Modules\Accounting\Models\CustomerPostingGroup;
use App\Modules\Accounting\Models\Dimension;
use App\Modules\Accounting\Models\DimensionSet;
use App\Modules\Accounting\Models\DimensionSetEntry;
use App\Modules\Accounting\Models\DimensionValue;
use App\Modules\Accounting\Models\GenBusPostingGroup;
use App\Modules\Accounting\Models\GeneralPostingSetup;
use App\Modules\Accounting\Models\GenJournalBatch;
use App\Modules\Accounting\Models\GenJournalLine;
use App\Modules\Accounting\Models\GenProdPostingGroup;
use App\Modules\Accounting\Models\GlAccount;
use App\Modules\Accounting\Models\GlEntry;
use App\Modules\Accounting\Models\GlItemLedgerRelation;
use App\Modules\Accounting\Models\GlRegister;
use App\Modules\Accounting\Models\InventoryPostingGroup;
use App\Modules\Accounting\Models\InventoryPostingSetup;
use App\Modules\Accounting\Models\VatBusPostingGroup;
use App\Modules\Accounting\Models\VatEntry;
use App\Modules\Accounting\Models\VatPostingSetup;
use App\Modules\Accounting\Models\VatProdPostingGroup;
use App\Modules\Accounting\Models\Vendor;
use App\Modules\Accounting\Models\VendorLedgerEntry;
use App\Modules\Accounting\Models\VendorPostingGroup;
use App\Modules\Company\Models\Company;
use App\Modules\Core\Models\CompanyFeature;
use App\Modules\Core\Models\NoSeries;
use App\Modules\Core\Models\NoSeriesLine;
use App\Modules\Core\Services\AuditService;
use App\Modules\Core\Services\FeatureService;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\ItemApplicationEntry;
use App\Modules\Inventory\Models\ItemCategory;
use App\Modules\Inventory\Models\ItemLedgerEntry;
use App\Modules\Inventory\Models\ItemRecipe;
use App\Modules\Inventory\Models\ItemRecipeLine;
use App\Modules\Inventory\Models\ItemUnitOfMeasure;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Models\ValueEntry;
use App\Modules\Pos\Models\PosTable;
use App\Modules\Security\Models\Role;
use App\Modules\Security\Models\RolePermission;
use App\Modules\Security\Services\PermissionResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

class CompanyCopyService
{
    public const MODE_BLANK = 'blank';

    public const MODE_SETUP_ONLY = 'setup_only';

    public const MODE_FULL_DATA = 'full_data';

    public function __construct(
        private readonly FeatureService $featureService,
        private readonly AuditService $auditService,
    ) {
    }

    /**
     * Create a brand new blank company shell with a default SUPER role and attach the creator.
     *
     * @param  array{code: string, name: string, legal_name?: string|null, currency_code?: string, tax_pin?: string|null, experience_tier?: string}  $data
     */
    public function createBlank(array $data, User $actor): Company
    {
        return DB::transaction(function () use ($data, $actor): Company {
            $company = Company::create([
                'code' => strtoupper(trim($data['code'])),
                'name' => trim($data['name']),
                'legal_name' => $data['legal_name'] ?? null,
                'currency_code' => strtoupper($data['currency_code'] ?? 'KES'),
                'tax_pin' => $data['tax_pin'] ?? null,
                'is_demo' => false,
                'is_active' => true,
                'experience_tier' => $data['experience_tier'] ?? FeatureService::TIER_SIMPLE_POS,
            ]);

            $superRole = Role::withoutGlobalScopes()->create([
                'company_id' => $company->id,
                'code' => 'SUPER',
                'name' => 'Super Administrator',
                'description' => 'Unrestricted full access to all modules and actions.',
                'is_system' => true,
                'is_super' => true,
            ]);

            $this->attachUserWithRole($company, $actor, $superRole);
            $this->featureService->applyExperienceTier($company, $company->experience_tier);
            $this->auditService->log($company, $actor, 'company', 'create_blank', $company);

            return $company;
        });
    }

    /**
     * Dynamics 365 Business Central-style Copy Company Engine.
     * Works identically whether $source is CRONUS or any user-created company.
     *
     * @param  array{code: string, name: string, legal_name?: string|null, currency_code?: string|null, tax_pin?: string|null, experience_tier?: string|null}  $newCompanyData
     */
    public function copy(
        Company $source,
        array $newCompanyData,
        string $mode,
        User $actor,
        bool $includeMasterItems = true,
    ): Company {
        if (! in_array($mode, [self::MODE_BLANK, self::MODE_SETUP_ONLY, self::MODE_FULL_DATA], true)) {
            throw new InvalidArgumentException("Invalid copy mode [{$mode}].");
        }

        if ($mode === self::MODE_BLANK) {
            return DB::transaction(function () use ($source, $newCompanyData, $actor): Company {
                $newCompany = $this->createBlank([
                    'code' => $newCompanyData['code'],
                    'name' => $newCompanyData['name'],
                    'legal_name' => $newCompanyData['legal_name'] ?? null,
                    'currency_code' => $newCompanyData['currency_code'] ?? $source->currency_code,
                    'tax_pin' => $newCompanyData['tax_pin'] ?? null,
                    'experience_tier' => $newCompanyData['experience_tier'] ?? $source->experience_tier,
                ], $actor);

                $newCompany->update(['copied_from_company_id' => $source->id]);

                return $newCompany;
            });
        }

        return DB::transaction(function () use ($source, $newCompanyData, $mode, $actor, $includeMasterItems): Company {
            $newCompany = Company::create([
                'code' => strtoupper(trim($newCompanyData['code'])),
                'name' => trim($newCompanyData['name']),
                'legal_name' => $newCompanyData['legal_name'] ?? null,
                'currency_code' => strtoupper($newCompanyData['currency_code'] ?? $source->currency_code),
                'tax_pin' => $newCompanyData['tax_pin'] ?? null,
                'is_demo' => false,
                'is_active' => true,
                'experience_tier' => $newCompanyData['experience_tier'] ?? $source->experience_tier,
                'copied_from_company_id' => $source->id,
                'settings' => $source->settings,
                'ext_attributes' => $source->ext_attributes,
            ]);

            // 1. Features
            foreach (CompanyFeature::withoutGlobalScopes()->where('company_id', $source->id)->get() as $feat) {
                CompanyFeature::withoutGlobalScopes()->create([
                    'company_id' => $newCompany->id,
                    'feature_key' => $feat->feature_key,
                    'is_enabled' => $feat->is_enabled,
                    'config' => $feat->config,
                ]);
            }
            $this->featureService->forgetCache($newCompany);

            // 2. Roles & Pyramid Permissions
            $roleMap = [];
            $superRole = null;
            foreach (Role::withoutGlobalScopes()->where('company_id', $source->id)->get() as $role) {
                $clone = Role::withoutGlobalScopes()->create([
                    'company_id' => $newCompany->id,
                    'code' => $role->code,
                    'name' => $role->name,
                    'description' => $role->description,
                    'is_system' => $role->is_system,
                    'is_super' => $role->is_super,
                    'ext_attributes' => $role->ext_attributes,
                ]);
                $roleMap[$role->id] = $clone->id;
                if ($clone->is_super && ! $superRole) {
                    $superRole = $clone;
                }
            }

            foreach (RolePermission::withoutGlobalScopes()->where('company_id', $source->id)->get() as $rp) {
                if (! isset($roleMap[$rp->role_id])) {
                    continue;
                }
                RolePermission::withoutGlobalScopes()->create([
                    'company_id' => $newCompany->id,
                    'role_id' => $roleMap[$rp->role_id],
                    'permission_id' => $rp->permission_id,
                    'effect' => $rp->effect,
                    'constraints' => $rp->constraints,
                ]);
            }

            if (! $superRole) {
                $superRole = Role::withoutGlobalScopes()->create([
                    'company_id' => $newCompany->id,
                    'code' => 'SUPER',
                    'name' => 'Super Administrator',
                    'is_system' => true,
                    'is_super' => true,
                ]);
            }
            $this->attachUserWithRole($newCompany, $actor, $superRole);

            // 3. Number Series (reset last_no_used when setup_only)
            $noSeriesMap = [];
            foreach (NoSeries::withoutGlobalScopes()->where('company_id', $source->id)->get() as $ns) {
                $clone = NoSeries::withoutGlobalScopes()->create([
                    'company_id' => $newCompany->id,
                    'code' => $ns->code,
                    'description' => $ns->description,
                    'default_nos' => $ns->default_nos,
                    'manual_nos' => $ns->manual_nos,
                ]);
                $noSeriesMap[$ns->id] = $clone->id;
            }
            foreach (NoSeriesLine::withoutGlobalScopes()->where('company_id', $source->id)->get() as $nsl) {
                NoSeriesLine::withoutGlobalScopes()->create([
                    'company_id' => $newCompany->id,
                    'no_series_id' => $noSeriesMap[$nsl->no_series_id],
                    'prefix' => $nsl->prefix,
                    'starting_no' => $nsl->starting_no,
                    'ending_no' => $nsl->ending_no,
                    'last_no_used' => $mode === self::MODE_FULL_DATA ? $nsl->last_no_used : null,
                    'last_date_used' => $mode === self::MODE_FULL_DATA ? $nsl->last_date_used : null,
                    'increment_by' => $nsl->increment_by,
                    'pad_length' => $nsl->pad_length,
                ]);
            }

            // 4. Accounting Periods
            foreach (AccountingPeriod::withoutGlobalScopes()->where('company_id', $source->id)->get() as $ap) {
                AccountingPeriod::withoutGlobalScopes()->create([
                    'company_id' => $newCompany->id,
                    'name' => $ap->name,
                    'starting_date' => $ap->starting_date,
                    'ending_date' => $ap->ending_date,
                    'new_fiscal_year' => $ap->new_fiscal_year,
                    'closed' => $mode === self::MODE_FULL_DATA ? $ap->closed : false,
                    'date_locked' => $mode === self::MODE_FULL_DATA ? $ap->date_locked : false,
                ]);
            }

            // 5. Dimensions & Values
            $dimMap = [];
            foreach (Dimension::withoutGlobalScopes()->where('company_id', $source->id)->get() as $dim) {
                $clone = Dimension::withoutGlobalScopes()->create([
                    'company_id' => $newCompany->id,
                    'code' => $dim->code,
                    'name' => $dim->name,
                    'is_global_1' => $dim->is_global_1,
                    'is_global_2' => $dim->is_global_2,
                ]);
                $dimMap[$dim->id] = $clone->id;
            }
            $dimValMap = [];
            foreach (DimensionValue::withoutGlobalScopes()->where('company_id', $source->id)->get() as $dv) {
                $clone = DimensionValue::withoutGlobalScopes()->create([
                    'company_id' => $newCompany->id,
                    'dimension_id' => $dimMap[$dv->dimension_id],
                    'code' => $dv->code,
                    'name' => $dv->name,
                    'blocked' => $dv->blocked,
                ]);
                $dimValMap[$dv->id] = $clone->id;
            }

            // 6. Posting Group Code Tables & Locations
            $genBusMap = $this->copySimpleTable(GenBusPostingGroup::class, $source->id, $newCompany->id, ['code', 'description']);
            $genProdMap = $this->copySimpleTable(GenProdPostingGroup::class, $source->id, $newCompany->id, ['code', 'description']);
            $invGrpMap = $this->copySimpleTable(InventoryPostingGroup::class, $source->id, $newCompany->id, ['code', 'description']);
            $vatBusMap = $this->copySimpleTable(VatBusPostingGroup::class, $source->id, $newCompany->id, ['code', 'description']);
            $vatProdMap = $this->copySimpleTable(VatProdPostingGroup::class, $source->id, $newCompany->id, ['code', 'description']);
            $locMap = $this->copySimpleTable(Location::class, $source->id, $newCompany->id, ['code', 'name', 'address', 'is_default', 'is_pos_location', 'ext_attributes']);

            // 7. Chart of Accounts
            $glMap = [];
            foreach (GlAccount::withoutGlobalScopes()->where('company_id', $source->id)->orderBy('no')->get() as $acc) {
                $clone = GlAccount::withoutGlobalScopes()->create([
                    'company_id' => $newCompany->id,
                    'no' => $acc->no,
                    'name' => $acc->name,
                    'income_balance' => $acc->income_balance,
                    'account_category' => $acc->account_category,
                    'account_subcategory' => $acc->account_subcategory,
                    'account_type' => $acc->account_type,
                    'totaling' => $acc->totaling,
                    'indentation' => $acc->indentation,
                    'direct_posting' => $acc->direct_posting,
                    'blocked' => $acc->blocked,
                    'gen_posting_type' => $acc->gen_posting_type,
                    'gen_bus_posting_group_id' => $acc->gen_bus_posting_group_id ? ($genBusMap[$acc->gen_bus_posting_group_id] ?? null) : null,
                    'gen_prod_posting_group_id' => $acc->gen_prod_posting_group_id ? ($genProdMap[$acc->gen_prod_posting_group_id] ?? null) : null,
                    'vat_prod_posting_group_id' => $acc->vat_prod_posting_group_id ? ($vatProdMap[$acc->vat_prod_posting_group_id] ?? null) : null,
                    'ext_attributes' => $acc->ext_attributes,
                ]);
                $glMap[$acc->id] = $clone->id;
            }

            // 8. Posting Group Setup Matrices
            $custPgMap = [];
            foreach (CustomerPostingGroup::withoutGlobalScopes()->where('company_id', $source->id)->get() as $cpg) {
                $clone = CustomerPostingGroup::withoutGlobalScopes()->create([
                    'company_id' => $newCompany->id,
                    'code' => $cpg->code,
                    'description' => $cpg->description,
                    'receivables_account_id' => $glMap[$cpg->receivables_account_id],
                    'service_charge_account_id' => $cpg->service_charge_account_id ? ($glMap[$cpg->service_charge_account_id] ?? null) : null,
                ]);
                $custPgMap[$cpg->id] = $clone->id;
            }

            $vendPgMap = [];
            foreach (VendorPostingGroup::withoutGlobalScopes()->where('company_id', $source->id)->get() as $vpg) {
                $clone = VendorPostingGroup::withoutGlobalScopes()->create([
                    'company_id' => $newCompany->id,
                    'code' => $vpg->code,
                    'description' => $vpg->description,
                    'payables_account_id' => $glMap[$vpg->payables_account_id],
                    'service_charge_account_id' => $vpg->service_charge_account_id ? ($glMap[$vpg->service_charge_account_id] ?? null) : null,
                ]);
                $vendPgMap[$vpg->id] = $clone->id;
            }

            $bankPgMap = [];
            foreach (BankAccountPostingGroup::withoutGlobalScopes()->where('company_id', $source->id)->get() as $bpg) {
                $clone = BankAccountPostingGroup::withoutGlobalScopes()->create([
                    'company_id' => $newCompany->id,
                    'code' => $bpg->code,
                    'description' => $bpg->description,
                    'gl_bank_account_id' => $glMap[$bpg->gl_bank_account_id],
                ]);
                $bankPgMap[$bpg->id] = $clone->id;
            }

            foreach (GeneralPostingSetup::withoutGlobalScopes()->where('company_id', $source->id)->get() as $gps) {
                GeneralPostingSetup::withoutGlobalScopes()->create([
                    'company_id' => $newCompany->id,
                    'gen_bus_posting_group_id' => $gps->gen_bus_posting_group_id ? ($genBusMap[$gps->gen_bus_posting_group_id] ?? null) : null,
                    'gen_prod_posting_group_id' => $gps->gen_prod_posting_group_id ? ($genProdMap[$gps->gen_prod_posting_group_id] ?? null) : null,
                    'sales_account_id' => $gps->sales_account_id ? ($glMap[$gps->sales_account_id] ?? null) : null,
                    'sales_credit_memo_account_id' => $gps->sales_credit_memo_account_id ? ($glMap[$gps->sales_credit_memo_account_id] ?? null) : null,
                    'sales_line_disc_account_id' => $gps->sales_line_disc_account_id ? ($glMap[$gps->sales_line_disc_account_id] ?? null) : null,
                    'purch_account_id' => $gps->purch_account_id ? ($glMap[$gps->purch_account_id] ?? null) : null,
                    'purch_credit_memo_account_id' => $gps->purch_credit_memo_account_id ? ($glMap[$gps->purch_credit_memo_account_id] ?? null) : null,
                    'cogs_account_id' => $gps->cogs_account_id ? ($glMap[$gps->cogs_account_id] ?? null) : null,
                    'inventory_adjmt_account_id' => $gps->inventory_adjmt_account_id ? ($glMap[$gps->inventory_adjmt_account_id] ?? null) : null,
                    'direct_cost_applied_account_id' => $gps->direct_cost_applied_account_id ? ($glMap[$gps->direct_cost_applied_account_id] ?? null) : null,
                ]);
            }

            foreach (InventoryPostingSetup::withoutGlobalScopes()->where('company_id', $source->id)->get() as $ips) {
                InventoryPostingSetup::withoutGlobalScopes()->create([
                    'company_id' => $newCompany->id,
                    'location_id' => $locMap[$ips->location_id],
                    'inventory_posting_group_id' => $invGrpMap[$ips->inventory_posting_group_id],
                    'inventory_account_id' => $glMap[$ips->inventory_account_id],
                    'inventory_interim_account_id' => $ips->inventory_interim_account_id ? ($glMap[$ips->inventory_interim_account_id] ?? null) : null,
                ]);
            }

            foreach (VatPostingSetup::withoutGlobalScopes()->where('company_id', $source->id)->get() as $vps) {
                VatPostingSetup::withoutGlobalScopes()->create([
                    'company_id' => $newCompany->id,
                    'vat_bus_posting_group_id' => $vatBusMap[$vps->vat_bus_posting_group_id],
                    'vat_prod_posting_group_id' => $vatProdMap[$vps->vat_prod_posting_group_id],
                    'vat_calculation_type' => $vps->vat_calculation_type,
                    'vat_percent' => $vps->vat_percent,
                    'sales_vat_account_id' => $vps->sales_vat_account_id ? ($glMap[$vps->sales_vat_account_id] ?? null) : null,
                    'purchase_vat_account_id' => $vps->purchase_vat_account_id ? ($glMap[$vps->purchase_vat_account_id] ?? null) : null,
                ]);
            }

            // 9. Bank Accounts & Journal Batches
            $bankMap = [];
            foreach (BankAccount::withoutGlobalScopes()->where('company_id', $source->id)->get() as $ba) {
                $clone = BankAccount::withoutGlobalScopes()->create([
                    'company_id' => $newCompany->id,
                    'no' => $ba->no,
                    'name' => $ba->name,
                    'account_type' => $ba->account_type,
                    'bank_account_posting_group_id' => $bankPgMap[$ba->bank_account_posting_group_id],
                    'currency_code' => $ba->currency_code,
                    'is_active' => $ba->is_active,
                    'ext_attributes' => $ba->ext_attributes,
                ]);
                $bankMap[$ba->id] = $clone->id;
            }

            $batchMap = [];
            foreach (GenJournalBatch::withoutGlobalScopes()->where('company_id', $source->id)->get() as $jb) {
                $clone = GenJournalBatch::withoutGlobalScopes()->create([
                    'company_id' => $newCompany->id,
                    'name' => $jb->name,
                    'description' => $jb->description,
                    'no_series_id' => $jb->no_series_id ? ($noSeriesMap[$jb->no_series_id] ?? null) : null,
                ]);
                $batchMap[$jb->id] = $clone->id;
            }

            // 10. Optional Master Data (Items, Customers, Vendors)
            $custMap = [];
            $vendMap = [];
            $itemMap = [];

            if ($includeMasterItems || $mode === self::MODE_FULL_DATA) {
                foreach (Customer::withoutGlobalScopes()->where('company_id', $source->id)->get() as $cust) {
                    $clone = Customer::withoutGlobalScopes()->create([
                        'company_id' => $newCompany->id,
                        'no' => $cust->no,
                        'name' => $cust->name,
                        'phone' => $cust->phone,
                        'email' => $cust->email,
                        'customer_posting_group_id' => $custPgMap[$cust->customer_posting_group_id],
                        'gen_bus_posting_group_id' => $cust->gen_bus_posting_group_id ? ($genBusMap[$cust->gen_bus_posting_group_id] ?? null) : null,
                        'vat_bus_posting_group_id' => $cust->vat_bus_posting_group_id ? ($vatBusMap[$cust->vat_bus_posting_group_id] ?? null) : null,
                        'credit_limit' => $cust->credit_limit,
                        'is_walkin' => $cust->is_walkin,
                        'blocked' => $cust->blocked,
                        'ext_attributes' => $cust->ext_attributes,
                    ]);
                    $custMap[$cust->id] = $clone->id;
                }

                foreach (Vendor::withoutGlobalScopes()->where('company_id', $source->id)->get() as $vend) {
                    $clone = Vendor::withoutGlobalScopes()->create([
                        'company_id' => $newCompany->id,
                        'no' => $vend->no,
                        'name' => $vend->name,
                        'phone' => $vend->phone,
                        'email' => $vend->email,
                        'vendor_posting_group_id' => $vendPgMap[$vend->vendor_posting_group_id],
                        'gen_bus_posting_group_id' => $vend->gen_bus_posting_group_id ? ($genBusMap[$vend->gen_bus_posting_group_id] ?? null) : null,
                        'vat_bus_posting_group_id' => $vend->vat_bus_posting_group_id ? ($vatBusMap[$vend->vat_bus_posting_group_id] ?? null) : null,
                        'blocked' => $vend->blocked,
                        'ext_attributes' => $vend->ext_attributes,
                    ]);
                    $vendMap[$vend->id] = $clone->id;
                }

                $catMap = [];
                foreach (ItemCategory::withoutGlobalScopes()->where('company_id', $source->id)->orderBy('id')->get() as $cat) {
                    $clone = ItemCategory::withoutGlobalScopes()->create([
                        'company_id' => $newCompany->id,
                        'code' => $cat->code,
                        'name' => $cat->name,
                        'parent_id' => $cat->parent_id ? ($catMap[$cat->parent_id] ?? null) : null,
                        'sort_order' => $cat->sort_order,
                    ]);
                    $catMap[$cat->id] = $clone->id;
                }

                foreach (Item::withoutGlobalScopes()->where('company_id', $source->id)->get() as $item) {
                    $clone = Item::withoutGlobalScopes()->create([
                        'company_id' => $newCompany->id,
                        'no' => $item->no,
                        'barcode' => $item->barcode,
                        'name' => $item->name,
                        'item_category_id' => $item->item_category_id ? ($catMap[$item->item_category_id] ?? null) : null,
                        'item_type' => $item->item_type,
                        'base_unit_of_measure' => $item->base_unit_of_measure,
                        'costing_method' => $item->costing_method,
                        'unit_cost' => $item->unit_cost,
                        'unit_price' => $item->unit_price,
                        'inventory_posting_group_id' => $item->inventory_posting_group_id ? ($invGrpMap[$item->inventory_posting_group_id] ?? null) : null,
                        'gen_prod_posting_group_id' => $item->gen_prod_posting_group_id ? ($genProdMap[$item->gen_prod_posting_group_id] ?? null) : null,
                        'vat_prod_posting_group_id' => $item->vat_prod_posting_group_id ? ($vatProdMap[$item->vat_prod_posting_group_id] ?? null) : null,
                        'reorder_point' => $item->reorder_point,
                        'is_pos_visible' => $item->is_pos_visible,
                        'blocked' => $item->blocked,
                        'ext_attributes' => $item->ext_attributes,
                    ]);
                    $itemMap[$item->id] = $clone->id;
                }

                foreach (ItemUnitOfMeasure::withoutGlobalScopes()->where('company_id', $source->id)->get() as $uom) {
                    ItemUnitOfMeasure::withoutGlobalScopes()->create([
                        'company_id' => $newCompany->id,
                        'item_id' => $itemMap[$uom->item_id],
                        'code' => $uom->code,
                        'qty_per_unit_of_measure' => $uom->qty_per_unit_of_measure,
                        'selling_price' => $uom->selling_price,
                        'barcode' => $uom->barcode,
                    ]);
                }

                // Copy Item Recipes & Recipe Lines (Cocktails / Spirit Pours)
                foreach (ItemRecipe::withoutGlobalScopes()->with('lines')->where('company_id', $source->id)->get() as $recipe) {
                    if (! isset($itemMap[$recipe->item_id])) {
                        continue;
                    }
                    $newRecipe = ItemRecipe::withoutGlobalScopes()->create([
                        'company_id' => $newCompany->id,
                        'item_id' => $itemMap[$recipe->item_id],
                        'name' => $recipe->name,
                        'yield_quantity' => $recipe->yield_quantity,
                        'is_active' => $recipe->is_active,
                        'notes' => $recipe->notes,
                    ]);
                    foreach ($recipe->lines as $rLine) {
                        if (! isset($itemMap[$rLine->ingredient_item_id])) {
                            continue;
                        }
                        ItemRecipeLine::withoutGlobalScopes()->create([
                            'company_id' => $newCompany->id,
                            'item_recipe_id' => $newRecipe->id,
                            'ingredient_item_id' => $itemMap[$rLine->ingredient_item_id],
                            'quantity' => $rLine->quantity,
                            'unit_label' => $rLine->unit_label,
                        ]);
                    }
                }
            }

            // Copy Bar Floor Tables
            foreach (PosTable::withoutGlobalScopes()->where('company_id', $source->id)->get() as $tbl) {
                PosTable::withoutGlobalScopes()->create([
                    'company_id' => $newCompany->id,
                    'code' => $tbl->code,
                    'name' => $tbl->name,
                    'area' => $tbl->area,
                    'capacity' => $tbl->capacity,
                    'status' => $mode === self::MODE_FULL_DATA ? $tbl->status : 'available',
                    'is_active' => $tbl->is_active,
                    'ext_attributes' => $tbl->ext_attributes,
                ]);
            }

            // 11. Full Data Mode — deep-clone Dimension Sets, Journals, and ALL immutable ledgers
            if ($mode === self::MODE_FULL_DATA) {
                $dimSetMap = [];
                foreach (DimensionSet::withoutGlobalScopes()->where('company_id', $source->id)->get() as $ds) {
                    $clone = DimensionSet::withoutGlobalScopes()->create([
                        'company_id' => $newCompany->id,
                        'signature_hash' => $ds->signature_hash,
                    ]);
                    $dimSetMap[$ds->id] = $clone->id;
                }
                foreach (DimensionSetEntry::withoutGlobalScopes()->where('company_id', $source->id)->get() as $dse) {
                    DimensionSetEntry::withoutGlobalScopes()->create([
                        'company_id' => $newCompany->id,
                        'dimension_set_id' => $dimSetMap[$dse->dimension_set_id],
                        'dimension_id' => $dimMap[$dse->dimension_id],
                        'dimension_value_id' => $dimValMap[$dse->dimension_value_id],
                    ]);
                }

                foreach (GenJournalLine::withoutGlobalScopes()->where('company_id', $source->id)->get() as $jl) {
                    GenJournalLine::withoutGlobalScopes()->create([
                        'company_id' => $newCompany->id,
                        'gen_journal_batch_id' => $batchMap[$jl->gen_journal_batch_id],
                        'line_no' => $jl->line_no,
                        'posting_date' => $jl->posting_date,
                        'document_type' => $jl->document_type,
                        'document_no' => $jl->document_no,
                        'account_type' => $jl->account_type,
                        'account_no' => $jl->account_no,
                        'description' => $jl->description,
                        'debit_amount' => $jl->debit_amount,
                        'credit_amount' => $jl->credit_amount,
                        'bal_account_type' => $jl->bal_account_type,
                        'bal_account_no' => $jl->bal_account_no,
                        'dimension_set_id' => $jl->dimension_set_id ? ($dimSetMap[$jl->dimension_set_id] ?? null) : null,
                    ]);
                }

                $glRegMap = [];
                foreach (GlRegister::withoutGlobalScopes()->where('company_id', $source->id)->orderBy('no')->get() as $reg) {
                    $clone = GlRegister::withoutGlobalScopes()->create([
                        'company_id' => $newCompany->id,
                        'no' => $reg->no,
                        'from_entry_no' => $reg->from_entry_no,
                        'to_entry_no' => $reg->to_entry_no,
                        'source_code' => $reg->source_code,
                        'journal_batch_name' => $reg->journal_batch_name,
                        'posted_by_user_id' => $reg->posted_by_user_id,
                        'posting_date' => $reg->posting_date,
                    ]);
                    $glRegMap[$reg->id] = $clone->id;
                }

                $glEntryMap = [];
                foreach (GlEntry::withoutGlobalScopes()->where('company_id', $source->id)->orderBy('entry_no')->get() as $gle) {
                    $clone = GlEntry::withoutGlobalScopes()->create([
                        'company_id' => $newCompany->id,
                        'entry_no' => $gle->entry_no,
                        'gl_register_id' => $glRegMap[$gle->gl_register_id],
                        'posting_date' => $gle->posting_date,
                        'document_type' => $gle->document_type,
                        'document_no' => $gle->document_no,
                        'gl_account_id' => $glMap[$gle->gl_account_id],
                        'description' => $gle->description,
                        'debit_amount' => $gle->debit_amount,
                        'credit_amount' => $gle->credit_amount,
                        'amount' => $gle->amount,
                        'source_type' => $gle->source_type,
                        'source_no' => $gle->source_no,
                        'source_code' => $gle->source_code,
                        'dimension_set_id' => $gle->dimension_set_id ? ($dimSetMap[$gle->dimension_set_id] ?? null) : null,
                        'reversed' => $gle->reversed,
                        'reversed_by_entry_no' => $gle->reversed_by_entry_no,
                        'reversed_entry_no' => $gle->reversed_entry_no,
                        'created_by_user_id' => $gle->created_by_user_id,
                    ]);
                    $glEntryMap[$gle->id] = $clone->id;
                }

                $ileMap = [];
                foreach (ItemLedgerEntry::withoutGlobalScopes()->where('company_id', $source->id)->orderBy('entry_no')->get() as $ile) {
                    $clone = ItemLedgerEntry::withoutGlobalScopes()->create([
                        'company_id' => $newCompany->id,
                        'entry_no' => $ile->entry_no,
                        'posting_date' => $ile->posting_date,
                        'entry_type' => $ile->entry_type,
                        'document_type' => $ile->document_type,
                        'document_no' => $ile->document_no,
                        'item_id' => $itemMap[$ile->item_id],
                        'location_id' => $locMap[$ile->location_id],
                        'description' => $ile->description,
                        'unit_of_measure_code' => $ile->unit_of_measure_code,
                        'qty_per_unit_of_measure' => $ile->qty_per_unit_of_measure,
                        'quantity' => $ile->quantity,
                        'invoiced_quantity' => $ile->invoiced_quantity,
                        'remaining_quantity' => $ile->remaining_quantity,
                        'open' => $ile->open,
                        'positive' => $ile->positive,
                        'dimension_set_id' => $ile->dimension_set_id ? ($dimSetMap[$ile->dimension_set_id] ?? null) : null,
                        'source_type' => $ile->source_type,
                        'source_no' => $ile->source_no,
                        'created_by_user_id' => $ile->created_by_user_id,
                    ]);
                    $ileMap[$ile->id] = $clone->id;
                }

                $veMap = [];
                foreach (ValueEntry::withoutGlobalScopes()->where('company_id', $source->id)->orderBy('entry_no')->get() as $ve) {
                    $clone = ValueEntry::withoutGlobalScopes()->create([
                        'company_id' => $newCompany->id,
                        'entry_no' => $ve->entry_no,
                        'item_ledger_entry_id' => $ileMap[$ve->item_ledger_entry_id],
                        'posting_date' => $ve->posting_date,
                        'item_ledger_entry_type' => $ve->item_ledger_entry_type,
                        'entry_type' => $ve->entry_type,
                        'document_type' => $ve->document_type,
                        'document_no' => $ve->document_no,
                        'item_id' => $itemMap[$ve->item_id],
                        'location_id' => $locMap[$ve->location_id],
                        'valued_quantity' => $ve->valued_quantity,
                        'invoiced_quantity' => $ve->invoiced_quantity,
                        'cost_per_unit' => $ve->cost_per_unit,
                        'cost_amount_actual' => $ve->cost_amount_actual,
                        'cost_amount_expected' => $ve->cost_amount_expected,
                        'sales_amount_actual' => $ve->sales_amount_actual,
                        'discount_amount' => $ve->discount_amount,
                        'cost_posted_to_gl' => $ve->cost_posted_to_gl,
                        'gen_bus_posting_group_id' => $ve->gen_bus_posting_group_id ? ($genBusMap[$ve->gen_bus_posting_group_id] ?? null) : null,
                        'gen_prod_posting_group_id' => $ve->gen_prod_posting_group_id ? ($genProdMap[$ve->gen_prod_posting_group_id] ?? null) : null,
                        'dimension_set_id' => $ve->dimension_set_id ? ($dimSetMap[$ve->dimension_set_id] ?? null) : null,
                        'created_by_user_id' => $ve->created_by_user_id,
                    ]);
                    $veMap[$ve->id] = $clone->id;
                }

                foreach (ItemApplicationEntry::withoutGlobalScopes()->where('company_id', $source->id)->get() as $iae) {
                    ItemApplicationEntry::withoutGlobalScopes()->create([
                        'company_id' => $newCompany->id,
                        'inbound_item_ledger_entry_id' => $ileMap[$iae->inbound_item_ledger_entry_id],
                        'outbound_item_ledger_entry_id' => $ileMap[$iae->outbound_item_ledger_entry_id],
                        'quantity' => $iae->quantity,
                        'posting_date' => $iae->posting_date,
                    ]);
                }

                foreach (GlItemLedgerRelation::withoutGlobalScopes()->where('company_id', $source->id)->get() as $rel) {
                    GlItemLedgerRelation::withoutGlobalScopes()->create([
                        'company_id' => $newCompany->id,
                        'gl_entry_id' => $glEntryMap[$rel->gl_entry_id],
                        'value_entry_id' => $veMap[$rel->value_entry_id],
                        'gl_register_id' => $glRegMap[$rel->gl_register_id],
                    ]);
                }

                foreach (BankAccountLedgerEntry::withoutGlobalScopes()->where('company_id', $source->id)->orderBy('entry_no')->get() as $bale) {
                    BankAccountLedgerEntry::withoutGlobalScopes()->create([
                        'company_id' => $newCompany->id,
                        'entry_no' => $bale->entry_no,
                        'bank_account_id' => $bankMap[$bale->bank_account_id],
                        'gl_register_id' => $glRegMap[$bale->gl_register_id],
                        'posting_date' => $bale->posting_date,
                        'document_type' => $bale->document_type,
                        'document_no' => $bale->document_no,
                        'external_document_no' => $bale->external_document_no,
                        'description' => $bale->description,
                        'amount' => $bale->amount,
                        'debit_amount' => $bale->debit_amount,
                        'credit_amount' => $bale->credit_amount,
                        'open' => $bale->open,
                        'dimension_set_id' => $bale->dimension_set_id ? ($dimSetMap[$bale->dimension_set_id] ?? null) : null,
                        'created_by_user_id' => $bale->created_by_user_id,
                    ]);
                }

                foreach (CustomerLedgerEntry::withoutGlobalScopes()->where('company_id', $source->id)->orderBy('entry_no')->get() as $cle) {
                    CustomerLedgerEntry::withoutGlobalScopes()->create([
                        'company_id' => $newCompany->id,
                        'entry_no' => $cle->entry_no,
                        'customer_id' => $custMap[$cle->customer_id],
                        'gl_register_id' => $glRegMap[$cle->gl_register_id],
                        'posting_date' => $cle->posting_date,
                        'document_type' => $cle->document_type,
                        'document_no' => $cle->document_no,
                        'description' => $cle->description,
                        'amount' => $cle->amount,
                        'remaining_amount' => $cle->remaining_amount,
                        'open' => $cle->open,
                        'dimension_set_id' => $cle->dimension_set_id ? ($dimSetMap[$cle->dimension_set_id] ?? null) : null,
                        'created_by_user_id' => $cle->created_by_user_id,
                    ]);
                }

                foreach (VendorLedgerEntry::withoutGlobalScopes()->where('company_id', $source->id)->orderBy('entry_no')->get() as $vle) {
                    VendorLedgerEntry::withoutGlobalScopes()->create([
                        'company_id' => $newCompany->id,
                        'entry_no' => $vle->entry_no,
                        'vendor_id' => $vendMap[$vle->vendor_id],
                        'gl_register_id' => $glRegMap[$vle->gl_register_id],
                        'posting_date' => $vle->posting_date,
                        'document_type' => $vle->document_type,
                        'document_no' => $vle->document_no,
                        'description' => $vle->description,
                        'amount' => $vle->amount,
                        'remaining_amount' => $vle->remaining_amount,
                        'open' => $vle->open,
                        'dimension_set_id' => $vle->dimension_set_id ? ($dimSetMap[$vle->dimension_set_id] ?? null) : null,
                        'created_by_user_id' => $vle->created_by_user_id,
                    ]);
                }

                foreach (VatEntry::withoutGlobalScopes()->where('company_id', $source->id)->orderBy('entry_no')->get() as $vat) {
                    VatEntry::withoutGlobalScopes()->create([
                        'company_id' => $newCompany->id,
                        'entry_no' => $vat->entry_no,
                        'gl_register_id' => $glRegMap[$vat->gl_register_id],
                        'posting_date' => $vat->posting_date,
                        'document_type' => $vat->document_type,
                        'document_no' => $vat->document_no,
                        'type' => $vat->type,
                        'vat_bus_posting_group_id' => $vat->vat_bus_posting_group_id ? ($vatBusMap[$vat->vat_bus_posting_group_id] ?? null) : null,
                        'vat_prod_posting_group_id' => $vat->vat_prod_posting_group_id ? ($vatProdMap[$vat->vat_prod_posting_group_id] ?? null) : null,
                        'base_amount' => $vat->base_amount,
                        'vat_amount' => $vat->vat_amount,
                        'vat_percent' => $vat->vat_percent,
                        'created_by_user_id' => $vat->created_by_user_id,
                    ]);
                }
            }

            $this->auditService->log($newCompany, $actor, 'company', "copy_{$mode}", $newCompany, null, [
                'source_company_id' => $source->id,
                'source_company_code' => $source->code,
                'include_master_items' => $includeMasterItems,
            ]);

            return $newCompany;
        });
    }

    /**
     * @param  class-string  $modelClass
     * @param  array<int, string>  $fields
     * @return array<int, int>
     */
    private function copySimpleTable(string $modelClass, int $sourceCompanyId, int $targetCompanyId, array $fields): array
    {
        $map = [];
        $rows = $modelClass::withoutGlobalScopes()->where('company_id', $sourceCompanyId)->get();
        foreach ($rows as $row) {
            $attrs = ['company_id' => $targetCompanyId];
            foreach ($fields as $field) {
                $attrs[$field] = $row->{$field};
            }
            $clone = $modelClass::withoutGlobalScopes()->create($attrs);
            $map[$row->id] = $clone->id;
        }

        return $map;
    }

    /**
     * Permanently delete a non-demo company and all of its company-scoped ledgers, master records, and permissions
     * in strict child-to-parent order so relational FK checks succeed across SQLite and MySQL.
     */
    public function deleteCompany(Company $company, User $actor): void
    {
        if ($company->is_demo) {
            throw new InvalidArgumentException('The demo company cannot be deleted.');
        }

        $companyId = $company->id;

        DB::transaction(function () use ($companyId): void {
            $userIds = DB::table('company_user')
                ->where('company_id', $companyId)
                ->pluck('user_id');

            $resolver = app(PermissionResolver::class);
            foreach ($userIds as $userId) {
                $resolver->forgetUserCache($companyId, (int) $userId);
            }

            DB::table('companies')->where('copied_from_company_id', $companyId)->update(['copied_from_company_id' => null]);

            if (Schema::hasTable('audit_logs')) {
                DB::table('audit_logs')->where('company_id', $companyId)->update(['company_id' => null]);
            }

            if (Schema::hasTable('item_categories')) {
                DB::table('item_categories')->where('company_id', $companyId)->update(['parent_id' => null]);
            }

            $tables = [
                'gl_item_ledger_relations',
                'item_application_entries',
                'value_entries',
                'item_ledger_entries',
                'gl_entries',
                'bank_account_ledger_entries',
                'customer_ledger_entries',
                'vendor_ledger_entries',
                'vat_entries',
                'expense_vouchers',
                'ecommerce_order_lines',
                'ecommerce_orders',
                'pos_payments',
                'pos_sale_lines',
                'pos_sales',
                'pos_shifts',
                'pos_tables',
                'purchase_order_lines',
                'purchase_orders',
                'item_recipe_lines',
                'item_recipes',
                'gen_journal_lines',
                'gen_journal_batches',
                'gl_registers',
                'item_variants',
                'item_units_of_measure',
                'items',
                'item_categories',
                'customers',
                'vendors',
                'bank_accounts',
                'general_posting_setups',
                'inventory_posting_setups',
                'vat_posting_setups',
                'customer_posting_groups',
                'vendor_posting_groups',
                'bank_account_posting_groups',
                'gl_accounts',
                'gen_bus_posting_groups',
                'gen_prod_posting_groups',
                'inventory_posting_groups',
                'vat_bus_posting_groups',
                'vat_prod_posting_groups',
                'dimension_set_entries',
                'dimension_sets',
                'dimension_values',
                'dimensions',
                'locations',
                'accounting_periods',
                'no_series_lines',
                'no_series',
                'company_user_roles',
                'role_permissions',
                'roles',
                'company_user',
                'company_features',
            ];

            foreach ($tables as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->where('company_id', $companyId)->delete();
                }
            }

            DB::table('companies')->where('id', $companyId)->delete();
        });

        Storage::disk('public')->deleteDirectory("products/company-{$companyId}");
    }

    private function attachUserWithRole(Company $company, User $user, Role $role): void
    {
        DB::table('company_user')->updateOrInsert(
            ['company_id' => $company->id, 'user_id' => $user->id],
            ['is_default' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]
        );

        DB::table('company_user_roles')->updateOrInsert(
            ['company_id' => $company->id, 'user_id' => $user->id, 'role_id' => $role->id],
            ['created_at' => now(), 'updated_at' => now()]
        );
    }
}
