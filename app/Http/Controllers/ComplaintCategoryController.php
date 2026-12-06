<?php

namespace App\Http\Controllers;

use App\Models\ComplaintCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ComplaintCategoryController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeManagement($request);

        return view('complaints.categories', [
            'categories' => ComplaintCategory::where('is_active', true)->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeManagement($request);
        $data = $request->validate([
            'new_name' => ['required', 'string', 'max:100', $this->uniqueActiveName()],
        ]);

        ComplaintCategory::create([
            'code' => str_replace('-', '', (string) Str::uuid()),
            'name' => $data['new_name'],
            'is_active' => true,
        ]);

        return to_route('complaints.categories.index')->with('success', 'Kategori pengaduan ditambahkan.');
    }

    public function update(Request $request, ComplaintCategory $category)
    {
        $this->authorizeManagement($request);
        abort_unless($category->is_active, 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', $this->uniqueActiveName()->ignore($category)],
        ]);
        $category->update(['name' => $data['name']]);

        return to_route('complaints.categories.index')->with('success', 'Kategori pengaduan diperbarui.');
    }

    public function destroy(Request $request, ComplaintCategory $category)
    {
        $this->authorizeManagement($request);
        $category->update(['is_active' => false]);

        return to_route('complaints.categories.index')->with('success', 'Kategori dihapus dari pilihan pengaduan.');
    }

    private function authorizeManagement(Request $request): void
    {
        abort_unless($request->user()->role === 'superadmin', 403);
    }

    private function uniqueActiveName()
    {
        return Rule::unique('complaint_categories', 'name')->where('is_active', true);
    }
}
