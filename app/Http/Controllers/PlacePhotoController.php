<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePlacePhotosRequest;
use App\Models\Place;
use App\Models\PlacePhoto;
use App\Services\PlacePhotoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Foto resmi tempat (sampul + galeri): unggah, jadikan sampul, dan hapus oleh pemilik terverifikasi atau Admin. */
class PlacePhotoController extends Controller
{
    public function store(StorePlacePhotosRequest $request, Place $place, PlacePhotoService $photos): RedirectResponse
    {
        $this->authorize('managePhotos', $place);

        $created = $photos->add($place, $request->user(), $request->file('photos'));

        return $this->back($place)->with('status', count($created).' foto ditambahkan'.($created[0]->position === 1 ? ' dan menjadi sampul tempat.' : '.'));
    }

    public function cover(Request $request, Place $place, PlacePhoto $photo, PlacePhotoService $photos): RedirectResponse
    {
        $this->authorize('managePhotos', $place);

        $photos->makeCover($place, $photo, $request->user());

        return $this->back($place)->with('status', 'Foto dijadikan sampul tempat.');
    }

    public function destroy(Request $request, Place $place, PlacePhoto $photo, PlacePhotoService $photos): RedirectResponse
    {
        $this->authorize('managePhotos', $place);

        $photos->remove($place, $photo, $request->user());

        return $this->back($place)->with('status', 'Foto dihapus.');
    }

    private function back(Place $place): RedirectResponse
    {
        return redirect()->to(url()->previous() ?: route('places.show', $place).'#foto-tempat');
    }
}
