<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PlaceStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ChangePlaceStatusRequest;
use App\Http\Requests\StorePlaceRequest;
use App\Http\Requests\UpdatePlaceInfoRequest;
use App\Models\Category;
use App\Models\District;
use App\Models\Place;
use App\Services\PlaceAdminService;
use App\Services\PlaceInfoService;
use App\Support\PlaceEditorView;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** FC-12A · Admin: daftar, tambah (DRAFT), ubah informasi (editor FC-8 mode admin), dan ubah status tempat. */
class AdminPlaceController extends Controller
{
    public function index(Request $request): View
    {
        $term = trim($request->string('q')->toString());
        $status = $request->string('status')->toString();

        $places = Place::query()
            ->with(['category', 'district'])
            ->when($term !== '', fn ($q) => $q->where('name', 'ilike', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%'))
            ->when(in_array($status, array_column(PlaceStatus::cases(), 'value'), true), fn ($q) => $q->where('status', $status))
            ->when($request->integer('category'), fn ($q, $id) => $q->where('category_id', $id))
            ->when($request->integer('district'), fn ($q, $id) => $q->where('district_id', $id))
            ->orderByDesc('updated_at')
            ->paginate(25)
            ->withQueryString();

        return view('admin.places.index', [
            'places' => $places,
            'categories' => Category::orderBy('id')->get(),
            'districts' => District::orderBy('name')->get(['id', 'name']),
            'filters' => ['q' => $term, 'status' => $status, 'category' => $request->integer('category'), 'district' => $request->integer('district')],
        ]);
    }

    public function create(): View
    {
        return view('places.edit', PlaceEditorView::make(
            null,
            route('admin.places.store'),
            'POST',
            'Tambah tempat baru',
            route('admin.places.index'),
            null,
            'Simpan sebagai DRAFT',
        ) + ['adminCreate' => true]);
    }

    public function store(StorePlaceRequest $request, PlaceAdminService $service): RedirectResponse
    {
        $place = $service->create($request->toData(), $request->user());

        return redirect()->route('admin.places.edit', $place)
            ->with('status', 'Tempat disimpan sebagai DRAFT. Lengkapi harga dan menu, lalu aktifkan agar tampil di pencarian.');
    }

    public function edit(Place $place): View
    {
        return view('places.edit', PlaceEditorView::make(
            $place,
            route('admin.places.update', $place),
            'PUT',
            'Ubah tempat: '.$place->name,
            route('admin.places.index'),
        ) + ['adminStatusUrl' => route('admin.places.status', $place), 'adminStatus' => $place->status]);
    }

    public function update(UpdatePlaceInfoRequest $request, Place $place, PlaceInfoService $service): RedirectResponse
    {
        $service->update($place, $request->toData(), $request->user());

        return redirect()->route('admin.places.edit', $place)->with('status', 'Informasi tempat diperbarui.');
    }

    public function destroy(Request $request, Place $place, PlaceAdminService $service): RedirectResponse
    {
        $service->delete($place, $request->user());

        return redirect()->route('admin.places.index')->with('status', 'Tempat dihapus.');
    }

    public function changeStatus(ChangePlaceStatusRequest $request, Place $place, PlaceAdminService $service): RedirectResponse
    {
        $service->changeStatus($place, PlaceStatus::from($request->string('status')->toString()), $request->user());

        return back()->with('status', 'Status tempat diperbarui.');
    }
}
