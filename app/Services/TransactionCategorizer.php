<?php

namespace App\Services;

use App\Enums\TransactionType;
use App\Models\CategorizationRule;
use App\Models\Category;
use App\Models\Household;

class TransactionCategorizer
{
    /**
     * Deterministic keyword fallback used after user rules.
     *
     * @var array<string, array<int, string>>
     */
    protected const KEYWORDS = [
        'Salary' => ['salary', 'payroll', 'stipend', 'wages'],
        'Business income' => ['invoice', 'client payment', 'consulting', 'freelance'],
        'Interest' => ['interest credit', 'interest earned', 'fd interest'],
        'Groceries' => ['grocery', 'groceries', 'supermarket', 'bigbasket', 'blinkit', 'market'],
        'Rent' => ['rent', 'lease', 'landlord'],
        'Utilities' => ['electricity', 'water bill', 'broadband', 'internet', 'gas bill', 'recharge', 'airtel', 'jio'],
        'Transport' => ['uber', 'ola', 'fuel', 'petrol', 'diesel', 'metro', 'cab', 'parking'],
        'Dining' => ['swiggy', 'zomato', 'restaurant', 'cafe', 'coffee', 'pizza', 'dining'],
        'Shopping' => ['amazon', 'flipkart', 'myntra', 'shopping', 'store', 'mall'],
        'Health' => ['pharmacy', 'hospital', 'clinic', 'doctor', 'medical', 'apollo'],
        'Education' => ['school', 'tuition', 'course', 'udemy', 'college', 'books'],
        'Entertainment' => ['netflix', 'spotify', 'movie', 'cinema', 'prime video', 'game'],
        'Insurance' => ['insurance', 'premium', 'lic', 'policy'],
        'Travel' => ['flight', 'hotel', 'airbnb', 'irctc', 'booking', 'travel'],
        'Bank fees' => ['fee', 'charges', 'gst on', 'annual charge'],
    ];

    /**
     * @return array{category_id: int|null, confidence: int|null, source: string|null, reason: string|null}
     */
    public function suggest(Household $household, string $description, ?string $merchant, TransactionType $type): array
    {
        $rules = CategorizationRule::query()
            ->where('household_id', $household->id)
            ->where('is_active', true)
            ->orderByDesc('priority')
            ->get();

        foreach ($rules as $rule) {
            if ($rule->matches($description, (string) $merchant)) {
                return [
                    'category_id' => $rule->category_id,
                    'confidence' => 98,
                    'source' => 'user_rule',
                    'reason' => 'Matched your rule "'.$rule->name.'".',
                ];
            }
        }

        $haystack = strtolower($description.' '.$merchant);

        foreach (self::KEYWORDS as $categoryName => $keywords) {
            foreach ($keywords as $keyword) {
                if (str_contains($haystack, $keyword)) {
                    $category = Category::query()
                        ->where('household_id', $household->id)
                        ->where('name', $categoryName)
                        ->first();

                    if ($category) {
                        return [
                            'category_id' => $category->id,
                            'confidence' => 72,
                            'source' => 'keyword',
                            'reason' => 'Matched the keyword "'.$keyword.'".',
                        ];
                    }
                }
            }
        }

        return [
            'category_id' => null,
            'confidence' => null,
            'source' => null,
            'reason' => null,
        ];
    }
}
