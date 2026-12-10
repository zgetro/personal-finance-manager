<?php

namespace Database\Seeders;

use App\Enums\AccountType;
use App\Enums\AssetType;
use App\Enums\BudgetPeriod;
use App\Enums\ConsentDataClass;
use App\Enums\HouseholdRole;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Budget;
use App\Models\CategorizationRule;
use App\Models\Category;
use App\Models\Consent;
use App\Models\Goal;
use App\Models\GoalContribution;
use App\Models\Household;
use App\Models\HouseholdMember;
use App\Models\ImportBatch;
use App\Models\InvestmentAsset;
use App\Models\InvestmentValuation;
use App\Models\RawImportRow;
use App\Models\Transaction;
use App\Models\User;
use App\Services\HouseholdProvisioner;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DemoDataSeeder extends Seeder
{
    protected User $owner;

    protected User $partner;

    protected Household $household;

    /**
     * @var Collection<string, Category>
     */
    protected $categories;

    public function run(): void
    {
        $this->owner = User::query()->firstOrCreate(
            ['email' => 'demo@example.com'],
            [
                'name' => 'Aarav Sharma',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
            ],
        );

        $this->partner = User::query()->firstOrCreate(
            ['email' => 'priya@example.com'],
            [
                'name' => 'Priya Sharma',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
            ],
        );

        $this->household = $this->owner->household() ?? app(HouseholdProvisioner::class)->create($this->owner, [
            'name' => 'Sharma Family',
            'country_code' => 'IN',
            'currency_code' => 'INR',
            'timezone' => 'Asia/Kolkata',
            'financial_year_start_month' => 4,
        ]);

        HouseholdMember::query()->firstOrCreate(
            ['household_id' => $this->household->id, 'user_id' => $this->owner->id],
            [
                'role' => HouseholdRole::Owner,
                'can_view_all_finances' => true,
                'joined_at' => now()->subMonths(8),
            ],
        );

        HouseholdMember::query()->firstOrCreate(
            ['household_id' => $this->household->id, 'user_id' => $this->partner->id],
            [
                'role' => HouseholdRole::Member,
                'can_view_all_finances' => false,
                'joined_at' => now()->subMonths(6),
            ],
        );

        $this->categories = $this->household->categories()->get()->keyBy('name');

        if ($this->household->accounts()->exists()) {
            return;
        }

        $accounts = $this->seedAccounts();
        $this->seedTransactions($accounts);
        $this->seedPlanning($accounts);
        $this->seedInvestments($accounts);
        $this->seedRules();
        $this->seedImportHistory($accounts['checking']);
        $this->seedConsents();

        AuditLog::record($this->household, $this->owner, 'demo.seeded', $this->household, [], [
            'note' => 'Demo household seeded with sample finance data.',
        ]);
    }

    /**
     * @return array<string, Account>
     */
    protected function seedAccounts(): array
    {
        $definitions = [
            'checking' => ['HDFC Salary Account', 'HDFC Bank', AccountType::Checking, $this->owner, 285000_00, '•••• 4821'],
            'partner_checking' => ['Priya Salary Account', 'Axis Bank', AccountType::Checking, $this->partner, 142000_00, '•••• 6318'],
            'savings' => ['HDFC Savings', 'HDFC Bank', AccountType::Savings, $this->owner, 940000_00, '•••• 9930'],
            'card' => ['ICICI Credit Card', 'ICICI Bank', AccountType::CreditCard, $this->owner, 0, '•••• 7712'],
            'partner_card' => ['Axis Credit Card', 'Axis Bank', AccountType::CreditCard, $this->partner, 0, '•••• 2046'],
            'cash' => ['Household Cash', null, AccountType::Cash, $this->partner, 18000_00, null],
            'loan' => ['Home Loan', 'SBI', AccountType::Loan, $this->owner, 4250000_00, '•••• 1104'],
            'brokerage' => ['Zerodha Investments', 'Zerodha', AccountType::Investment, $this->owner, 150000_00, null],
        ];

        $accounts = [];

        foreach ($definitions as $key => [$name, $institution, $type, $member, $opening, $masked]) {
            $accounts[$key] = Account::create([
                'household_id' => $this->household->id,
                'member_id' => $member->id,
                'name' => $name,
                'institution' => $institution,
                'type' => $type,
                'currency_code' => 'INR',
                'masked_number' => $masked,
                'opening_balance_minor' => $opening,
                'opening_balance_date' => now()->subMonths(7)->startOfMonth(),
                'status' => 'active',
            ]);
        }

        return $accounts;
    }

    /**
     * @param  array<string, Account>  $accounts
     */
    protected function seedTransactions(array $accounts): void
    {
        for ($monthOffset = 5; $monthOffset >= 0; $monthOffset--) {
            $month = now()->subMonthsNoOverflow($monthOffset);
            $this->seedMonth($accounts, $month);
        }

        $this->seedReviewQueue($accounts);
    }

    /**
     * @param  array<string, Account>  $accounts
     */
    protected function seedMonth(array $accounts, CarbonImmutable $month): void
    {
        $checking = $accounts['checking'];
        $partnerChecking = $accounts['partner_checking'];
        $savings = $accounts['savings'];
        $card = $accounts['card'];
        $partnerCard = $accounts['partner_card'];
        $cash = $accounts['cash'];
        $brokerage = $accounts['brokerage'];

        $this->entry($checking, $month->copy()->day(1), 'Monthly salary — Acme Technologies', 18500000, 'Salary', 'credit', TransactionType::Income);
        $this->entry($checking, $month->copy()->day(12), 'Freelance design invoice', 2450000, 'Business income', 'credit', TransactionType::Income);
        $this->entry($partnerChecking, $month->copy()->day(1), 'Monthly salary — Product Studio', 9200000, 'Salary', 'credit', TransactionType::Income);
        $this->entry($partnerChecking, $month->copy()->day(14), 'Design workshop payout', 1850000, 'Business income', 'credit', TransactionType::Income);
        $this->entry($checking, $month->copy()->day(5), 'House rent', 4200000, 'Rent', 'debit', TransactionType::Expense);
        $this->entry($checking, $month->copy()->day(8), 'Electricity and water bill', 485000, 'Utilities', 'debit', TransactionType::Expense);
        $this->entry($checking, $month->copy()->day(9), 'Airtel broadband', 119900, 'Utilities', 'debit', TransactionType::Expense);
        $this->entry($checking, $month->copy()->day(15), 'LIC insurance premium', 320000, 'Insurance', 'debit', TransactionType::Expense);
        $this->entry($checking, $month->copy()->day(20), 'School tuition fees', 850000, 'Education', 'debit', TransactionType::Expense);

        $this->entry($card, $month->copy()->day(3), 'BigBasket groceries', random_int(2800, 6200) * 100, 'Groceries', 'debit', TransactionType::Expense);
        $this->entry($card, $month->copy()->day(6), 'Swiggy order', random_int(450, 1450) * 100, 'Dining', 'debit', TransactionType::Expense);
        $this->entry($card, $month->copy()->day(11), 'Amazon purchase', random_int(1800, 8900) * 100, 'Shopping', 'debit', TransactionType::Expense);
        $this->entry($card, $month->copy()->day(18), 'Zomato dinner', random_int(700, 2200) * 100, 'Dining', 'debit', TransactionType::Expense);
        $this->entry($card, $month->copy()->day(22), 'Uber rides', random_int(280, 900) * 100, 'Transport', 'debit', TransactionType::Expense);
        $this->entry($card, $month->copy()->day(24), 'Apollo Pharmacy', random_int(350, 1800) * 100, 'Health', 'debit', TransactionType::Expense);
        $this->entry($card, $month->copy()->day(26), 'Netflix subscription', 64900, 'Entertainment', 'debit', TransactionType::Expense);
        $this->entry($partnerCard, $month->copy()->day(4), 'DMart groceries', random_int(2200, 4800) * 100, 'Groceries', 'debit', TransactionType::Expense);
        $this->entry($partnerCard, $month->copy()->day(7), 'Starbucks coffee', random_int(350, 850) * 100, 'Dining', 'debit', TransactionType::Expense);
        $this->entry($partnerCard, $month->copy()->day(13), 'Myntra purchase', random_int(1500, 6500) * 100, 'Shopping', 'debit', TransactionType::Expense);
        $this->entry($partnerCard, $month->copy()->day(19), 'Cult.fit membership', 249900, 'Health', 'debit', TransactionType::Expense);
        $this->entry($partnerCard, $month->copy()->day(23), 'Metro and cab fares', random_int(700, 1800) * 100, 'Transport', 'debit', TransactionType::Expense);
        $this->entry($partnerCard, $month->copy()->day(27), 'BookMyShow tickets', random_int(800, 2200) * 100, 'Entertainment', 'debit', TransactionType::Expense);
        $this->entry($cash, $month->copy()->day(4), 'Weekend market groceries', random_int(900, 2400) * 100, 'Groceries', 'debit', TransactionType::Expense);
        $this->entry($cash, $month->copy()->day(16), 'Local vegetables and fruit', random_int(400, 1000) * 100, 'Groceries', 'debit', TransactionType::Expense);

        $this->transfer($checking, $savings, $month->copy()->day(25), 'Monthly savings transfer', 2000000);
        $this->transfer($checking, $brokerage, $month->copy()->day(10), 'SIP to index fund', 1500000);
        $this->transfer($checking, $card, $month->copy()->day(28), 'Credit card bill payment', random_int(12000, 18000) * 100);
    }

    /**
     * @param  array<string, Account>  $accounts
     */
    protected function seedReviewQueue(array $accounts): void
    {
        $card = $accounts['card'];

        $this->entry($card, now()->subDays(2), 'SWIGGY BANGALORE', 74900, 'Dining', 'debit', TransactionType::Expense, TransactionStatus::Suggested, suggested: true);
        $this->entry($card, now()->subDays(3), 'AMAZON PAY INDIA', 329900, 'Shopping', 'debit', TransactionType::Expense, TransactionStatus::Suggested, suggested: true);
        $this->entry($card, now()->subDays(4), 'UNKNOWN MERCHANT 8841', 185000, null, 'debit', TransactionType::Expense, TransactionStatus::NeedsReview);
        $this->entry($card, now()->subDays(1), 'Blue Tokai Coffee', 46000, 'Dining', 'debit', TransactionType::Expense, TransactionStatus::Suggested, suggested: true);
    }

    /**
     * @param  array<string, Account>  $accounts
     */
    protected function seedPlanning(array $accounts): void
    {
        $budgets = [
            ['Groceries', 1400000, BudgetPeriod::Monthly],
            ['Dining', 800000, BudgetPeriod::Monthly],
            ['Utilities', 700000, BudgetPeriod::Monthly],
            ['Transport', 600000, BudgetPeriod::Monthly],
            ['Shopping', 1200000, BudgetPeriod::Monthly],
        ];

        foreach ($budgets as [$categoryName, $amount, $period]) {
            Budget::create([
                'household_id' => $this->household->id,
                'member_id' => null,
                'category_id' => $this->categories->get($categoryName)?->id,
                'name' => $categoryName.' budget',
                'amount_minor' => $amount,
                'period' => $period,
                'starts_on' => now()->startOfMonth(),
                'is_active' => true,
            ]);
        }

        $emergency = Goal::create([
            'household_id' => $this->household->id,
            'member_id' => $this->owner->id,
            'name' => 'Emergency fund',
            'description' => 'Six months of essential household expenses.',
            'target_amount_minor' => 50000000,
            'currency_code' => 'INR',
            'start_date' => now()->subMonths(8)->startOfMonth(),
            'target_date' => now()->addMonths(10)->endOfMonth(),
            'priority' => 'high',
            'status' => 'active',
        ]);

        $japan = Goal::create([
            'household_id' => $this->household->id,
            'member_id' => $this->partner->id,
            'name' => 'Japan family trip',
            'description' => 'Two-week trip planned for next spring.',
            'target_amount_minor' => 35000000,
            'currency_code' => 'INR',
            'start_date' => now()->subMonths(4)->startOfMonth(),
            'target_date' => now()->addMonths(8)->endOfMonth(),
            'priority' => 'medium',
            'status' => 'active',
        ]);

        $laptop = Goal::create([
            'household_id' => $this->household->id,
            'member_id' => $this->owner->id,
            'name' => 'New workstation',
            'description' => 'Replace the ageing laptop used for freelance work.',
            'target_amount_minor' => 22000000,
            'currency_code' => 'INR',
            'start_date' => now()->startOfMonth(),
            'target_date' => now()->addMonths(4)->endOfMonth(),
            'priority' => 'low',
            'status' => 'active',
        ]);

        foreach ([3_200_000, 4_500_000, 6_000_000, 5_500_000, 4_800_000, 4_200_000] as $index => $amount) {
            GoalContribution::create([
                'goal_id' => $emergency->id,
                'user_id' => $this->owner->id,
                'amount_minor' => $amount,
                'contributed_on' => now()->subMonths(5 - $index)->day(14),
                'notes' => 'Monthly automatic contribution',
            ]);
        }

        foreach ([2_500_000, 3_000_000, 2_000_000] as $index => $amount) {
            GoalContribution::create([
                'goal_id' => $japan->id,
                'user_id' => $this->partner->id,
                'amount_minor' => $amount,
                'contributed_on' => now()->subMonths(3 - $index)->day(20),
            ]);
        }
    }

    /**
     * @param  array<string, Account>  $accounts
     */
    protected function seedInvestments(array $accounts): void
    {
        $holdings = [
            ['Nifty 50 Index ETF', 'NIFTYBEES', AssetType::Etf, 850, 20000000, 24850000, 85.5],
            ['HDFC Bank', 'HDFCBANK', AssetType::Stock, 60, 9500000, 10420000, 60],
            ['Sovereign Gold Bond', 'SGB2030', AssetType::Gold, 40, 6400000, 7820000, 40],
            ['Parag Parikh Flexi Cap', 'PPFCF', AssetType::MutualFund, 1200, 7200000, 8640000, 1200],
            ['Corporate Bond Fund', 'BNDFUND', AssetType::Bond, 500, 5000000, 5240000, 500],
        ];

        foreach ($holdings as [$name, $symbol, $type, $quantity, $cost, $value, $units]) {
            $asset = InvestmentAsset::create([
                'household_id' => $this->household->id,
                'member_id' => $this->owner->id,
                'account_id' => $accounts['brokerage']->id,
                'name' => $name,
                'symbol' => $symbol,
                'asset_type' => $type,
                'currency_code' => 'INR',
                'quantity' => $units,
                'avg_cost_minor' => $cost,
                'current_value_minor' => $value,
                'valuation_source' => 'manual',
                'valued_at' => now(),
            ]);

            InvestmentValuation::create([
                'investment_asset_id' => $asset->id,
                'value_minor' => $value,
                'valued_on' => now()->toDateString(),
                'source' => 'manual',
            ]);
        }
    }

    protected function seedRules(): void
    {
        $rules = [
            ['Swiggy orders', 'merchant', 'contains', 'swiggy', 'Dining'],
            ['Zomato orders', 'merchant', 'contains', 'zomato', 'Dining'],
            ['BigBasket groceries', 'merchant', 'contains', 'bigbasket', 'Groceries'],
            ['Salary credits', 'description', 'contains', 'salary', 'Salary'],
        ];

        foreach ($rules as [$name, $field, $type, $value, $categoryName]) {
            $category = $this->categories->get($categoryName);

            if (! $category) {
                continue;
            }

            CategorizationRule::create([
                'household_id' => $this->household->id,
                'member_id' => null,
                'name' => $name,
                'match_field' => $field,
                'match_type' => $type,
                'match_value' => $value,
                'category_id' => $category->id,
                'priority' => 20,
                'is_active' => true,
            ]);
        }
    }

    protected function seedImportHistory(Account $account): void
    {
        $batch = ImportBatch::create([
            'household_id' => $this->household->id,
            'account_id' => $account->id,
            'user_id' => $this->owner->id,
            'original_filename' => 'hdfc-statement-nov-2026.csv',
            'stored_path' => 'imports/demo/hdfc-statement-nov-2026.csv',
            'file_hash' => hash('sha256', 'demo-statement'),
            'format' => 'csv',
            'status' => 'committed',
            'rows_total' => 4,
            'rows_committed' => 3,
            'rows_duplicate' => 1,
            'rows_failed' => 0,
            'committed_at' => now()->subDays(9),
        ]);

        $rows = [
            [2, '2026-11-01', 'Monthly salary — Acme Technologies', 18500000, 'credit', 'ready', 'Salary'],
            [3, '2026-11-03', 'BigBasket groceries', 412000, 'debit', 'ready', 'Groceries'],
            [4, '2026-11-05', 'Uber rides', 68000, 'debit', 'ready', 'Transport'],
            [5, '2026-11-01', 'Monthly salary — Acme Technologies', 18500000, 'credit', 'duplicate', 'Salary'],
        ];

        foreach ($rows as [$rowNumber, $date, $description, $amount, $direction, $status, $categoryName]) {
            $category = $this->categories->get($categoryName);

            RawImportRow::create([
                'import_batch_id' => $batch->id,
                'row_number' => $rowNumber,
                'raw_values' => [
                    'Date' => $date,
                    'Description' => $description,
                    'Amount' => $direction === 'credit' ? (string) ($amount / 100) : '-'.($amount / 100),
                ],
                'normalized' => [
                    'transaction_date' => $date,
                    'description' => $description,
                    'merchant' => null,
                    'amount_minor' => $amount,
                    'currency_code' => 'INR',
                    'direction' => $direction,
                    'type' => $direction === 'credit' ? 'income' : 'expense',
                    'category_id' => $category?->id,
                    'suggestion_confidence' => 72,
                    'suggestion_source' => 'keyword',
                    'fingerprint' => sha1($description.$amount.$date),
                    'duplicate' => $status === 'duplicate',
                ],
                'status' => $status,
            ]);
        }
    }

    protected function seedConsents(): void
    {
        foreach (ConsentDataClass::cases() as $dataClass) {
            Consent::create([
                'user_id' => $this->owner->id,
                'household_id' => $this->household->id,
                'data_class' => $dataClass->value,
                'purpose' => $dataClass->label(),
                'policy_version' => '1.1',
                'granted' => false,
            ]);
        }
    }

    protected function entry(
        Account $account,
        CarbonImmutable $date,
        string $description,
        int $amountMinor,
        ?string $categoryName,
        string $direction,
        TransactionType $type,
        TransactionStatus $status = TransactionStatus::Verified,
        bool $suggested = false,
    ): Transaction {
        $category = $categoryName ? $this->categories->get($categoryName) : null;
        $memberId = $account->member_id;

        return Transaction::create([
            'household_id' => $this->household->id,
            'account_id' => $account->id,
            'member_id' => $memberId,
            'category_id' => $suggested ? null : $category?->id,
            'suggested_category_id' => $suggested ? $category?->id : null,
            'transaction_date' => $date->toDateString(),
            'description' => $description,
            'merchant' => Str::of($description)->before(' — ')->limit(30, '')->toString() ?: null,
            'amount_minor' => $amountMinor,
            'base_amount_minor' => $amountMinor,
            'currency_code' => 'INR',
            'direction' => $direction,
            'type' => $type,
            'status' => $status,
            'suggestion_source' => $suggested ? 'user_rule' : null,
            'suggestion_confidence' => $suggested ? 92 : null,
            'fingerprint' => sha1($account->id.'|'.$date->toDateString().'|'.$amountMinor.'|'.$direction.'|'.strtolower($description)),
            'created_by' => $this->owner->id,
            'verified_by' => $status->isSettled() ? $this->owner->id : null,
            'verified_at' => $status->isSettled() ? $date : null,
        ]);
    }

    protected function transfer(Account $from, Account $to, CarbonImmutable $date, string $description, int $amountMinor): void
    {
        $category = $this->categories->get('Transfers');
        $groupId = (string) Str::uuid();

        $out = Transaction::create([
            'household_id' => $this->household->id,
            'account_id' => $from->id,
            'member_id' => $from->member_id,
            'category_id' => $category?->id,
            'transaction_date' => $date->toDateString(),
            'description' => $description,
            'amount_minor' => $amountMinor,
            'base_amount_minor' => $amountMinor,
            'currency_code' => 'INR',
            'direction' => 'debit',
            'type' => TransactionType::Transfer,
            'status' => TransactionStatus::Verified,
            'transfer_group' => $groupId,
            'created_by' => $this->owner->id,
            'verified_by' => $this->owner->id,
            'verified_at' => $date,
        ]);

        $in = Transaction::create([
            'household_id' => $this->household->id,
            'account_id' => $to->id,
            'member_id' => $to->member_id,
            'category_id' => $category?->id,
            'transaction_date' => $date->toDateString(),
            'description' => $description,
            'amount_minor' => $amountMinor,
            'base_amount_minor' => $amountMinor,
            'currency_code' => 'INR',
            'direction' => 'credit',
            'type' => TransactionType::Transfer,
            'status' => TransactionStatus::Verified,
            'transfer_group' => $groupId,
            'related_transaction_id' => $out->id,
            'created_by' => $this->owner->id,
            'verified_by' => $this->owner->id,
            'verified_at' => $date,
        ]);

        $out->update(['related_transaction_id' => $in->id]);
    }
}
