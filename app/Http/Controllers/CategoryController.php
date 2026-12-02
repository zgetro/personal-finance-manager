<?php

namespace App\Http\Controllers;

use App\Enums\TransactionType;
use App\Models\CategorizationRule;
use App\Models\Category;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    public function index(Request $request): Response
    {
        $household = $this->household($request);

        $categories = $household->categories()
            ->withCount('transactions')
            ->orderBy('type')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (Category $category) => [
                'id' => $category->id,
                'name' => $category->name,
                'type' => $category->type->value,
                'type_label' => $category->type->label(),
                'color' => $category->color ?? '#94a3b8',
                'icon' => $category->icon,
                'is_system' => $category->is_system,
                'is_active' => $category->is_active,
                'transactions_count' => $category->transactions_count,
            ]);

        $rules = $household->categorizationRules()
            ->with('category')
            ->orderByDesc('priority')
            ->get()
            ->map(fn ($rule) => [
                'id' => $rule->id,
                'name' => $rule->name,
                'match_field' => $rule->match_field,
                'match_type' => $rule->match_type,
                'match_value' => $rule->match_value,
                'category' => $rule->category->name,
                'category_color' => $rule->category->color,
                'priority' => $rule->priority,
                'is_active' => $rule->is_active,
                'times_applied' => $rule->times_applied,
            ]);

        return Inertia::render('categories/index', [
            'categories' => $categories,
            'rules' => $rules,
            'types' => TransactionType::options(),
            'matchFields' => [
                ['value' => 'description', 'label' => 'Description'],
                ['value' => 'merchant', 'label' => 'Merchant'],
            ],
            'matchTypes' => [
                ['value' => 'contains', 'label' => 'Contains'],
                ['value' => 'equals', 'label' => 'Equals'],
                ['value' => 'starts_with', 'label' => 'Starts with'],
                ['value' => 'regex', 'label' => 'Regex'],
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $household = $this->household($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('categories')->where('household_id', $household->id)->where('type', $request->input('type'))],
            'type' => ['required', Rule::enum(TransactionType::class)],
            'color' => ['nullable', 'string', 'max:20'],
            'icon' => ['nullable', 'string', 'max:40'],
        ]);

        $category = Category::create([
            'household_id' => $household->id,
            'name' => $validated['name'],
            'type' => $validated['type'],
            'color' => $validated['color'] ?? '#64748b',
            'icon' => $validated['icon'] ?? 'tag',
            'is_system' => false,
            'is_active' => true,
            'sort_order' => 100,
        ]);

        $this->audit($request, 'category.created', $category, [], ['name' => $category->name, 'type' => $category->type->value]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Category created.']);

        return back();
    }

    public function update(Request $request, Category $category): RedirectResponse
    {
        $household = $this->household($request);
        abort_unless($category->household_id === $household->id, 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'color' => ['nullable', 'string', 'max:20'],
            'is_active' => ['required', 'boolean'],
        ]);

        $old = $category->only(['name', 'color', 'is_active']);
        $category->update($validated);
        $this->audit($request, 'category.updated', $category, $old, $category->only(['name', 'color', 'is_active']));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Category updated.']);

        return back();
    }

    public function destroy(Request $request, Category $category): RedirectResponse
    {
        $household = $this->household($request);
        abort_unless($category->household_id === $household->id, 404);

        if ($category->transactions()->exists()) {
            $category->update(['is_active' => false]);
            Inertia::flash('toast', ['type' => 'info', 'message' => 'Category has transactions, so it was deactivated instead of deleted.']);
        } else {
            $category->delete();
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Category deleted.']);
        }

        $this->audit($request, 'category.removed', $category, ['name' => $category->name]);

        return back();
    }

    public function storeRule(Request $request): RedirectResponse
    {
        $household = $this->household($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'match_field' => ['required', Rule::in(['description', 'merchant'])],
            'match_type' => ['required', Rule::in(['contains', 'equals', 'starts_with', 'regex'])],
            'match_value' => ['required', 'string', 'max:120'],
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where('household_id', $household->id)],
            'transaction_type' => ['nullable', Rule::enum(TransactionType::class)],
            'priority' => ['nullable', 'integer', 'between:0,100'],
        ]);

        $rule = $household->categorizationRules()->create([
            ...$validated,
            'priority' => $validated['priority'] ?? 10,
            'is_active' => true,
        ]);

        $this->audit($request, 'categorization_rule.created', $rule, [], [
            'name' => $rule->name,
            'match_value' => $rule->match_value,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rule created. It will be applied to future imports.']);

        return back();
    }

    public function destroyRule(Request $request, CategorizationRule $rule): RedirectResponse
    {
        $household = $this->household($request);
        abort_unless($rule->household_id === $household->id, 404);

        $rule->delete();
        $this->audit($request, 'categorization_rule.deleted', null, ['name' => $rule->name]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rule deleted.']);

        return back();
    }
}
