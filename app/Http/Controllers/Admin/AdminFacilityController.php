<?php

namespace App\Http\Controllers\Admin;

use App\Enums\FacilityGroup;
use App\Http\Controllers\Controller;
use App\Http\Requests\SaveFacilityRequest;
use App\Models\Facility;
use App\Services\MasterDataAdminService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Admin · CRUD fasilitas tempat. */
class AdminFacilityController extends Controller
{
    public function index(): View
    {
        return view('admin.facilities.index', ['facilities' => Facility::orderBy('group')->orderBy('name')->get()]);
    }

    public function create(): View
    {
        return view('admin.facilities.form', ['facility' => null, 'groups' => FacilityGroup::cases()]);
    }

    public function store(SaveFacilityRequest $request, MasterDataAdminService $service): RedirectResponse
    {
        $service->createFacility(
            $request->validated('code'),
            $request->validated('name'),
            FacilityGroup::from($request->validated('group')),
            $request->user(),
        );

        return redirect()->route('admin.facilities.index')->with('status', 'Fasilitas ditambahkan.');
    }

    public function edit(Facility $facility): View
    {
        return view('admin.facilities.form', ['facility' => $facility, 'groups' => FacilityGroup::cases()]);
    }

    public function update(SaveFacilityRequest $request, Facility $facility, MasterDataAdminService $service): RedirectResponse
    {
        $service->updateFacility($facility, $request->validated('name'), FacilityGroup::from($request->validated('group')), $request->user());

        return redirect()->route('admin.facilities.index')->with('status', 'Fasilitas diperbarui.');
    }

    public function destroy(Request $request, Facility $facility, MasterDataAdminService $service): RedirectResponse
    {
        $service->deleteFacility($facility, $request->user());

        return redirect()->route('admin.facilities.index')->with('status', 'Fasilitas dihapus.');
    }
}
