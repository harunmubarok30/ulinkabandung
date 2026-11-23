<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Facility;
use App\Models\Place;
use App\Models\PlaceReport;
use Illuminate\Support\Collection;

/** Data bersama untuk editor informasi tempat (FC-8): pemilik, moderator (perbaiki laporan), dan admin. */
class PlaceEditorView
{
    /**
     * @return array<string, mixed>
     */
    public static function make(?Place $place, string $action, string $method, string $title, string $backUrl, ?PlaceReport $report = null, string $submitLabel = 'Simpan perubahan'): array
    {
        $facilities = Facility::orderBy('id')->get();
        $statuses = [];
        $lat = config('ulinkabandung.city_center.lat');
        $lng = config('ulinkabandung.city_center.lng');

        if ($place) {
            $place->load(['price', 'menuItems', 'openingHours', 'facilities']);
            [$lat, $lng] = $place->coordinates();
            $statuses = $place->facilities->mapWithKeys(fn ($f) => [$f->code => $f->pivot->status])->all();
        }

        return [
            'place' => $place,
            'action' => $action,
            'method' => $method,
            'title' => $title,
            'backUrl' => $backUrl,
            'report' => $report,
            'submitLabel' => $submitLabel,
            'categories' => Category::orderBy('id')->get(),
            'facilityGroups' => self::groups($facilities),
            'statuses' => $statuses,
            'lat' => $lat,
            'lng' => $lng,
            'menu' => $place ? $place->menuItems->map(fn ($m) => ['name' => $m->name, 'price' => $m->price, 'is_signature' => (bool) $m->is_signature])->values()->all() : [],
            'hours' => $place ? $place->openingHours->map(fn ($h) => ['weekday' => $h->weekday, 'opens_at' => substr($h->opens_at, 0, 5), 'closes_at' => substr($h->closes_at, 0, 5)])->values()->all() : [],
        ];
    }

    /** @return Collection<string, Collection<int, Facility>> */
    private static function groups(Collection $facilities): Collection
    {
        return $facilities->groupBy(fn ($f) => $f->group->value);
    }
}
