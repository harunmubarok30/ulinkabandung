<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Menghitung ulang rating_sum, review_count, ringkasan Wi-Fi, stopkontak, dan harga mulai dari, serta chip "Cocok untuk" sebuah
 * tempat dari review berstatus PUBLISHED. Dipakai review (FC-4C), moderasi (FC-7B), hapus akun (FC-13),
 * penghapusan permanen review, dan penggabungan tempat ganda.
 */
class PlaceAggregateService
{
    public function refresh(int $placeId): void
    {
        $agg = DB::table('reviews')
            ->where('place_id', $placeId)
            ->where('status', 'PUBLISHED')
            ->selectRaw('COALESCE(SUM(rating), 0) AS total, COUNT(*) AS cnt')
            ->first();

        DB::table('places')->where('id', $placeId)->update([
            'rating_sum' => (int) $agg->total,
            'review_count' => (int) $agg->cnt,
        ]);

        // Wi-Fi dan stopkontak: pilihan terbanyak (seri → yang paling baru dipilih). Harga mulai dari: median, dibulatkan ke Rp500.
        DB::update(
            "UPDATE places p SET
                wifi_votes = w.votes,
                wifi_speed = CASE WHEN w.votes > 0 THEN (
                    SELECT r.wifi_speed FROM reviews r
                    WHERE r.place_id = p.id AND r.status = 'PUBLISHED' AND r.wifi_speed IS NOT NULL
                    GROUP BY r.wifi_speed ORDER BY count(*) DESC, max(r.published_at) DESC, max(r.id) DESC LIMIT 1) END,
                socket_votes = s.votes,
                socket_available = CASE WHEN s.votes > 0 THEN (
                    SELECT r.has_socket FROM reviews r
                    WHERE r.place_id = p.id AND r.status = 'PUBLISHED' AND r.has_socket IS NOT NULL
                    GROUP BY r.has_socket ORDER BY count(*) DESC, max(r.published_at) DESC, max(r.id) DESC LIMIT 1) END,
                price_votes = pr.votes,
                price_from = CASE WHEN pr.votes > 0 THEN GREATEST(1000, (round(pr.median / 500) * 500)::int) END
             FROM (SELECT count(*) AS votes FROM reviews WHERE place_id = ? AND status = 'PUBLISHED' AND wifi_speed IS NOT NULL) w,
                  (SELECT count(*) AS votes FROM reviews WHERE place_id = ? AND status = 'PUBLISHED' AND has_socket IS NOT NULL) s,
                  (SELECT count(*) AS votes, percentile_cont(0.5) WITHIN GROUP (ORDER BY price_from) AS median
                   FROM reviews WHERE place_id = ? AND status = 'PUBLISHED' AND price_from IS NOT NULL) pr
             WHERE p.id = ?",
            [$placeId, $placeId, $placeId, $placeId],
        );

        DB::table('place_suitabilities')->where('place_id', $placeId)->delete();
        DB::statement(
            "INSERT INTO place_suitabilities (place_id, tag, vote_count)
             SELECT r.place_id, rs.tag, COUNT(*)
             FROM review_suitabilities rs
             JOIN reviews r ON r.id = rs.review_id
             WHERE r.place_id = ? AND r.status = 'PUBLISHED'
             GROUP BY r.place_id, rs.tag",
            [$placeId],
        );
    }
}
