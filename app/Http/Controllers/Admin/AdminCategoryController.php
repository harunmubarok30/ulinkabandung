<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveCategoryRequest;
use App\Models\Category;
use App\Services\MasterDataAdminService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Admin · CRUD kategori tempat. */
class AdminCategoryController extends Controller
{
    public function index(): View
    {
        return view('admin.categories.index', ['categories' => Category::withCount('places')->orderBy('id')->get()]);
    }

    public function create(): View
    {
        return view('admin.categories.form', ['category' => null]);
    }

    public function store(SaveCategoryRequest $request, MasterDataAdminService $service): RedirectResponse
    {
        $service->createCategory($request->validated('code'), $request->validated('name'), $request->user());

        return redirect()->route('admin.categories.index')->with('status', 'Kategori ditambahkan.');
    }

    public function edit(Category $category): View
    {
        return view('admin.categories.form', ['category' => $category]);
    }

    public function update(SaveCategoryRequest $request, Category $category, MasterDataAdminService $service): RedirectResponse
    {
        $service->updateCategory($category, $request->validated('name'), $request->user());

        return redirect()->route('admin.categories.index')->with('status', 'Kategori diperbarui.');
    }

    public function destroy(Request $request, Category $category, MasterDataAdminService $service): RedirectResponse
    {
        $service->deleteCategory($category, $request->user());

        return redirect()->route('admin.categories.index')->with('status', 'Kategori dihapus.');
    }
}
