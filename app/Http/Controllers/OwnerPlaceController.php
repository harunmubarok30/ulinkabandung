<?php

namespace App\Http\Controllers;

use App\Http\Requests\ClaimPlaceRequest;
use App\Http\Requests\UpdatePlaceInfoRequest;
use App\Models\Place;
use App\Services\PlaceInfoService;
use App\Support\PlaceEditorView;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** FC-8 · editor informasi tempat bagi pemilik terverifikasi dan pengajuan klaim kepemilikan. */
class OwnerPlaceController extends Controller
{
    public function edit(Place $place): View
    {
        $this->authorize('manage', $place);

        return view('places.edit', PlaceEditorView::make(
            $place,
            route('owner.places.update', $place),
            'PUT',
            'Kelola tempat: '.$place->name,
            route('places.show', $place),
        ));
    }

    public function update(UpdatePlaceInfoRequest $request, Place $place, PlaceInfoService $service): RedirectResponse
    {
        $this->authorize('manage', $place);

        $service->update($place, $request->toData(), $request->user());

        return redirect()->route('owner.places.edit', $place)->with('status', 'Informasi tempat diperbarui.');
    }

    public function claim(ClaimPlaceRequest $request, Place $place, PlaceInfoService $service): RedirectResponse
    {
        $this->authorize('claim', $place);

        $service->claim($place, $request->user(), $request->file('evidence'));

        return redirect()->route('places.show', $place)->with('status', 'Klaim diajukan. Admin akan memverifikasi buktinya.');
    }
}
