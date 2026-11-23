<?php

namespace App\Http\Controllers;

use App\Enums\PlaceStatus;
use App\Models\Collection;
use App\Models\Place;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Koleksi pribadi: buat, ganti nama, hapus, dan atur isinya. Hanya pemilik koleksi yang dapat mengaksesnya (selain itu 404). */
class CollectionController extends Controller
{
    public function show(Request $request, Collection $collection): View
    {
        $this->mine($request, $collection);

        $places = $collection->places()
            ->where('places.status', '!=', PlaceStatus::DRAFT->value)
            ->withCoordinates()
            ->with(['category', 'district', 'openingHours', 'price', 'coverPhoto'])
            ->orderByDesc('collection_places.added_at')
            ->paginate(12);

        return view('places.collection', ['collection' => $collection, 'places' => $places]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $name = $this->cleanName($request);

        $max = (int) config('ulinkabandung.max_collections');
        if (Collection::where('user_id', $user->id)->count() >= $max) {
            return back()->with('error', "Maksimal {$max} koleksi. Hapus koleksi yang tidak dipakai lebih dulu.");
        }

        if ($this->nameTaken($user->id, $name)) {
            return back()->withInput()->withErrors(['name' => 'Anda sudah punya koleksi dengan nama itu.']);
        }

        $collection = Collection::create(['user_id' => $user->id, 'name' => $name]);

        return redirect()->route('collections.show', $collection)->with('status', "Koleksi \"{$name}\" dibuat.");
    }

    public function update(Request $request, Collection $collection): RedirectResponse
    {
        $this->mine($request, $collection);
        $name = $this->cleanName($request);

        if ($this->nameTaken($collection->user_id, $name, $collection->id)) {
            return back()->withErrors(['name' => 'Anda sudah punya koleksi dengan nama itu.']);
        }
        $collection->update(['name' => $name]);

        return back()->with('status', 'Nama koleksi diperbarui.');
    }

    public function destroy(Request $request, Collection $collection): RedirectResponse
    {
        $this->mine($request, $collection);
        $collection->delete();

        return redirect()->route('favorites.index', ['tab' => 'koleksi'])->with('status', 'Koleksi dihapus. Tempat di dalamnya tetap ada.');
    }

    public function addPlace(Request $request, Collection $collection, Place $place): RedirectResponse
    {
        $this->mine($request, $collection);
        abort_unless($place->status === PlaceStatus::ACTIVE, 404);

        $added = DB::table('collection_places')->insertOrIgnore(['collection_id' => $collection->id, 'place_id' => $place->id]);

        return back()->with('status', $added ? "{$place->name} masuk ke koleksi \"{$collection->name}\"." : "{$place->name} sudah ada di koleksi ini.");
    }

    public function removePlace(Request $request, Collection $collection, Place $place): RedirectResponse
    {
        $this->mine($request, $collection);
        DB::table('collection_places')->where('collection_id', $collection->id)->where('place_id', $place->id)->delete();

        return back()->with('status', "{$place->name} dikeluarkan dari koleksi.");
    }

    private function mine(Request $request, Collection $collection): void
    {
        abort_unless($collection->user_id === $request->user()->id, 404);
    }

    /** Nama dirapikan (spasi ganda dibuang) lalu divalidasi: wajib, maksimal 60 karakter. */
    private function cleanName(Request $request): string
    {
        $request->merge(['name' => preg_replace('/\s+/u', ' ', trim((string) $request->input('name')))]);

        return $request->validate(['name' => ['required', 'string', 'max:60']], [], ['name' => 'Nama koleksi'])['name'];
    }

    private function nameTaken(int $userId, string $name, ?int $exceptId = null): bool
    {
        return DB::table('collections')->where('user_id', $userId)
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->whereRaw('lower(name) = lower(?)', [$name])->exists();
    }
}
