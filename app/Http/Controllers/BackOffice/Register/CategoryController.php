<?php

namespace App\Http\Controllers\BackOffice\Register;

use App\Http\Controllers\Controller;
use App\Http\Requests\BackOffice\Register\StoreCategoryRequest;
use App\Http\Requests\BackOffice\Register\UpdateCategoryRequest;
use App\Models\Category;
use App\Traits\PaginatesWithinRange;
use App\Traits\RedirectsToPreviousList;
use App\Traits\SearchesAccentInsensitively;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class CategoryController extends Controller implements HasMiddleware
{
    use PaginatesWithinRange;
    use RedirectsToPreviousList;
    use SearchesAccentInsensitively;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:manage categories', only: ['create', 'store', 'edit', 'update', 'destroy']),
        ];
    }

    public function index(Request $request): Response
    {
        $search = $request->input('search');

        $query = Category::query()->withCount('products');
        $this->whereAccentInsensitiveLike($query, ['name'], $search);
        $this->orderByAccentInsensitive($query, ['name']);

        $categories = $this->paginateWithinRange($query, 15)->withQueryString();

        return Inertia::render('backOffice/Register/Categories/Index', [
            'categories' => $categories,
            'filters' => ['search' => $search],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('backOffice/Register/Categories/Create');
    }

    public function store(StoreCategoryRequest $request): RedirectResponse
    {
        Category::create($request->validated());

        return redirect()->route('bo.register.categories.index')->with('success', 'Category created successfully.');
    }

    public function edit(Category $category): Response
    {
        return Inertia::render('backOffice/Register/Categories/Edit', [
            'category' => $category,
        ]);
    }

    public function update(UpdateCategoryRequest $request, Category $category): RedirectResponse
    {
        $category->update($request->validated());

        return redirect()->route('bo.register.categories.index')->with('success', 'Category updated successfully.');
    }

    public function destroy(Category $category): RedirectResponse
    {
        try {
            $category->delete();
        } catch (HttpExceptionInterface $e) {
            Log::warning('Category deletion blocked', [
                'category_id' => $category->id,
                'reason' => $e->getMessage(),
            ]);

            return back()->with('error', $e->getMessage());
        }

        return $this->redirectToPreviousList('bo.register.categories.index')->with('success', 'Category deleted successfully.');
    }
}
