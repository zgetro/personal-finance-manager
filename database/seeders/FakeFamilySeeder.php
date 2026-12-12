<?php

namespace Database\Seeders;

use App\Enums\AccountType;
use App\Enums\AssetType;
use App\Enums\BudgetPeriod;
use App\Enums\HouseholdRole;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Account;
use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\AssetOwnership;
use App\Models\AssetValuation;
use App\Models\AuditLog;
use App\Models\Budget;
use App\Models\Category;
use App\Models\Goal;
use App\Models\GoalContribution;
use App\Models\Household;
use App\Models\HouseholdMember;
use App\Models\InvestmentAsset;
use App\Models\InvestmentValuation;
use App\Models\Plugin as PluginModel;
use App\Models\Transaction;
use App\Models\User;
use App\Plugins\AssetsNetWorthPlugin;
use App\Plugins\PluginManager;
use App\Services\HouseholdProvisioner;
use Carbon\CarbonImmutable;
use Faker\Factory as FakerFactory;
use Faker\Generator as FakerGenerator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class FakeFamilySeeder extends Seeder
{
    public const OWNER_EMAIL = 'patriarch@fakefamily.test';

    public const PASSWORD = 'password';

    public const EMAIL_DOMAIN = 'fakefamily.test';

    /**
     * @var array<int, string>
     */
    public const PROFILES = ['poor', 'growing', 'micro'];

    /**
     * @var array<string, string>
     */
    public const PROFILE_LABELS = [
        'poor' => 'Poor net worth',
        'growing' => 'Growing net worth, big family',
        'micro' => 'Micro family, ultra-high net worth',
    ];

    public static bool $fresh = false;

    public static int $months = 6;

    public static string $profile = 'growing';

    public static function ownerEmail(): string
    {
        return static::$profile === 'micro'
            ? 'founder@'.self::EMAIL_DOMAIN
            : self::OWNER_EMAIL;
    }

    public bool $skipped = false;

    public ?Household $seededHousehold = null;

    protected FakerGenerator $faker;

    protected User $owner;

    protected Household $household;

    protected string $surname = '';

    /**
     * @var array<string, User>
     */
    protected array $members = [];

    /**
     * @var Collection<string, Category>
     */
    protected Collection $categories;

    /**
     * @var array<string, Account>
     */
    protected array $accounts = [];

    public function run(): void
    {
        $this->faker = FakerFactory::create('en_IN');

        if ($this->purgeRequested()) {
            $this->purgeExistingFamily();
        } elseif ($this->familyExists()) {
            $this->skipped = true;
            $this->command?->warn('A fake family already exists. Re-run with --fresh to replace it.');

            return;
        }

        $this->createMembers();
        $this->createHousehold();
        $this->enablePlugins();
        $this->createAccounts();
        $this->seedTransactions();
        $this->seedBudgets();
        $this->seedGoals();
        $this->seedInvestments();
        $this->seedAssets();

        AuditLog::record($this->household, $this->owner, 'demo.fake_family.seeded', $this->household, [], [
            'scenario' => static::$profile,
            'members' => count($this->members),
            'accounts' => count($this->accounts),
            'transactions' => $this->household->transactions()->count(),
            'assets' => $this->household->assets()->count(),
        ]);

        $this->seededHousehold = $this->household;

        $this->command?->info('Fake family seeded: '.$this->household->name);
        $this->command?->line('Scenario: '.self::PROFILE_LABELS[static::$profile]);
        $this->command?->line('Login: '.self::ownerEmail().' / '.self::PASSWORD);
    }

    protected function purgeRequested(): bool
    {
        return static::$fresh;
    }

    protected function familyExists(): bool
    {
        return User::query()
            ->where('email', 'like', '%@'.self::EMAIL_DOMAIN)
            ->exists();
    }

    protected function purgeExistingFamily(): void
    {
        $owners = User::query()
            ->where('email', 'like', '%@'.self::EMAIL_DOMAIN)
            ->get();

        foreach ($owners as $owner) {
            foreach ($owner->households()->pluck('households.id') as $householdId) {
                Household::query()->whereKey($householdId)->delete();
            }
        }

        User::query()
            ->where('email', 'like', '%@'.self::EMAIL_DOMAIN)
            ->delete();
    }

    /**
     * @return array<string, array{email: string, gender: string, role: HouseholdRole, can_view_all: bool, joined_years: int}>
     */
    protected function memberDefinitions(): array
    {
        return match (static::$profile) {
            'poor' => [
                'grandfather' => ['email' => 'patriarch', 'gender' => 'male', 'role' => HouseholdRole::Owner, 'can_view_all' => true, 'joined_years' => 35],
                'grandmother' => ['email' => 'matriarch', 'gender' => 'female', 'role' => HouseholdRole::Admin, 'can_view_all' => true, 'joined_years' => 35],
                'son' => ['email' => 'son', 'gender' => 'male', 'role' => HouseholdRole::Member, 'can_view_all' => false, 'joined_years' => 8],
                'daughter_in_law' => ['email' => 'daughter.in.law', 'gender' => 'female', 'role' => HouseholdRole::Member, 'can_view_all' => false, 'joined_years' => 7],
            ],
            'micro' => [
                'founder' => ['email' => 'founder', 'gender' => 'male', 'role' => HouseholdRole::Owner, 'can_view_all' => true, 'joined_years' => 15],
                'spouse' => ['email' => 'spouse', 'gender' => 'female', 'role' => HouseholdRole::Admin, 'can_view_all' => true, 'joined_years' => 12],
            ],
            default => [
                'grandfather' => ['email' => 'patriarch', 'gender' => 'male', 'role' => HouseholdRole::Owner, 'can_view_all' => true, 'joined_years' => 35],
                'grandmother' => ['email' => 'matriarch', 'gender' => 'female', 'role' => HouseholdRole::Admin, 'can_view_all' => true, 'joined_years' => 35],
                'elder_son' => ['email' => 'elder.son', 'gender' => 'male', 'role' => HouseholdRole::Member, 'can_view_all' => true, 'joined_years' => 11],
                'elder_wife' => ['email' => 'elder.daughter.in.law', 'gender' => 'female', 'role' => HouseholdRole::Member, 'can_view_all' => false, 'joined_years' => 9],
                'younger_son' => ['email' => 'younger.son', 'gender' => 'male', 'role' => HouseholdRole::Member, 'can_view_all' => false, 'joined_years' => 4],
                'younger_wife' => ['email' => 'younger.daughter.in.law', 'gender' => 'female', 'role' => HouseholdRole::Member, 'can_view_all' => false, 'joined_years' => 1],
                'canada_son' => ['email' => 'canada.son', 'gender' => 'male', 'role' => HouseholdRole::Viewer, 'can_view_all' => false, 'joined_years' => 3],
            ],
        };
    }

    protected function ownerKey(): string
    {
        return static::$profile === 'micro' ? 'founder' : 'grandfather';
    }

    protected function createMembers(): void
    {
        $this->surname = $this->faker->lastName();

        foreach ($this->memberDefinitions() as $key => $definition) {
            $firstName = $definition['gender'] === 'female'
                ? $this->faker->firstNameFemale()
                : $this->faker->firstNameMale();

            $user = User::query()->updateOrCreate(
                ['email' => $definition['email'].'@'.self::EMAIL_DOMAIN],
                [
                    'name' => $firstName.' '.$this->surname,
                    'password' => Hash::make(self::PASSWORD),
                ],
            );

            $user->forceFill(['email_verified_at' => now()])->save();

            $this->members[$key] = $user;
        }

        $this->owner = $this->members[$this->ownerKey()];
    }

    protected function createHousehold(): void
    {
        $this->household = app(HouseholdProvisioner::class)->create($this->owner, [
            'name' => $this->surname.' Family',
            'country_code' => 'IN',
            'currency_code' => 'INR',
            'timezone' => 'Asia/Kolkata',
            'financial_year_start_month' => 4,
        ]);

        foreach ($this->memberDefinitions() as $key => $definition) {
            HouseholdMember::query()->updateOrCreate(
                [
                    'household_id' => $this->household->id,
                    'user_id' => $this->members[$key]->id,
                ],
                [
                    'role' => $definition['role'],
                    'currency_code' => 'INR',
                    'can_view_all_finances' => $definition['can_view_all'],
                    'joined_at' => now()->subYears($definition['joined_years']),
                ],
            );
        }

        $this->categories = $this->household->categories()->get()->keyBy('name');
    }

    protected function enablePlugins(): void
    {
        $manager = app(PluginManager::class);

        foreach ([AssetsNetWorthPlugin::KEY, 'multi-currency'] as $key) {
            $manager->setEnabled($key, true, $this->household);

            PluginModel::query()->where('key', $key)->update([
                'status' => 'healthy',
                'status_message' => 'Enabled by the fake family seeder.',
                'last_checked_at' => now(),
            ]);
        }
    }

    protected function createAccounts(): void
    {
        match (static::$profile) {
            'poor' => $this->createPoorAccounts(),
            'micro' => $this->createMicroAccounts(),
            default => $this->createGrowingAccounts(),
        };
    }

    protected function createPoorAccounts(): void
    {
        $definitions = [
            'grandfather_cash' => [
                'Small Shop Cash Box', null, AccountType::Cash, 'grandfather',
                8000_00, null, 'INR',
                'Runs a small neighbourhood shop with modest daily sales.',
            ],
            'grandmother_savings' => [
                'Self-Help Group Savings', 'India Post', AccountType::Savings, 'grandmother',
                12000_00, '•••• 4482', 'INR',
                'Sells seasonal goods when work is available. Saves through a women’s self-help group.',
            ],
            'son_checking' => [
                'Jan Dhan Account', 'State Bank of India', AccountType::Checking, 'son',
                5000_00, '•••• 7734', 'INR',
                'Works as a delivery supervisor on a modest salary.',
            ],
            'daughter_in_law_checking' => [
                'Bank of Baroda Account', 'Bank of Baroda', AccountType::Checking, 'daughter_in_law',
                3000_00, '•••• 2011', 'INR',
                'Works part-time at a tailoring unit.',
            ],
            'family_cash' => [
                'Household Cash', null, AccountType::Cash, 'grandmother',
                2000_00, null, 'INR',
                'Weekly groceries and essentials.',
            ],
            'money_lender_loan' => [
                'Money Lender Loan', null, AccountType::Loan, 'son',
                250000_00, null, 'INR',
                'High-interest informal loan taken during a medical emergency.',
            ],
        ];

        $this->createAccountRecords($definitions);
    }

    protected function createMicroAccounts(): void
    {
        $definitions = [
            'founder_current' => [
                'Family Office Current Account', 'Axis Bank', AccountType::Checking, 'founder',
                50000000_00, '•••• 1001', 'INR',
                'Founder and promoter. Receives business distributions and salary through the family office.',
            ],
            'founder_savings' => [
                'Family Office Savings', 'Axis Bank', AccountType::Savings, 'founder',
                200000000_00, '•••• 1002', 'INR',
                'Liquidity buffer for the family office and private investments.',
            ],
            'spouse_current' => [
                'Spouse Salary Account', 'HDFC Bank', AccountType::Checking, 'spouse',
                20000000_00, '•••• 2001', 'INR',
                'Runs a boutique design studio and manages the household’s lifestyle spending.',
            ],
            'family_investment' => [
                'Family Investment Account', 'Zerodha', AccountType::Investment, 'founder',
                150000000_00, null, 'INR',
                'Market-linked investments, private equity calls and angel investments.',
            ],
            'family_card' => [
                'Black Metal Credit Card', 'HDFC Bank', AccountType::CreditCard, 'spouse',
                0, '•••• 9001', 'INR',
                'Household lifestyle, travel and dining card.',
            ],
        ];

        $this->createAccountRecords($definitions);
    }

    /**
     * @param  array<string, array{0: string, 1: string|null, 2: AccountType, 3: string, 4: int, 5: string|null, 6: string, 7: string}>  $definitions
     */
    protected function createAccountRecords(array $definitions): void
    {
        foreach ($definitions as $key => [$name, $institution, $type, $memberKey, $opening, $masked, $currency, $notes]) {
            $this->accounts[$key] = Account::query()->create([
                'household_id' => $this->household->id,
                'member_id' => $this->members[$memberKey]->id,
                'name' => $name,
                'institution' => $institution,
                'type' => $type,
                'currency_code' => $currency,
                'masked_number' => $masked,
                'opening_balance_minor' => $opening,
                'opening_balance_date' => CarbonImmutable::now()->subMonthsNoOverflow(max(1, static::$months))->startOfMonth(),
                'status' => 'active',
                'notes' => $notes,
            ]);
        }
    }

    protected function createGrowingAccounts(): void
    {
        $definitions = [
            'shop' => [
                'Hardware Shop Current Account', 'Canara Bank', AccountType::Checking, 'grandfather',
                250000_00, '•••• 4812', 'INR',
                'Runs the family hardware shop. Business receipts and stock purchases flow through this account.',
            ],
            'grandfather_savings' => [
                'SBI Savings', 'State Bank of India', AccountType::Savings, 'grandfather',
                850000_00, '•••• 7734', 'INR',
                'Retirement savings and family contributions.',
            ],
            'grandmother_savings' => [
                'Post Office Savings', 'India Post', AccountType::Savings, 'grandmother',
                325000_00, '•••• 1189', 'INR',
                'Sells seasonal festive goods and owns the hardware shop.',
            ],
            'family_cash' => [
                'Family Household Cash', null, AccountType::Cash, 'grandmother',
                45000_00, null, 'INR',
                'Day-to-day groceries, vegetables and household sundries.',
            ],
            'elder_checking' => [
                'HDFC Salary Account', 'HDFC Bank', AccountType::Checking, 'elder_son',
                185000_00, '•••• 6207', 'INR',
                'Senior manager. Earns around ₹2,00,000 a month and lives with his parents.',
            ],
            'elder_savings' => [
                'HDFC Savings', 'HDFC Bank', AccountType::Savings, 'elder_son',
                540000_00, '•••• 9021', 'INR',
                'Family savings for school fees and the new baby.',
            ],
            'elder_card' => [
                'HDFC Credit Card', 'HDFC Bank', AccountType::CreditCard, 'elder_son',
                0, '•••• 3318', 'INR',
                'Shared family card used for groceries, shopping and fuel.',
            ],
            'elder_wife_savings' => [
                'ICICI Savings', 'ICICI Bank', AccountType::Savings, 'elder_wife',
                410000_00, '•••• 5520', 'INR',
                'On a career break during pregnancy. Mother of two girls, aged 7 and 3.',
            ],
            'younger_checking' => [
                'Axis Salary Account', 'Axis Bank', AccountType::Checking, 'younger_son',
                72000_00, '•••• 7441', 'INR',
                'Earns around ₹70,000 a month. Shares household chores with his wife.',
            ],
            'younger_savings' => [
                'Axis Savings', 'Axis Bank', AccountType::Savings, 'younger_son',
                135000_00, '•••• 8006', 'INR',
                'Savings for the couple, married a year ago.',
            ],
            'younger_wife_checking' => [
                'Kotak Salary Account', 'Kotak Mahindra Bank', AccountType::Checking, 'younger_wife',
                68000_00, '•••• 2745', 'INR',
                'Earns around ₹60,000 a month and splits housework with her husband.',
            ],
            'younger_wife_savings' => [
                'Kotak Savings', 'Kotak Mahindra Bank', AccountType::Savings, 'younger_wife',
                94000_00, '•••• 9163', 'INR',
                'Joint-couple savings and travel fund.',
            ],
            'canada' => [
                'RBC Student Account', 'Royal Bank of Canada', AccountType::Checking, 'canada_son',
                300000, '•••• 4830', 'CAD',
                'Studying for the CA designation in Canada. Part-time campus job at CAD 8/hour, staying in a PG.',
            ],
        ];

        $this->createAccountRecords($definitions);
    }

    protected function seedTransactions(): void
    {
        $months = max(1, min(24, static::$months));

        for ($offset = $months - 1; $offset >= 0; $offset--) {
            $month = CarbonImmutable::now()->subMonthsNoOverflow($offset);

            match (static::$profile) {
                'poor' => $this->seedPoorMonth($month, $offset === 0),
                'micro' => $this->seedMicroMonth($month, $offset === 0),
                default => $this->seedGrowingMonth($month, $offset === 0),
            };
        }
    }

    protected function seedPoorMonth(CarbonImmutable $month, bool $currentMonth): void
    {
        $date = fn (int $day): CarbonImmutable => $this->dateInMonth($month, $day, $currentMonth);

        $shopIncome = $this->randomRupees(8000, 15000);
        $this->entry('grandfather_cash', $date(3), 'Small shop daily sales', $shopIncome, 'Business income', 'credit', TransactionType::Income);
        $this->entry('grandfather_cash', $date(7), 'Shop stock purchase', $this->randomRupees(4000, 8000), 'Other expense', 'debit', TransactionType::Expense);
        $this->entry('grandfather_cash', $date(10), 'Shop licence and cart rent', $this->randomRupees(800, 1500), 'Rent', 'debit', TransactionType::Expense);

        if (in_array((int) $month->month, [9, 10, 11, 12], true) || $this->faker->boolean(20)) {
            $this->entry('grandmother_savings', $date($this->faker->numberBetween(4, 16)), 'Seasonal goods sales', $this->randomRupees(2000, 5000), 'Business income', 'credit', TransactionType::Income);
        }

        $this->entry('son_checking', $date(1), 'Monthly salary — delivery supervisor', $this->randomRupees(22000, 30000), 'Salary', 'credit', TransactionType::Income);
        $this->entry('daughter_in_law_checking', $date(1), 'Part-time tailoring income', $this->randomRupees(10000, 15000), 'Salary', 'credit', TransactionType::Income);

        for ($i = 0; $i < 3; $i++) {
            $this->entry('family_cash', $date($this->faker->numberBetween(2, 27)), 'Local market groceries', $this->randomRupees(700, 1600), 'Groceries', 'debit', TransactionType::Expense);
        }

        $this->entry('son_checking', $date(5), 'House rent — one-room tenement', 7000_00, 'Rent', 'debit', TransactionType::Expense);
        $this->entry('son_checking', $date(8), 'Electricity and water', $this->randomRupees(700, 1500), 'Utilities', 'debit', TransactionType::Expense);
        $this->entry('son_checking', $date(12), 'School fees and books', $this->randomRupees(1000, 2000), 'Education', 'debit', TransactionType::Expense);
        $this->entry('son_checking', $date(15), 'Bus and auto fares', $this->randomRupees(400, 900), 'Transport', 'debit', TransactionType::Expense);
        $this->entry('son_checking', $date(18), 'Money lender interest', 3500_00, 'Other expense', 'debit', TransactionType::Expense);
        $this->entry('son_checking', $date(22), 'Medicines and clinic visit', $this->randomRupees(500, 1500), 'Health', 'debit', TransactionType::Expense);

        $this->transfer('son_checking', 'family_cash', $date(3), 'Household money', 4000_00);
        $this->transfer('grandfather_cash', 'family_cash', $date(4), 'Shop income for the house', 3000_00);
    }

    protected function seedMicroMonth(CarbonImmutable $month, bool $currentMonth): void
    {
        $date = fn (int $day): CarbonImmutable => $this->dateInMonth($month, $day, $currentMonth);

        $this->entry('founder_current', $date(1), 'Family office salary', 5000000_00, 'Salary', 'credit', TransactionType::Income);
        $this->entry('spouse_current', $date(1), 'Design studio salary', 1000000_00, 'Salary', 'credit', TransactionType::Income);

        if (in_array((int) $month->month, [3, 6, 9, 12], true)) {
            $this->entry('founder_current', $date(20), 'Quarterly business distribution', $this->randomRupees(25000000, 50000000), 'Business income', 'credit', TransactionType::Income);
        }

        $this->entry('founder_current', $date(5), 'Penthouse maintenance and staff', 500000_00, 'Other expense', 'debit', TransactionType::Expense);
        $this->entry('founder_current', $date(6), 'Household staff salaries', 300000_00, 'Other expense', 'debit', TransactionType::Expense);
        $this->entry('founder_current', $date(9), 'Private school fees', 200000_00, 'Education', 'debit', TransactionType::Expense);
        $this->entry('founder_current', $date(12), 'Family health insurance', 100000_00, 'Insurance', 'debit', TransactionType::Expense);
        $this->entry('founder_current', $date(15), 'Chauffeur and fuel', 50000_00, 'Transport', 'debit', TransactionType::Expense);
        $this->entry('founder_current', $date(18), 'International travel', $this->randomRupees(500000, 1200000), 'Travel', 'debit', TransactionType::Expense);
        $this->entry('founder_current', $date(22), 'Fine dining and events', $this->randomRupees(150000, 350000), 'Dining', 'debit', TransactionType::Expense);

        $this->entry('family_card', $date(7), 'Luxury retail — '.$this->faker->randomElement(['Louis Vuitton', 'Gucci', 'Tanishq', 'Taj Hotels']), $this->randomRupees(300000, 1000000), 'Shopping', 'debit', TransactionType::Expense);
        $this->entry('family_card', $date(19), 'Private aviation and concierge', $this->randomRupees(200000, 600000), 'Travel', 'debit', TransactionType::Expense);

        if ($this->faker->boolean(35)) {
            $this->entry('family_card', $date(25), 'Art and collectibles', $this->randomRupees(500000, 2500000), 'Other expense', 'debit', TransactionType::Expense);
        }

        $this->transfer('founder_current', 'family_investment', $date(24), 'Monthly investment allocation', 2000000_00);
        $this->transfer('founder_current', 'family_card', $date(28), 'Credit card settlement', $this->randomRupees(800000, 1800000));
    }

    protected function seedGrowingMonth(CarbonImmutable $month, bool $currentMonth): void
    {
        $date = fn (int $day): CarbonImmutable => $this->dateInMonth($month, $day, $currentMonth);

        // Grandfather's hardware shop: ₹80,000–₹1,50,000 a month.
        $shopIncome = $this->randomRupees(80000, 150000);
        $counterSales = (int) round($shopIncome * $this->faker->numberBetween(55, 75) / 100);

        $this->entry('shop', $date(3), 'Hardware shop counter sales', $counterSales, 'Business income', 'credit', TransactionType::Income);
        $this->entry('shop', $date(18), 'Contract supply — '.$this->faker->company(), $shopIncome - $counterSales, 'Business income', 'credit', TransactionType::Income);
        $this->entry('shop', $date(5), 'Hardware stock purchase — '.$this->faker->company(), $this->randomRupees(25000, 45000), 'Other expense', 'debit', TransactionType::Expense);
        $this->entry('shop', $date(7), 'Shop rent', 15000_00, 'Rent', 'debit', TransactionType::Expense);
        $this->entry('shop', $date(9), 'Shop electricity bill', $this->randomRupees(1800, 4500), 'Utilities', 'debit', TransactionType::Expense);
        $this->entry('shop', $date(26), 'Shop helper wages', $this->randomRupees(8000, 12000), 'Other expense', 'debit', TransactionType::Expense);

        // Grandmother's seasonal goods business: sometimes ₹20,000–₹40,000 a month.
        $festiveMonth = in_array((int) $month->month, [9, 10, 11, 12], true);

        if ($festiveMonth || $this->faker->boolean(25)) {
            $this->entry('grandmother_savings', $date($this->faker->numberBetween(4, 16)), 'Seasonal festive goods sales', $this->randomRupees(20000, 40000), 'Business income', 'credit', TransactionType::Income);
            $this->entry('grandmother_savings', $date($this->faker->numberBetween(2, 8)), 'Seasonal goods stock purchase', $this->randomRupees(5000, 15000), 'Other expense', 'debit', TransactionType::Expense);
        }

        // Shared household groceries bought by grandmother.
        $groceryStores = ['BigBasket', 'DMart', 'Reliance Fresh', 'More Supermarket', 'Local kirana'];

        for ($i = 0; $i < 3; $i++) {
            $this->entry('family_cash', $date($this->faker->numberBetween(2, 27)), $this->faker->randomElement($groceryStores).' groceries', $this->randomRupees(1500, 4500), 'Groceries', 'debit', TransactionType::Expense);
        }

        // Elder son: ₹2,00,000 a month, wife pregnant, two daughters aged 7 and 3.
        $this->entry('elder_checking', $date(1), 'Monthly salary — '.$this->faker->company().' (Senior Manager)', 200000_00, 'Salary', 'credit', TransactionType::Income);

        if ((int) $month->month === 12) {
            $this->entry('elder_checking', $date(20), 'Annual performance bonus', $this->randomRupees(25000, 60000), 'Salary', 'credit', TransactionType::Income);
        }

        $this->entry('elder_checking', $date(12), 'School fees — elder daughter (Grade 2)', 8500_00, 'Education', 'debit', TransactionType::Expense);
        $this->entry('elder_checking', $date(12), 'Daycare — younger daughter', 4500_00, 'Education', 'debit', TransactionType::Expense);
        $this->entry('elder_checking', $date(15), 'Prenatal checkup — '.$this->faker->company().' Hospital', $this->randomRupees(1500, 4000), 'Health', 'debit', TransactionType::Expense);
        $this->entry('elder_checking', $date(20), 'Family health insurance premium', 3200_00, 'Insurance', 'debit', TransactionType::Expense);
        $this->entry('elder_checking', $date(26), 'Netflix and Spotify', 899_00, 'Entertainment', 'debit', TransactionType::Expense);

        $this->entry('elder_card', $date(5), 'Amazon household shopping', $this->randomRupees(2000, 8000), 'Shopping', 'debit', TransactionType::Expense);
        $this->entry('elder_card', $date(8), 'Monthly grocery run — '.$this->faker->randomElement($groceryStores), $this->randomRupees(4000, 9000), 'Groceries', 'debit', TransactionType::Expense);
        $this->entry('elder_card', $date(11), 'Swiggy family dinner', $this->randomRupees(700, 2200), 'Dining', 'debit', TransactionType::Expense);
        $this->entry('elder_card', $date(17), 'Petrol — family car', $this->randomRupees(2500, 4500), 'Transport', 'debit', TransactionType::Expense);
        $this->entry('elder_card', $date(23), 'Apollo Pharmacy', $this->randomRupees(400, 1800), 'Health', 'debit', TransactionType::Expense);

        // Younger son and his wife: ₹70,000 and ₹60,000 a month.
        $this->entry('younger_checking', $date(1), 'Monthly salary — '.$this->faker->company().' (Consultant)', 70000_00, 'Salary', 'credit', TransactionType::Income);
        $this->entry('younger_wife_checking', $date(1), 'Monthly salary — '.$this->faker->company().' (Designer)', 60000_00, 'Salary', 'credit', TransactionType::Income);
        $this->entry('younger_checking', $date(5), 'House rent — 2BHK', 18000_00, 'Rent', 'debit', TransactionType::Expense);
        $this->entry('younger_checking', $date(6), 'Electricity bill', $this->randomRupees(1200, 2600), 'Utilities', 'debit', TransactionType::Expense);
        $this->entry('younger_checking', $date(8), 'Groceries — '.$this->faker->randomElement($groceryStores), $this->randomRupees(2500, 5000), 'Groceries', 'debit', TransactionType::Expense);
        $this->entry('younger_wife_checking', $date(9), 'Dinner out', $this->randomRupees(800, 2000), 'Dining', 'debit', TransactionType::Expense);
        $this->entry('younger_wife_checking', $date(12), 'Shopping — '.$this->faker->randomElement(['Amazon', 'Flipkart', 'Myntra']), $this->randomRupees(1000, 4000), 'Shopping', 'debit', TransactionType::Expense);
        $this->entry('younger_checking', $date(15), 'Metro and auto fares', $this->randomRupees(500, 1200), 'Transport', 'debit', TransactionType::Expense);

        // Canada son: part-time campus job at CAD 8/hour, staying in a PG.
        $hours = $this->faker->numberBetween(55, 85);

        $this->entry('canada', $date(10), sprintf('Part-time campus job — %d hrs @ CAD 8/hr', $hours), $hours * 8 * 100, 'Salary', 'credit', TransactionType::Income);
        $this->entry('canada', $date(2), 'PG rent — shared basement', 650_00, 'Rent', 'debit', TransactionType::Expense);
        $this->entry('canada', $date(7), 'Groceries — No Frills', $this->randomRupees(180, 260), 'Groceries', 'debit', TransactionType::Expense);
        $this->entry('canada', $date(9), 'TTC monthly transit pass', 128_00, 'Transport', 'debit', TransactionType::Expense);
        $this->entry('canada', $date(14), 'Rogers mobile plan', 45_00, 'Utilities', 'debit', TransactionType::Expense);
        $this->entry('canada', $date(20), 'Course materials and exam fees', 150_00, 'Education', 'debit', TransactionType::Expense);

        // Grandparents' health, fuel and household support.
        $this->entry('grandfather_savings', $date(11), 'Medicines — Apollo Pharmacy', $this->randomRupees(800, 2200), 'Health', 'debit', TransactionType::Expense);
        $this->entry('grandfather_savings', $date(14), 'Doctor consultation', $this->randomRupees(600, 1500), 'Health', 'debit', TransactionType::Expense);
        $this->entry('grandfather_savings', $date(16), 'Scooter petrol', $this->randomRupees(400, 900), 'Transport', 'debit', TransactionType::Expense);
        $this->entry('grandfather_savings', $date(8), 'Gas cylinder booking', $this->randomRupees(900, 1300), 'Utilities', 'debit', TransactionType::Expense);

        // Transfers between accounts.
        $this->transfer('shop', 'grandfather_savings', $date(19), 'Monthly shop profit transfer', 25000_00);
        $this->transfer('grandfather_savings', 'family_cash', $date(2), 'Monthly household contribution', 15000_00);
        $this->transfer('elder_checking', 'elder_savings', $date(25), 'Monthly savings transfer', 20000_00);
        $this->transfer('elder_checking', 'elder_card', $date(28), 'Credit card bill payment', $this->randomRupees(12000, 20000));
        $this->transfer('younger_checking', 'younger_savings', $date(25), 'Monthly savings transfer', 5000_00);
        $this->transfer('younger_wife_checking', 'younger_wife_savings', $date(26), 'Monthly savings transfer', 5000_00);
    }

    protected function seedBudgets(): void
    {
        $budgets = match (static::$profile) {
            'poor' => [
                ['Groceries', 'Groceries', 8000_00],
                ['Rent', 'Rent', 7000_00],
                ['Utilities', 'Utilities', 1500_00],
                ['Transport', 'Transport', 1000_00],
                ['Education', 'Education', 2000_00],
                ['Health', 'Health', 1500_00],
            ],
            'micro' => [
                ['Household and staff', 'Other expense', 3000000_00],
                ['Lifestyle and dining', 'Dining', 1500000_00],
                ['Shopping', 'Shopping', 2500000_00],
                ['Travel and aviation', 'Travel', 4000000_00],
                ['Education', 'Education', 500000_00],
                ['Health and insurance', 'Health', 400000_00],
            ],
            default => [
                ['Groceries', 'Groceries', 30000_00],
                ['Utilities', 'Utilities', 10000_00],
                ['Transport', 'Transport', 7000_00],
                ['Dining', 'Dining', 12000_00],
                ['Shopping', 'Shopping', 15000_00],
                ['Education', 'Education', 20000_00],
                ['Health', 'Health', 12000_00],
                ['Shop and business', 'Other expense', 60000_00],
            ],
        };

        foreach ($budgets as [$name, $categoryName, $amount]) {
            Budget::query()->create([
                'household_id' => $this->household->id,
                'member_id' => null,
                'category_id' => $this->categories->get($categoryName)?->id,
                'name' => $name.' budget',
                'amount_minor' => $amount,
                'period' => BudgetPeriod::Monthly,
                'starts_on' => CarbonImmutable::now()->startOfMonth(),
                'is_active' => true,
            ]);
        }
    }

    protected function seedGoals(): void
    {
        $goals = match (static::$profile) {
            'poor' => [
                [
                    'name' => 'Repay the money lender',
                    'description' => 'Clear the high-interest loan taken during a medical emergency.',
                    'target_amount_minor' => 80000_00,
                    'member' => 'son',
                    'target_date' => CarbonImmutable::now()->addMonths(18)->endOfMonth(),
                    'priority' => 'high',
                    'contributions' => [3000_00, 3000_00, 3000_00],
                ],
                [
                    'name' => 'Daughter’s school and books',
                    'description' => 'Fees, uniforms and books for the coming school year.',
                    'target_amount_minor' => 150000_00,
                    'member' => 'daughter_in_law',
                    'target_date' => CarbonImmutable::now()->addYears(3)->endOfMonth(),
                    'priority' => 'high',
                    'contributions' => [1500_00, 1500_00, 1500_00],
                ],
                [
                    'name' => 'Home repair fund',
                    'description' => 'Patch the roof, repair the door and replace the broken fan.',
                    'target_amount_minor' => 100000_00,
                    'member' => 'grandfather',
                    'target_date' => CarbonImmutable::now()->addYears(2)->endOfMonth(),
                    'priority' => 'medium',
                    'contributions' => [1000_00, 1000_00, 1000_00],
                ],
                [
                    'name' => 'Emergency health fund',
                    'description' => 'A small buffer for medicines and clinic visits.',
                    'target_amount_minor' => 200000_00,
                    'member' => 'grandmother',
                    'target_date' => CarbonImmutable::now()->addYears(2)->endOfMonth(),
                    'priority' => 'high',
                    'contributions' => [1000_00, 1500_00, 1500_00],
                ],
            ],
            'micro' => [
                [
                    'name' => 'Second home in the Alps',
                    'description' => 'A chalet for family holidays and board retreats.',
                    'target_amount_minor' => 500000000_00,
                    'member' => 'founder',
                    'target_date' => CarbonImmutable::now()->addYears(3)->endOfMonth(),
                    'priority' => 'medium',
                    'contributions' => [10000000_00, 15000000_00, 20000000_00],
                ],
                [
                    'name' => 'Family art and collectibles fund',
                    'description' => 'Blue-chip art, rare watches and museum-grade collectibles.',
                    'target_amount_minor' => 250000000_00,
                    'member' => 'spouse',
                    'target_date' => CarbonImmutable::now()->addYears(5)->endOfMonth(),
                    'priority' => 'medium',
                    'contributions' => [5000000_00, 8000000_00, 10000000_00],
                ],
                [
                    'name' => 'Family office endowment',
                    'description' => 'A permanent capital base for the next generation.',
                    'target_amount_minor' => 1000000000_00,
                    'member' => 'founder',
                    'target_date' => CarbonImmutable::now()->addYears(10)->endOfMonth(),
                    'priority' => 'high',
                    'contributions' => [25000000_00, 30000000_00, 30000000_00],
                ],
                [
                    'name' => 'Next-gen education trust',
                    'description' => 'Fund world-class schooling and university for the children.',
                    'target_amount_minor' => 100000000_00,
                    'member' => 'spouse',
                    'target_date' => CarbonImmutable::now()->addYears(8)->endOfMonth(),
                    'priority' => 'high',
                    'contributions' => [5000000_00, 5000000_00, 8000000_00],
                ],
                [
                    'name' => 'Philanthropy foundation',
                    'description' => 'Annual giving through the family foundation.',
                    'target_amount_minor' => 500000000_00,
                    'member' => 'founder',
                    'target_date' => CarbonImmutable::now()->addYears(6)->endOfMonth(),
                    'priority' => 'medium',
                    'contributions' => [10000000_00, 12000000_00, 15000000_00],
                ],
            ],
            default => [
                [
                    'name' => "Granddaughters' education fund",
                    'description' => 'School and college fund for the two daughters, aged 7 and 3.',
                    'target_amount_minor' => 5000000_00,
                    'member' => 'elder_son',
                    'target_date' => CarbonImmutable::now()->addYears(10)->endOfMonth(),
                    'priority' => 'high',
                    'contributions' => [50000_00, 50000_00, 75000_00],
                ],
                [
                    'name' => 'Baby arrival and maternity fund',
                    'description' => 'Delivery, newborn essentials and a few months of maternity leave.',
                    'target_amount_minor' => 500000_00,
                    'member' => 'elder_son',
                    'target_date' => CarbonImmutable::now()->addMonths(7)->endOfMonth(),
                    'priority' => 'high',
                    'contributions' => [40000_00, 40000_00, 40000_00],
                ],
                [
                    'name' => 'Canada CA course fund',
                    'description' => 'Tuition, living costs and travel for the son studying CA in Canada.',
                    'target_amount_minor' => 2500000_00,
                    'member' => 'grandfather',
                    'target_date' => CarbonImmutable::now()->addYears(2)->endOfMonth(),
                    'priority' => 'medium',
                    'contributions' => [100000_00, 125000_00, 125000_00],
                ],
                [
                    'name' => 'Shop modernisation fund',
                    'description' => 'New billing system, shelving and a small delivery vehicle for the hardware shop.',
                    'target_amount_minor' => 800000_00,
                    'member' => 'grandmother',
                    'target_date' => CarbonImmutable::now()->addYears(3)->endOfMonth(),
                    'priority' => 'medium',
                    'contributions' => [25000_00, 30000_00, 30000_00],
                ],
                [
                    'name' => 'Family emergency fund',
                    'description' => 'Six months of household expenses kept aside for the whole family.',
                    'target_amount_minor' => 1500000_00,
                    'member' => 'grandfather',
                    'target_date' => CarbonImmutable::now()->addYears(2)->endOfMonth(),
                    'priority' => 'high',
                    'contributions' => [60000_00, 60000_00, 60000_00],
                ],
            ],
        };

        foreach ($goals as $definition) {
            $goal = Goal::query()->create([
                'household_id' => $this->household->id,
                'member_id' => $this->members[$definition['member']]->id,
                'name' => $definition['name'],
                'description' => $definition['description'],
                'target_amount_minor' => $definition['target_amount_minor'],
                'currency_code' => 'INR',
                'start_date' => CarbonImmutable::now()->subMonths(6)->startOfMonth(),
                'target_date' => $definition['target_date'],
                'priority' => $definition['priority'],
                'status' => 'active',
            ]);

            foreach ($definition['contributions'] as $index => $amount) {
                GoalContribution::query()->create([
                    'goal_id' => $goal->id,
                    'user_id' => $this->members[$definition['member']]->id,
                    'amount_minor' => $amount,
                    'contributed_on' => CarbonImmutable::now()->subMonths(3 - $index)->day(15),
                    'notes' => 'Family contribution',
                ]);
            }
        }
    }

    protected function seedInvestments(): void
    {
        $holdings = match (static::$profile) {
            'poor' => [
                ['grandmother', 'grandmother_savings', 'Post Office Recurring Deposit', 'PORD', AssetType::Deposit, 1, 10000_00, 11000_00],
                ['grandmother', 'grandmother_savings', 'Gold Coins', 'GOLD-5G', AssetType::Gold, 5, 15000_00, 27000_00],
            ],
            'micro' => [
                ['founder', 'family_investment', 'Global Equity Fund', 'GEF', AssetType::MutualFund, 50000, 200000000_00, 350000000_00],
                ['founder', 'family_investment', 'US Tech Growth ETF', 'USTECH', AssetType::Etf, 30000, 150000000_00, 260000000_00],
                ['founder', 'family_investment', 'Private Equity — Climate Fund', 'PE-CLIMATE', AssetType::Custom, 1, 250000000_00, 400000000_00],
                ['spouse', 'family_investment', 'Sovereign Gold Bonds', 'SGB2031', AssetType::Gold, 5000, 120000000_00, 190000000_00],
                ['founder', 'family_investment', 'Bitcoin cold storage', 'BTC', AssetType::Crypto, 150, 80000000_00, 220000000_00],
            ],
            default => [
                ['grandfather', 'grandfather_savings', 'Public Provident Fund', 'PPF', AssetType::Deposit, 1, 600000_00, 820000_00],
                ['grandmother', 'grandmother_savings', 'Sovereign Gold Bonds', 'SGB2031', AssetType::Gold, 40, 240000_00, 385000_00],
                ['elder_son', 'elder_savings', 'Nifty 50 Index Fund', 'NIFTY50', AssetType::MutualFund, 320.5, 500000_00, 675000_00],
                ['younger_son', 'younger_savings', 'Axis Bluechip Fund', 'AXISBLUE', AssetType::MutualFund, 150, 120000_00, 148000_00],
                ['younger_wife', 'younger_wife_savings', 'Bank Recurring Deposit', 'RD-2027', AssetType::Deposit, 1, 100000_00, 112000_00],
            ],
        };

        foreach ($holdings as [$memberKey, $accountKey, $name, $symbol, $type, $quantity, $cost, $value]) {
            $asset = InvestmentAsset::query()->create([
                'household_id' => $this->household->id,
                'member_id' => $this->members[$memberKey]->id,
                'account_id' => $this->accounts[$accountKey]->id,
                'name' => $name,
                'symbol' => $symbol,
                'asset_type' => $type,
                'currency_code' => 'INR',
                'quantity' => $quantity,
                'avg_cost_minor' => $cost,
                'current_value_minor' => $value,
                'valuation_source' => 'manual',
                'valued_at' => now(),
            ]);

            InvestmentValuation::query()->create([
                'investment_asset_id' => $asset->id,
                'value_minor' => $value,
                'valued_on' => CarbonImmutable::now()->toDateString(),
                'source' => 'manual',
            ]);
        }
    }

    protected function seedAssets(): void
    {
        match (static::$profile) {
            'poor' => $this->seedPoorAssets(),
            'micro' => $this->seedMicroAssets(),
            default => $this->seedGrowingAssets(),
        };
    }

    protected function seedPoorAssets(): void
    {
        $scooter = $this->createAsset('son', [
            'name' => 'Second-hand Scooter',
            'category' => 'vehicles',
            'subtype' => 'motorcycle',
            'scope' => 'personal',
            'status' => 'active',
            'description' => 'Used scooter bought on instalments for the son’s delivery job.',
            'acquisition_date' => CarbonImmutable::create(2019, 5, 10),
            'purchase_year' => 2019,
            'seller' => $this->faker->name(),
            'purchase_price_minor' => 28000_00,
            'acquisition_costs_minor' => 2500_00,
            'location' => 'Pune',
            'notes' => 'Two instalments still outstanding.',
        ], [
            [18000_00, CarbonImmutable::now()->subMonths(4)->toDateString(), 'provider_estimate', 'Local dealer quote'],
        ], assignment: ['son', 'driver']);

        $this->createAsset('grandmother', [
            'name' => 'Family Gold Bangles',
            'category' => 'precious_valuables',
            'subtype' => 'jewellery',
            'scope' => 'family',
            'status' => 'active',
            'description' => 'The only heirloom jewellery kept for the daughter’s wedding.',
            'acquisition_date' => CarbonImmutable::create(1998, 3, 8),
            'purchase_year' => 1998,
            'seller' => null,
            'purchase_price_minor' => 35000_00,
            'acquisition_costs_minor' => 0,
            'location' => 'Bank locker',
            'notes' => 'Never sold, even during difficult months.',
        ], [
            [65000_00, CarbonImmutable::now()->subMonths(2)->toDateString(), 'quantity_market_rate', 'Gold rate × weight'],
        ]);

        $this->createAsset('grandfather', [
            'name' => 'Shop Cart and Inventory',
            'category' => 'business_equipment',
            'subtype' => 'tools',
            'scope' => 'business',
            'status' => 'active',
            'description' => 'A wooden cart, weighing scale and unsold stock for the neighbourhood shop.',
            'acquisition_date' => CarbonImmutable::create(2016, 2, 1),
            'purchase_year' => 2016,
            'seller' => null,
            'purchase_price_minor' => 40000_00,
            'acquisition_costs_minor' => 2000_00,
            'location' => 'Pune',
            'notes' => 'Stock is counted weekly.',
        ], [
            [25000_00, CarbonImmutable::now()->subMonths(6)->toDateString(), 'depreciated_cost', 'Stock count'],
        ]);

        // A pending valuation from the son, waiting for the grandfather to approve it.
        $this->submitPendingValuation($scooter, 21000_00, 'son', 'Neighbour’s offer for the scooter');
    }

    protected function seedMicroAssets(): void
    {
        $penthouse = $this->createAsset('founder', [
            'name' => 'Ocean-view Penthouse',
            'category' => 'real_estate',
            'subtype' => 'primary_home',
            'scope' => 'family',
            'status' => 'active',
            'description' => 'Full-floor penthouse in South Mumbai with a private terrace and staff quarters.',
            'acquisition_date' => CarbonImmutable::create(2016, 9, 30),
            'purchase_year' => 2016,
            'seller' => $this->faker->company(),
            'purchase_price_minor' => 180000000_00,
            'acquisition_costs_minor' => 9000000_00,
            'location' => 'Mumbai',
            'notes' => 'Held in the family trust. No mortgage.',
        ], [
            [280000000_00, CarbonImmutable::now()->subYears(3)->toDateString(), 'professional_appraisal', 'Registered valuer'],
            [350000000_00, CarbonImmutable::now()->subMonths(3)->toDateString(), 'comparable_market_data', 'Recent tower sales'],
        ]);

        $this->createAsset('founder', [
            'name' => 'Alibaug Beach Villa',
            'category' => 'real_estate',
            'subtype' => 'secondary_home',
            'scope' => 'family',
            'status' => 'active',
            'description' => 'Weekend villa with a private pool, staff cottage and beach access.',
            'acquisition_date' => CarbonImmutable::create(2019, 12, 12),
            'purchase_year' => 2019,
            'seller' => $this->faker->name(),
            'purchase_price_minor' => 90000000_00,
            'acquisition_costs_minor' => 4500000_00,
            'location' => 'Alibaug',
            'notes' => 'Managed by a local property firm.',
        ], [
            [160000000_00, CarbonImmutable::now()->subMonths(5)->toDateString(), 'professional_appraisal', 'Registered valuer'],
        ]);

        $this->createAsset('founder', [
            'name' => 'Family Office Tower',
            'category' => 'real_estate',
            'subtype' => 'office',
            'scope' => 'business',
            'status' => 'active',
            'description' => 'Eight-floor commercial building that houses the family office and group companies.',
            'acquisition_date' => CarbonImmutable::create(2014, 4, 1),
            'purchase_year' => 2014,
            'seller' => $this->faker->company(),
            'purchase_price_minor' => 500000000_00,
            'acquisition_costs_minor' => 25000000_00,
            'location' => 'Mumbai',
            'notes' => 'Brings in rental income from group and third-party tenants.',
        ], [
            [780000000_00, CarbonImmutable::now()->subYears(2)->toDateString(), 'professional_appraisal', 'Registered valuer'],
            [900000000_00, CarbonImmutable::now()->subMonths(4)->toDateString(), 'comparable_market_data', 'Commercial leasing comps'],
        ]);

        $this->createAsset('spouse', [
            'name' => 'Private Art Collection',
            'category' => 'precious_valuables',
            'subtype' => 'artwork',
            'scope' => 'family',
            'status' => 'active',
            'description' => 'Modern Indian paintings, sculptures and a small photography collection.',
            'acquisition_date' => CarbonImmutable::create(2012, 1, 20),
            'purchase_year' => 2012,
            'seller' => 'Various galleries',
            'purchase_price_minor' => 120000000_00,
            'acquisition_costs_minor' => 6000000_00,
            'location' => 'Private vault and penthouse',
            'notes' => 'Insured and appraised every two years.',
        ], [
            [280000000_00, CarbonImmutable::now()->subMonths(2)->toDateString(), 'professional_appraisal', 'Auction house valuation'],
        ]);

        $this->createAsset('spouse', [
            'name' => 'Jewellery Collection',
            'category' => 'precious_valuables',
            'subtype' => 'jewellery',
            'scope' => 'personal',
            'status' => 'active',
            'description' => 'High jewellery, heirloom pieces and rare coloured stones.',
            'acquisition_date' => CarbonImmutable::create(2010, 11, 11),
            'purchase_year' => 2010,
            'seller' => null,
            'purchase_price_minor' => 200000000_00,
            'acquisition_costs_minor' => 0,
            'location' => 'Bank locker',
            'notes' => 'Kept in a private bank vault in Mumbai.',
        ], [
            [350000000_00, CarbonImmutable::now()->subMonths(3)->toDateString(), 'quantity_market_rate', 'Gemstone and gold rates'],
        ]);

        $this->createAsset('founder', [
            'name' => 'Range Rover Autobiography',
            'category' => 'vehicles',
            'subtype' => 'car',
            'scope' => 'personal',
            'status' => 'active',
            'description' => 'Armoured luxury SUV used for family travel in the city.',
            'acquisition_date' => CarbonImmutable::create(2023, 6, 18),
            'purchase_year' => 2023,
            'seller' => 'Range Rover dealer',
            'purchase_price_minor' => 25000000_00,
            'acquisition_costs_minor' => 1500000_00,
            'location' => 'Mumbai',
            'notes' => 'Driven by the family chauffeur.',
        ], [
            [18000000_00, CarbonImmutable::now()->subMonths(4)->toDateString(), 'provider_estimate', 'Dealer resale quote'],
        ], assignment: ['founder', 'driver']);

        $this->createAsset('founder', [
            'name' => 'Private Jet — Gulfstream G650',
            'category' => 'vehicles',
            'subtype' => 'other_vehicle',
            'scope' => 'business',
            'status' => 'active',
            'description' => 'Long-range private jet used for business travel and family holidays.',
            'acquisition_date' => CarbonImmutable::create(2021, 2, 26),
            'purchase_year' => 2021,
            'seller' => 'Gulfstream',
            'purchase_price_minor' => 1800000000_00,
            'acquisition_costs_minor' => 60000000_00,
            'location' => 'Mumbai',
            'notes' => 'Operated under a management contract.',
        ], [
            [1500000000_00, CarbonImmutable::now()->subMonths(5)->toDateString(), 'provider_estimate', 'Broker appraisal'],
        ], assignment: ['founder', 'driver']);

        $this->createAsset('spouse', [
            'name' => 'Family Office Trading Systems',
            'category' => 'business_equipment',
            'subtype' => 'servers',
            'scope' => 'business',
            'status' => 'active',
            'description' => 'Low-latency servers, market data terminals and cybersecurity appliances.',
            'acquisition_date' => CarbonImmutable::create(2022, 8, 1),
            'purchase_year' => 2022,
            'seller' => $this->faker->company(),
            'purchase_price_minor' => 15000000_00,
            'acquisition_costs_minor' => 750000_00,
            'location' => 'Family Office Tower',
            'notes' => 'Refreshed every three years.',
        ], [
            [9000000_00, CarbonImmutable::now()->subMonths(6)->toDateString(), 'depreciated_cost', 'Asset register'],
        ]);

        // A pending valuation from the spouse, waiting for the founder to approve it.
        $this->submitPendingValuation($penthouse, 375000000_00, 'spouse', 'Broker estimate for the penthouse');
    }

    protected function seedGrowingAssets(): void
    {
        $house = $this->createAsset('grandfather', [
            'name' => '4BHK Independent House',
            'category' => 'real_estate',
            'subtype' => 'primary_home',
            'scope' => 'family',
            'status' => 'active',
            'description' => 'Independent four-bedroom family home where the grandparents, elder son and his family live.',
            'acquisition_date' => CarbonImmutable::create(2009, 6, 15),
            'purchase_year' => 2009,
            'seller' => $this->faker->name(),
            'purchase_price_minor' => 8500000_00,
            'acquisition_costs_minor' => 350000_00,
            'location' => 'Bengaluru',
            'notes' => 'Registered in the grandfather’s name. No home loan outstanding.',
        ], [
            [12000000_00, CarbonImmutable::now()->subYears(3)->toDateString(), 'professional_appraisal', 'Registered valuer'],
            [14500000_00, CarbonImmutable::now()->subMonths(3)->toDateString(), 'comparable_market_data', 'Recent sales in the locality'],
        ]);

        $shop = $this->createAsset('grandmother', [
            'name' => 'Family Hardware Shop',
            'category' => 'real_estate',
            'subtype' => 'shop',
            'scope' => 'business',
            'status' => 'active',
            'description' => 'Neighbourhood hardware and sanitaryware shop run by the grandfather and owned by the grandmother.',
            'acquisition_date' => CarbonImmutable::create(2015, 4, 1),
            'purchase_year' => 2015,
            'seller' => $this->faker->company(),
            'purchase_price_minor' => 3200000_00,
            'acquisition_costs_minor' => 180000_00,
            'location' => 'Bengaluru',
            'notes' => 'Generates ₹80,000–₹1,50,000 a month in sales.',
        ], [
            [4500000_00, CarbonImmutable::now()->subYears(2)->toDateString(), 'manual_market_estimate', 'Owner estimate'],
            [5500000_00, CarbonImmutable::now()->subMonths(4)->toDateString(), 'comparable_market_data', 'Comparable shop sales'],
        ]);

        $this->createAsset('grandfather', [
            'name' => 'Honda Activa Scooter',
            'category' => 'vehicles',
            'subtype' => 'motorcycle',
            'scope' => 'personal',
            'status' => 'active',
            'description' => 'The grandfather’s daily scooter for shop errands and market visits.',
            'acquisition_date' => CarbonImmutable::create(2021, 8, 20),
            'purchase_year' => 2021,
            'seller' => 'Honda two-wheeler dealer',
            'purchase_price_minor' => 92000_00,
            'acquisition_costs_minor' => 8500_00,
            'location' => 'Bengaluru',
            'notes' => 'Driven only by the grandfather.',
        ], [
            [55000_00, CarbonImmutable::now()->subMonths(5)->toDateString(), 'provider_estimate', 'Dealer resale quote'],
        ], assignment: ['grandfather', 'driver']);

        $this->createAsset('grandmother', [
            'name' => 'Family Gold and Jewellery',
            'category' => 'precious_valuables',
            'subtype' => 'jewellery',
            'scope' => 'family',
            'status' => 'active',
            'description' => 'Wedding jewellery and gold inherited across generations, kept in a bank locker.',
            'acquisition_date' => CarbonImmutable::create(2012, 2, 14),
            'purchase_year' => 2012,
            'seller' => null,
            'purchase_price_minor' => 650000_00,
            'acquisition_costs_minor' => 0,
            'location' => 'Bank locker',
            'notes' => 'Valued at current gold rates. Not for sale.',
        ], [
            [1250000_00, CarbonImmutable::now()->subMonths(2)->toDateString(), 'quantity_market_rate', 'Gold rate × weight'],
        ]);

        $this->createAsset('grandmother', [
            'name' => 'Shop Tools and Stock',
            'category' => 'business_equipment',
            'subtype' => 'tools',
            'scope' => 'business',
            'status' => 'active',
            'description' => 'Drills, cutters, display shelving and saleable hardware stock in the shop.',
            'acquisition_date' => CarbonImmutable::create(2018, 7, 1),
            'purchase_year' => 2018,
            'seller' => $this->faker->company(),
            'purchase_price_minor' => 400000_00,
            'acquisition_costs_minor' => 15000_00,
            'location' => 'Family Hardware Shop',
            'notes' => 'Stock is counted at cost and revalued every year.',
        ], [
            [320000_00, CarbonImmutable::now()->subMonths(6)->toDateString(), 'depreciated_cost', 'Stock count'],
        ], assignment: ['grandfather', 'custodian']);

        $this->createAsset('elder_son', [
            'name' => 'Family Car',
            'category' => 'vehicles',
            'subtype' => 'car',
            'scope' => 'family',
            'status' => 'active',
            'description' => 'Seven-seater family car used for school runs, hospital visits and weekend trips.',
            'acquisition_date' => CarbonImmutable::create(2022, 11, 5),
            'purchase_year' => 2022,
            'seller' => $this->faker->company().' Motors',
            'purchase_price_minor' => 1250000_00,
            'acquisition_costs_minor' => 65000_00,
            'location' => 'Bengaluru',
            'notes' => 'Owned by the elder son; used by the whole family.',
        ], [
            [875000_00, CarbonImmutable::now()->subMonths(4)->toDateString(), 'provider_estimate', 'Dealer resale quote'],
        ], assignment: ['elder_son', 'driver']);

        // A pending valuation shows the approval workflow without changing net worth.
        $this->submitPendingValuation($house, 15200000_00, 'elder_son', 'Broker estimate shared by the elder son');
    }

    protected function submitPendingValuation(Asset $asset, int $valueMinor, string $submittedByKey, string $source): void
    {
        AssetValuation::query()->create([
            'asset_id' => $asset->id,
            'value_minor' => $valueMinor,
            'currency_code' => 'INR',
            'effective_date' => CarbonImmutable::now()->subDays(6)->toDateString(),
            'method' => 'comparable_market_data',
            'source' => $source,
            'confidence' => 'medium',
            'status' => AssetValuation::STATUS_PENDING,
            'notes' => 'Waiting for the household owner to approve this estimate.',
            'submitted_by' => $this->members[$submittedByKey]->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<int, array{0: int, 1: string, 2: string, 3: string}>  $valuations
     * @param  array{0: string, 1: string}|null  $assignment
     */
    protected function createAsset(string $ownerKey, array $attributes, array $valuations, ?array $assignment = null): Asset
    {
        $asset = Asset::query()->create(array_merge($attributes, [
            'household_id' => $this->household->id,
            'created_by' => $this->owner->id,
            'currency_code' => 'INR',
        ]));

        $acquisitionDate = $asset->acquisition_date ?? CarbonImmutable::now()->subYears(5);

        AssetOwnership::query()->create([
            'asset_id' => $asset->id,
            'owner_type' => 'member',
            'user_id' => $this->members[$ownerKey]->id,
            'owner_label' => null,
            'percentage' => 100,
            'basis' => 'legal',
            'effective_from' => $acquisitionDate->toDateString(),
        ]);

        foreach ($valuations as [$value, $effectiveDate, $method, $source]) {
            AssetValuation::query()->create([
                'asset_id' => $asset->id,
                'value_minor' => $value,
                'currency_code' => 'INR',
                'effective_date' => $effectiveDate,
                'method' => $method,
                'source' => $source,
                'confidence' => 'high',
                'status' => AssetValuation::STATUS_APPROVED,
                'notes' => null,
                'submitted_by' => $this->owner->id,
                'reviewed_by' => $this->owner->id,
                'reviewed_at' => CarbonImmutable::parse($effectiveDate),
            ]);
        }

        if ($assignment !== null) {
            [$userKey, $role] = $assignment;

            AssetAssignment::query()->create([
                'asset_id' => $asset->id,
                'role' => $role,
                'user_id' => $this->members[$userKey]->id,
                'assignee_name' => null,
                'effective_from' => CarbonImmutable::now()->subMonths(3)->toDateString(),
                'notes' => null,
            ]);
        }

        return $asset;
    }

    protected function entry(
        string $accountKey,
        CarbonImmutable $date,
        string $description,
        int $amountMinor,
        ?string $categoryName,
        string $direction,
        TransactionType $type,
        TransactionStatus $status = TransactionStatus::Verified,
    ): Transaction {
        $account = $this->accounts[$accountKey];
        $exchangeRate = match ($account->currency_code) {
            'CAD' => 62.0,
            'INR' => null,
            default => 1.0,
        };

        $baseAmount = $exchangeRate === null
            ? $amountMinor
            : (int) round($amountMinor * $exchangeRate);

        return Transaction::query()->create([
            'household_id' => $this->household->id,
            'account_id' => $account->id,
            'member_id' => $account->member_id,
            'category_id' => $categoryName === null ? null : $this->categories->get($categoryName)?->id,
            'suggested_category_id' => null,
            'transaction_date' => $date->toDateString(),
            'description' => $description,
            'merchant' => Str::of($description)->before(' — ')->limit(40, '')->toString() ?: null,
            'amount_minor' => $amountMinor,
            'base_amount_minor' => $baseAmount,
            'exchange_rate' => $exchangeRate,
            'currency_code' => $account->currency_code,
            'direction' => $direction,
            'type' => $type,
            'status' => $status,
            'suggestion_source' => null,
            'suggestion_confidence' => null,
            'fingerprint' => sha1($account->id.'|'.$date->toDateString().'|'.$amountMinor.'|'.$direction.'|'.strtolower($description)),
            'created_by' => $this->owner->id,
            'verified_by' => $status->isSettled() ? $this->owner->id : null,
            'verified_at' => $status->isSettled() ? $date : null,
        ]);
    }

    protected function transfer(string $fromKey, string $toKey, CarbonImmutable $date, string $description, int $amountMinor): void
    {
        $from = $this->accounts[$fromKey];
        $to = $this->accounts[$toKey];
        $category = $this->categories->get('Transfers');
        $groupId = (string) Str::uuid();

        $out = Transaction::query()->create([
            'household_id' => $this->household->id,
            'account_id' => $from->id,
            'member_id' => $from->member_id,
            'category_id' => $category?->id,
            'transaction_date' => $date->toDateString(),
            'description' => $description,
            'merchant' => null,
            'amount_minor' => $amountMinor,
            'base_amount_minor' => $amountMinor,
            'currency_code' => $from->currency_code,
            'direction' => 'debit',
            'type' => TransactionType::Transfer,
            'status' => TransactionStatus::Verified,
            'transfer_group' => $groupId,
            'created_by' => $this->owner->id,
            'verified_by' => $this->owner->id,
            'verified_at' => $date,
        ]);

        $in = Transaction::query()->create([
            'household_id' => $this->household->id,
            'account_id' => $to->id,
            'member_id' => $to->member_id,
            'category_id' => $category?->id,
            'transaction_date' => $date->toDateString(),
            'description' => $description,
            'merchant' => null,
            'amount_minor' => $amountMinor,
            'base_amount_minor' => $amountMinor,
            'currency_code' => $to->currency_code,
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

    protected function dateInMonth(CarbonImmutable $month, int $day, bool $currentMonth): CarbonImmutable
    {
        $maxDay = $currentMonth ? max(1, (int) now()->day) : 28;
        $day = max(1, min($day, $maxDay));

        return CarbonImmutable::create((int) $month->year, (int) $month->month, $day, 12);
    }

    protected function randomRupees(float $min, float $max): int
    {
        return (int) round($this->faker->randomFloat(2, $min, $max) * 100);
    }
}
