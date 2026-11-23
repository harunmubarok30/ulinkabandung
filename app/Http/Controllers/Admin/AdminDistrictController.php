<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveDistrictRequest;
use App\Models\District;
use App\Services\MasterDataAdminService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Admin · CRUD kecamatan (pusat titik + batas wilayah GeoJSON; keduanya dipakai pencarian dan validasi pin). */
class AdminDistrictController extends Controller
{
    public function index(): View
    {
        return view('admin.districts.index', ['districts' => District::withCount('places')->orderBy('name')->get()]);
    }

    public function create(): View
    {
        return view('admin.districts.form', ['district' => null, 'center' => null]);
    }

    public function store(SaveDistrictRequest $request, MasterDataAdminService $service): RedirectResponse
    {
        $service->createDistrict(
            $request->validated('bps_code'),
            $request->validated('name'),
            (float) $request->validated('lat'),
            (float) $request->validated('lng'),
            $request->boundaryGeoJson(),
            $request->user(),
        );

        return redirect()->route('admin.districts.index')->with('status', 'Kecamatan ditambahkan.');
    }

    public function edit(District $district): View
    {
        $center = DB::selectOne('SELECT ST_Y(center::geometry) AS lat, ST_X(center::geometry) AS lng FROM districts WHERE id = ?', [$district->id]);

        return view('admin.districts.form', ['district' => $district, 'center' => $center]);
    }

    public function update(SaveDistrictRequest $request, District $district, MasterDataAdminService $service): RedirectResponse
    {
        $service->updateDistrict(
            $district,
            $request->validated('bps_code'),
            $request->validated('name'),
            (float) $request->validated('lat'),
            (float) $request->validated('lng'),
            $request->boundaryGeoJson(),
            $request->user(),
        );

        return redirect()->route('admin.districts.index')->with('status', 'Kecamatan diperbarui.');
    }

    public function destroy(Request $request, District $district, MasterDataAdminService $service): RedirectResponse
    {
        $service->deleteDistrict($district, $request->user());

        return redirect()->route('admin.districts.index')->with('status', 'Kecamatan dihapus.');
    }
}
